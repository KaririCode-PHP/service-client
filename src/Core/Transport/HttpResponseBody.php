<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Exception\ResponseTooLargeException;
use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Exception\TransportException;

// ── Transport: HttpResponseBody ──────────────────────────────────────
// Reads a unary body to the end that its header fields state.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads the body of one HTTP/1.1 answer to its end and no further: nothing
 * for a HEAD, a 1xx, a 204 or a 304; the chunks up to the one of size zero
 * when the coding is chunked, which overrides a Content-Length; the bytes
 * that Content-Length states; with neither, what arrives until the server
 * closes. read() gives a unary body whole, lines() gives an event stream line
 * by line as it arrives. A body that stops before its end is a failure, never
 * a shorter answer, and so is one whose end has no single reading.
 *
 * With neither field the end cannot be proved, so a body cut short there is
 * returned as it is. PHP's own chunk filter hides a cut body and passes a
 * malformed chunk through, so this class replaces it (ADR-014).
 *
 * Preconditions: the stream comes from HttpStream::open(), and nothing of the
 * body was read.
 *
 * Thread-safety: belongs to the one answer it reads.
 *
 * Side effects: reads the stream; the caller closes it.
 *
 * Example: new HttpResponseBody(stream: $stream, service: 'catalog', timeout: 5.0, limit: 1024)->read(method: 'GET', status: 200, headers: $headers).
 *
 * References: ADR-014; RFC 9112 §6.3 (message body length), §7.1 (chunked)
 * and §8 (incomplete messages).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112#section-6.3
 *
 * @internal
 */
