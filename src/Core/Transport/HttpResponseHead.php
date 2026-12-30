<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\ResponseTooLargeException;
use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Exception\TransportException;

// ── Transport: HttpResponseHead ──────────────────────────────────────
// Reads the status line and the header lines of an answer.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads the header section of one HTTP/1.1 answer, from its status line to
 * the blank line that ends it, and nothing of the body. Interim answers
 * (1xx, except 101) are passed over, and a folded line is joined to the one
 * before it with a space. A section that stops or stalls before the blank
 * line is a failure: PHP's http wrapper goes on after a read that timed out,
 * and then takes the parts of a line for two lines, or late headers for the
 * body, without a trace (ADR-014). A section over LIMIT bytes, interim answers
 * included, is refused, so a service cannot fill the memory with it (ADR-015).
 *
 * Preconditions: the request was sent, and nothing of the answer was read.
 *
 * Thread-safety: belongs to the one answer it reads, whose bytes it counts.
 *
 * Side effects: reads the stream; the caller closes it.
 *
 * Example: [$status, $lines] = new HttpResponseHead(stream: $stream, service: 'catalog', timeout: 5.0)->read().
 *
 * References: ADR-014, ADR-015; RFC 9112 §2.2 (message parsing), §4 (status line),
 * §5 (field syntax) and §8 (incomplete messages); RFC 9110 §15.2 (1xx).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112#section-5
 *
 * @internal
 */
final class HttpResponseHead
{
    /** The most bytes before the body, interim answers included; services send a few KiB, and curl stops at 300 KiB. */
    public const int LIMIT = 262_144;

    /** The most bytes of a line to ask for at once. */
    private const int PART = 8_192;

    /** The status line of a response: its code. */
    private const string STATUS_LINE = '~\AHTTP/\d(?:\.\d)? (\d{3})~';

    /** A header line: a name without a space before its colon. */
    private const string HEADER_LINE = '/\A(?!\r)[^: \t]*:/';

    private int $bytes = 0;

    /**
     * @param resource $stream  the connection the request was sent over
     * @param float    $timeout the seconds each read may take, for the failure to name
     */
    public function __construct(private readonly mixed $stream, private readonly string $service, private readonly float $timeout) {}

    /**
     * @return array{0: int, 1: list<string>} the status and the header lines, without their line breaks
     *
     * @throws TransportException When the section stops, stalls, is malformed or exceeds LIMIT
     */
    public function read(): array
    {
        $status = $this->finalStatus();
        $lines = [];

        while (($line = $this->line()) !== "\r\n" && $line !== "\n") {
            $line = rtrim((string) preg_replace(pattern: '/\r?\n\z/', replacement: '', subject: $line), " \t");

            if (preg_match(self::HEADER_LINE, $line) === 1) {
                $lines[] = $line;

                continue;
            }

            $last = array_pop($lines);

            if ($last === null || ($line !== '' && $line[0] !== ' ' && $line[0] !== "\t")) {
                throw TransportErrorException::headerLineInvalid($this->service);
            }

            $last .= $line === '' ? '' : ' ' . ltrim($line, " \t");
            $lines[] = $last;
        }

        return [$status, $lines];
    }

    /** The status after the interim ones; their headers are passed over up to the next status line. */
    private function finalStatus(): int
    {
        $status = $this->status($this->firstLine());

        while ($status >= 100 && $status < 200 && $status !== 101) {
            do {
                $line = $this->line();
            } while (stripos($line, 'HTTP/1') !== 0);

            $status = $this->status($line);
        }

        return $status;
    }

    private function status(string $line): int
    {
        $status = preg_match(pattern: self::STATUS_LINE, subject: $line, matches: $match) === 1 ? (int) $match[1] : 0;

        return $status > 0 ? $status : throw TransportErrorException::statusMissing($this->service);
    }

    /** A connection that closes before the first byte gave no answer: the service may never have seen the request. */
    private function firstLine(): string
    {
        $line = $this->received();

        if ($line === '' && !$this->timedOut()) {
            throw ConnectionFailedException::streamNotOpened(service: $this->service, previous: new \ErrorException('the connection was closed without an answer'));
        }

        return $this->whole($line);
    }

    private function line(): string
    {
        return $this->whole($this->received());
    }

    /** The line when its line break arrived too; without it, the rest was lost or came too late. */
    private function whole(string $line): string
    {
        if (str_ends_with($line, "\n")) {
            return $line;
        }

        throw $this->timedOut() ? TimeoutException::timeout($this->service, $this->timeout) : TransportErrorException::headersCutShort($this->service);
    }

    /** What arrives up to a line break, the end of the connection or the timeout. PHP's warning of a broken TLS connection adds nothing to it. */
    private function received(): string
    {
        $line = '';
        set_error_handler(static fn(int $level, string $message): bool => true);

        try {
            do {
                $part = (string) fgets($this->stream, self::PART + 1);
                $line .= $part;
                $this->bytes += strlen($part);
            } while (strlen($part) === self::PART && !str_ends_with($part, "\n") && $this->bytes <= self::LIMIT);
        } finally {
            restore_error_handler();
        }

        return $this->bytes <= self::LIMIT ? $line : throw ResponseTooLargeException::headersTooLarge($this->service, self::LIMIT);
    }

    private function timedOut(): bool
    {
        return stream_get_meta_data($this->stream)['timed_out'];
    }
}
