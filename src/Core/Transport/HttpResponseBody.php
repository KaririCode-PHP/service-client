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
 * closes. A body that stops before its end is a failure, never a shorter
 * answer, and so is one whose end has no single reading.
 *
 * With neither field the end cannot be proved, so a body cut short there is
 * returned as it is. PHP's own chunk filter hides a cut body and passes a
 * malformed chunk through, so this class replaces it (ADR-014).
 *
 * Preconditions: the stream comes from HttpStream::open(), which leaves a
 * chunked body in its chunks, and nothing of the body was read.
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

    /**
     * @param resource $stream  the answer, read past its header section
     * @param float    $timeout the seconds each read may take, for the failure to name
     * @param int      $limit   the most bytes of body to keep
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

        // PHP warns of some connections that break during a read, and gives what had arrived.
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        try {
            $body = $this->framed($headers);
        } finally {
            restore_error_handler();
        }

        return $warnings === [] ? $body : throw TransportErrorException::bodyCutShort($this->service);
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

    /** @param array<string, string> $headers */
    private function framed(array $headers): string
    {
        $coding = self::field($headers, 'Transfer-Encoding');

        if ($coding !== null) {
            return $this->coded(strtolower($coding));
        }

        $length = self::field($headers, 'Content-Length');

        return $length === null ? $this->untilTheServerCloses() : $this->bytes($this->length($length));
    }

    /** A coding that does not end in chunks leaves the end to the server; one under the chunks would come back as content. */
    private function coded(string $coding): string
    {
        return match (true) {
            $coding === 'chunked' => $this->chunks(),
            str_ends_with($coding, 'chunked') => $this->withoutOneEnd(),
            default => $this->untilTheServerCloses(),
        };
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

    /** The content of the chunks. The one of size zero ends it: the trailer section after it is not read. */
    private function chunks(): string
    {
        $body = '';

        while (($size = $this->chunkSize()) > 0) {
            $body .= $this->bytes(length: $size, before: strlen($body));
            $break = (string) fgets($this->stream, 3);

            if ($break !== "\r\n" && $break !== "\n") {
                strlen($break) < 2 ? $this->interrupted() : $this->withoutOneEnd();
            }
        }

        return $body;
    }

    private function chunkSize(): int
    {
        $line = (string) fgets($this->stream, self::SIZE_LINE);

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
        $body = stream_get_contents($this->stream, $this->limit + 1);

        if ($body === false || $this->timedOut()) {
            $this->interrupted();
        }

        if (strlen($body) > $this->limit) {
            throw ResponseTooLargeException::responseTooLarge($this->service, $this->limit);
        }

        return $body;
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