final readonly class HttpResponseBody
{
    /** A decimal length that an integer holds. */
    private const string LENGTH = '/\A0*\d{1,18}\z/';

    /** The bytes the line of a chunk size may take, extensions and line break included. */
    private const int SIZE_LINE = 4096;

    /** A chunk size that an integer holds, its extensions, which mean nothing here, and the line break. */
    private const string CHUNK_SIZE = '/\A0*([0-9A-Fa-f]{1,15})[ \t]*(?:;[^\r\n]*)?\r?\n\z/';

    /** The bytes of a line of an event stream to read at once: a long line never reserves the whole limit. */
    private const int FRAGMENT = 8192;

    /**
     * @param resource $stream  the answer, read past its header section
     * @param float    $timeout the seconds each read may take, for the failure to name
     * @param int      $limit   the most bytes of body to keep, below PHP_INT_MAX
     */
    public function __construct(private mixed $stream, private string $service, private float $timeout, private int $limit) {}

    /**
     * @param array<string, string> $headers
     *
     * @throws TransportException When the body stops before its end, times out, has no readable end or exceeds the limit
     */
    public function read(string $method, int $status, array $headers): string
    {
        if ($method === 'HEAD' || $status < 200 || $status === 204 || $status === 304) {
            return '';
        }

        return $this->unbroken(function () use ($headers): string {
            $body = '';

            foreach ($this->pieces($headers) as $size) {
                $body .= $size === null ? $this->untilTheServerCloses() : $this->bytes(length: $size, before: strlen($body));
            }

            return $body;
        });
    }

    /**
     * The lines of the body, each as soon as it is complete, with its line break; the last one may have none.
     *
     * @param array<string, string> $headers
     *
     * @return \Generator<int, string>
     *
     * @throws TransportException When the body stops before its end, times out, has no readable end or exceeds the limit
     */
    public function lines(int $status, array $headers): \Generator
    {
        if ($status === 204) {
            return;
        }

        $line = '';
        $fragments = $this->fragments($headers);
        $next = static function () use ($fragments): ?string {
            $fragments->next();

            return $fragments->valid() ? $fragments->current() : null;
        };

        while (($fragment = $this->unbroken($next)) !== null) {
            $line .= $fragment;

            if (str_ends_with($fragment, "\n")) {
                yield $line;
                $line = '';
            }
        }

        if ($line !== '') {
            yield $line;
        }
    }

    /**
     * The headers of a body that is out of its chunks: a Transfer-Encoding of chunked no longer holds.
     *
     * @param array<string, string> $headers
     *
     * @return array<string, string>
     */
    public static function withoutChunkedCoding(array $headers): array
    {
        return array_filter(
            array: $headers,
            callback: static fn(string $value, int|string $name): bool => strcasecmp(strval($name), 'Transfer-Encoding') !== 0 || strcasecmp($value, 'chunked') !== 0,
            mode: ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * The sizes of the pieces the body comes in: each chunk, or the stated length; null for what arrives until the
     * server closes. The caller reads each piece before it asks for the next.
     *
     * @param array<string, string> $headers
     *
     * @return \Generator<int, int|null>
     */
    private function pieces(array $headers): \Generator
    {
        $coding = strtolower(self::field($headers, 'Transfer-Encoding') ?? '');

        if ($coding === 'chunked') {
            yield from $this->chunks();

            return;
        }

        if (str_contains($coding, 'chunked')) {
            // Repeated, with a parameter or beside another coding: PHP and other readers disagree on where it ends.
            $this->withoutOneEnd();
        }

        $length = $coding === '' || $coding === 'identity' ? self::field($headers, 'Content-Length') : null;

        yield $length === null ? null : $this->length($length);
    }

    /**
     * The body in parts that end at a line break, or where a piece of the body or a read ends. An empty part comes
     * before the first read, for a caller that starts with next().
     *
     * @param array<string, string> $headers
     *
     * @return \Generator<int, string>
     */
    private function fragments(array $headers): \Generator
    {
        $kept = 0;
        yield '';

        foreach ($this->pieces($headers) as $size) {
            $left = $size ?? PHP_INT_MAX;

            while ($left > 0 && ($fragment = $this->fragment(most: min($left, min(self::FRAGMENT, $this->limit - $kept + 1)), ends: $size !== null)) !== '') {
                $kept += strlen($fragment);
                $left -= strlen($fragment);

                if ($kept > $this->limit) {
                    throw ResponseTooLargeException::responseTooLarge($this->service, $this->limit);
                }

                yield $fragment;
            }
        }
    }

    /** The next bytes, up to a line break or $most; fewer, or none, only where a body without a stated end closes. */
    private function fragment(int $most, bool $ends): string
    {
        $fragment = $this->line($most);

        if (str_ends_with($fragment, "\n") || strlen($fragment) === $most) {
            return $fragment;
        }

        return $ends ? $this->interrupted() : $this->untilTheEnd($fragment);
    }

    /**
     * Every value of a header, whatever the case of its name, joined with ", ".
     *
     * @param array<string, string> $headers
     */
    private static function field(array $headers, string $name): ?string
    {
        $values = [];

        foreach ($headers as $key => $value) {
            if (strcasecmp(strval($key), $name) === 0) {
                $values[] = $value;
            }
        }

        return $values === [] ? null : implode(', ', $values);
    }

    /** The one length the field states; a list may repeat it (RFC 9110 §8.6). */
    private function length(string $stated): int
    {
        $lengths = array_unique(array_map(trim(...), explode(',', $stated)));

        return count($lengths) === 1 && preg_match(self::LENGTH, $lengths[0]) === 1 ? (int) $lengths[0] : $this->withoutOneEnd();
    }

    /**
     * The sizes of the chunks. The one of size zero ends them: the trailer section after it is not read.
     *
     * @return \Generator<int, int>
     */
    private function chunks(): \Generator
    {
        while (($size = $this->chunkSize()) > 0) {
            yield $size;
            $break = $this->line(2);

            if ($break !== "\r\n" && $break !== "\n") {
                strlen($break) < 2 ? $this->interrupted() : $this->withoutOneEnd();
            }
        }
    }

    private function chunkSize(): int
    {
        $line = $this->line(self::SIZE_LINE - 1);

        if (preg_match(pattern: self::CHUNK_SIZE, subject: $line, matches: $match) === 1) {
            return (int) hexdec($match[1]);
        }

        str_ends_with($line, "\n") || strlen($line) === self::SIZE_LINE - 1 ? $this->withoutOneEnd() : $this->interrupted();
    }

    /** The next $length bytes, when they fit in the limit after the $before bytes already kept. */
    private function bytes(int $length, int $before = 0): string
    {
        if ($length > $this->limit - $before) {
            throw ResponseTooLargeException::responseTooLarge($this->service, $this->limit);
        }

        $bytes = (string) stream_get_contents($this->stream, $length);

        return strlen($bytes) === $length ? $bytes : $this->interrupted();
    }

    private function untilTheServerCloses(): string
    {
        $body = (string) stream_get_contents($this->stream, $this->limit + 1);

        return strlen($body) > $this->limit ? throw ResponseTooLargeException::responseTooLarge($this->service, $this->limit) : $this->untilTheEnd($body);
    }

    /** The bytes that arrived before the server closed: without that, more were to come. */
    private function untilTheEnd(string $bytes): string
    {
        return match (true) {
            $this->timedOut() => $this->interrupted(),
            feof($this->stream) => $bytes,
            default => throw TransportErrorException::bodyNotRead($this->service),
        };
    }

    /** What arrives of a line, up to its break or $length bytes. */
    private function line(int $length): string
    {
        return (string) fgets($this->stream, max(1, $length) + 1);
    }

    /**
     * What $read gives, when no connection broke during it: PHP warns of some that do, and gives what had arrived.
     *
     * @template T of string|null
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    private function unbroken(\Closure $read): ?string
    {
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        try {
            $bytes = $read();
        } finally {
            restore_error_handler();
        }

        return $warnings === [] ? $bytes : throw TransportErrorException::bodyCutShort($this->service);
    }

    /** The body stopped before its end: a read took too long, or the connection closed. */
    private function interrupted(): never
    {
        throw $this->timedOut() ? TimeoutException::timeout($this->service, $this->timeout) : TransportErrorException::bodyCutShort($this->service);
    }

    private function withoutOneEnd(): never
    {
        throw TransportErrorException::bodyFramingInvalid($this->service);
    }

    private function timedOut(): bool
    {
        return stream_get_meta_data($this->stream)['timed_out'];
    }
}
