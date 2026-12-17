<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Contract\StreamingTransport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Transport: SseTransport ──────────────────────────────────────────
// Server-Sent Events: a GET whose events become responses.
// ─────────────────────────────────────────────────────────────────────

/**
 * Opens a Server-Sent Events stream with a GET (Accept:
 * text/event-stream) and yields each event as a response: the data as
 * the body, the type and the last event ID in the `event_type` and
 * `last_event_id` metadata. A status outside 2xx or a content type other
 * than text/event-stream fails the stream, as the standard requires; the
 * read timeout (the request's, or PHP's default_socket_timeout) bounds
 * the silence between two lines. Nothing is sent until the caller
 * iterates, and the connection closes when the iteration ends.
 *
 * Preconditions: the request went through ServiceClient, which adds the
 * `_endpoint` metadata. To resume, set the Last-Event-ID header from the
 * last event's `last_event_id`.
 *
 * Thread-safety: no state; each stream has its own connection.
 *
 * Side effects: network I/O while the generator is iterated.
 *
 * Example:
 *
 *     foreach ($client->stream(ServiceRequest::sse('prices', '/stream')) as $event) {
 *         $board->update($event->metadata['event_type'], $event->body);
 *     }
 *
 * References: ADR-008; WHATWG HTML §9.2 (server-sent events).
 *
 * @see https://html.spec.whatwg.org/multipage/server-sent-events.html
 *
 * @api
 */
final readonly class SseTransport implements StreamingTransport
{
    public function __construct(
        private HttpStream $http = new HttpStream(),
        private SseParser $parser = new SseParser(),
    ) {}

    /** @throws TransportException When the stream is refused, times out or fails */
    #[\Override]
    public function stream(ServiceRequest $request): \Generator
    {
        $outgoing = $request->withHeaders(['Accept' => 'text/event-stream', 'Cache-Control' => 'no-cache']);
        [$stream, $status, $responseHeaders] = $this->http->open(request: $outgoing, method: 'GET', body: null, timeout: $request->timeoutSeconds);

        try {
            if ($status < 200 || $status > 299) {
                throw TransportException::streamRejected($request->service, $status);
            }

            if (!str_starts_with($this->contentType($responseHeaders), 'text/event-stream')) {
                throw TransportException::transportError($request->service, 'the response is not a text/event-stream');
            }

            foreach ($this->parser->events($this->lines($stream, $request)) as [$type, $data, $id]) {
                yield new ServiceResponse(statusCode: $status, body: $data, metadata: ['event_type' => $type, 'last_event_id' => $id]);
            }
        } finally {
            fclose($stream);
        }
    }

    #[\Override]
    public function supports(Protocol $protocol): bool
    {
        return $protocol === Protocol::Sse;
    }

    /**
     * The media type of the response, lower-cased; empty when absent.
     *
     * @param array<string, string> $headers
     */
    private function contentType(array $headers): string
    {
        foreach ($headers as $name => $value) {
            if (strcasecmp(strval($name), 'Content-Type') === 0) {
                return strtolower(trim($value));
            }
        }

        return '';
    }

    /**
     * @param resource $stream
     *
     * @return \Generator<int, string>
     *
     * @throws TransportException When a read times out
     */
    private function lines($stream, ServiceRequest $request): \Generator
    {
        while (($line = fgets($stream)) !== false) {
            yield $line;
        }

        if (stream_get_meta_data($stream)['timed_out']) {
            throw TransportException::timeout($request->service, $request->timeoutSeconds ?? (float) ini_get('default_socket_timeout'));
        }
    }
}
