<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Exception\ConnectionFailedException;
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
 * body, without a trace (ADR-014).
 *
 * Preconditions: the request was sent, and nothing of the answer was read.
 *
 * Thread-safety: belongs to the one answer it reads.
 *
 * Side effects: reads the stream; the caller closes it.
 *
 * Example: [$status, $lines] = new HttpResponseHead(stream: $stream, service: 'catalog', timeout: 5.0)->read().
 *
 * References: ADR-014; RFC 9112 §2.2 (message parsing), §4 (status line),
 * §5 (field syntax) and §8 (incomplete messages); RFC 9110 §15.2 (1xx).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112#section-5
 *
 * @internal
 */
final readonly class HttpResponseHead
{
    /** The status line of a response: its code. */
    private const string STATUS_LINE = '~\AHTTP/\d(?:\.\d)? (\d{3})~';

    /** A header line: a name without a space before its colon. */
    private const string HEADER_LINE = '/\A(?!\r)[^: \t]*:/';

    /**
     * @param resource $stream  the connection the request was sent over
     * @param float    $timeout the seconds each read may take, for the failure to name
     */
    public function __construct(private mixed $stream, private string $service, private float $timeout) {}

    /**
     * @return array{0: int, 1: list<string>} the status and the header lines, without their line breaks
     *
     * @throws TransportException When the section stops, stalls or is malformed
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
        set_error_handler(static fn(int $level, string $message): bool => true);

        try {
            return (string) fgets($this->stream);
        } finally {
            restore_error_handler();
        }
    }

    private function timedOut(): bool
    {
        return stream_get_meta_data($this->stream)['timed_out'];
    }
}
