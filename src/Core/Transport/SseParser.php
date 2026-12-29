<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

// ── Transport: SseParser ─────────────────────────────────────────────
// Turns lines of an event stream into events (WHATWG).
// ─────────────────────────────────────────────────────────────────────

/**
 * Interprets the lines of a text/event-stream as the WHATWG HTML standard
 * does: `field: value` lines (one space after the colon is dropped, and
 * a line without a colon is a field with an empty value), comments that
 * start with a colon, `data` lines joined with line feeds, `event` naming
 * the type, `id` setting the last event ID, a blank line dispatching the
 * event. An event without data is not dispatched, nor is an event the
 * stream ends before its blank line; a byte order mark before the first
 * line is skipped.
 *
 * Preconditions: lines are UTF-8, as the standard requires.
 *
 * Thread-safety: no state; each call keeps its own buffers.
 *
 * Side effects: none; it consumes the lines it is given.
 *
 * Example:
 *
 *     foreach (new SseParser()->events(['event: price', 'data: 42', '']) as [$type, $data, $id]) {
 *         // 'price', '42', null
 *     }
 *
 * References: ADR-008; WHATWG HTML §9.2.6 "Interpreting an event stream".
 *
 * @see https://html.spec.whatwg.org/multipage/server-sent-events.html#event-stream-interpretation
 *
 * @internal
 */
final readonly class SseParser
{
    /**
     * @param iterable<string> $lines the lines of the stream, with or without their line endings
     *
     * @return \Generator<int, array{0: string, 1: string, 2: string|null}> type, data and last event ID of each event
     */
    public function events(iterable $lines): \Generator
    {
        $data = null;
        $type = '';
        $id = null;

        foreach ($this->withoutByteOrderMark($lines) as $line) {
            if ($line === '') {
                if ($data !== null) {
                    yield [$type === '' ? 'message' : $type, $data, $id];
                }

                [$data, $type] = [null, ''];

                continue;
            }

            [$field, $value] = $this->field($line);

            match ($field) {
                'data' => $data === null ? $data = $value : $data .= "\n" . $value,
                'event' => $type = $value,
                'id' => $id = $this->eventId($id, $value),
                default => null,
            };
        }
    }

    /** A NUL-containing id cannot replace the previous event ID. */
    private function eventId(?string $previous, string $value): ?string
    {
        return str_contains($value, "\0") ? $previous : $value;
    }

    /**
     * The lines without their line endings, and the first without a byte
     * order mark.
     *
     * @param iterable<string> $lines
     *
     * @return \Generator<int, string>
     */
    private function withoutByteOrderMark(iterable $lines): \Generator
    {
        $first = true;

        foreach ($lines as $line) {
            $line = rtrim($line, "\r\n");
            yield $first && str_starts_with($line, "\u{FEFF}") ? substr($line, 3) : $line;
            $first = false;
        }
    }

    /**
     * The field name and value of a line; a comment is a field without a
     * name, which no rule matches.
     *
     * @return array{0: string, 1: string}
     */
    private function field(string $line): array
    {
        $colon = strpos($line, ':');

        if ($colon === false) {
            return [$line, ''];
        }

        $value = substr($line, $colon + 1);

        return [substr(string: $line, offset: 0, length: $colon), str_starts_with($value, ' ') ? substr($value, 1) : $value];
    }
}
