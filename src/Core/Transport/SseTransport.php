<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Exception\StreamRejectedException;
use KaririCode\ServiceClient\Exception\InvalidMethodException;
use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Contract\StreamingTransport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Transport: SseTransport ──────────────────────────────────────────
// Server event streams: standard GET or an explicitly enabled bounded POST.
// ─────────────────────────────────────────────────────────────────────

/**
 * Opens a Server-Sent Events stream with a GET or an explicitly enabled POST (Accept:
 * text/event-stream) and yields each event as a response: the data as
 * the body, the type and the last event ID in the `event_type` and
 * `last_event_id` metadata. A status outside 2xx or a content type other
 * than text/event-stream fails the stream, as the standard requires; the
 * read timeout (the request's, or PHP's default_socket_timeout) bounds
 * the silence between two reads, inside a line too. A stream in chunks or
 * with a Content-Length that stops before its end fails after the events
 * that arrived. With neither, a stream that the server cuts short ends like
 * a complete one, without the event it was sending: only the service's own
 * last event tells them apart. Nothing is sent until the caller iterates,
 * and the connection closes when the generator terminates.
 * POST requires an explicit raw-byte budget, including line endings and
 * comments; no stream is automatically reopened. Its read timeout is an
 * idle timeout, not an end-to-end deadline.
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
 * ```php
 * use KaririCode\ServiceClient\Core\Transport\SseTransport;
 * use KaririCode\ServiceClient\Tests\Integration\LocalServer;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $server = LocalServer::start();
 * try {
 *     $request = ServiceRequest::sse('catalog', '/sse')
 *         ->withMetadata(['_endpoint' => 'http://127.0.0.1:' . $server->port]);
 *     $events = iterator_to_array((new SseTransport())->stream($request));
 *     assert($events !== [] && $events[0]->body === '1');
 * } finally {
 *     $server->stop();
 * }
 * ```
 *
 * References: ADR-008, ADR-014; WHATWG HTML §9.2 (server-sent events).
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
        private ?int $maxPostResponseBytes = null,
    ) {
        if ($maxPostResponseBytes !== null && ($maxPostResponseBytes < 1 || $maxPostResponseBytes > PHP_INT_MAX - 2)) {
            throw InvalidConfigurationException::postStreamLimitInvalid();
        }
    }

    /** @throws TransportException When the stream is refused, times out or fails */
    #[\Override]
    public function stream(ServiceRequest $request): \Generator
    {
        $method = strtoupper($request->method);
        $limit = $this->responseLimit($method);
        [$outgoing, $body] = $this->prepare($request, $method);
        [$stream, $status, $headers, $headerLines] = $this->http->open(request: $outgoing, method: $method, body: $body, timeout: $request->timeoutSeconds);

        try {
            if ($status < 200 || $status > 299) {
                throw StreamRejectedException::streamRejected($request->service, $status);
            }

            if ($this->contentType($this->http->singletonHeader($headerLines, 'Content-Type')) !== 'text/event-stream') {
                throw TransportErrorException::notAnEventStream($request->service);
            }

            $lines = new HttpResponseBody(stream: $stream, service: $request->service, timeout: HttpStream::seconds($request->timeoutSeconds), limit: $limit)->lines(status: $status, headers: $headers);

            foreach ($this->parser->events($lines) as [$type, $data, $id]) {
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

    /** The bytes a stream may bring; a GET stream has no limit that a connection could reach. */
    private function responseLimit(string $method): int
    {
        if ($method === 'GET') {
            return PHP_INT_MAX - 1;
        }

        if ($method !== 'POST' || $this->maxPostResponseBytes === null) {
            throw InvalidMethodException::unsupportedStreamMethod();
        }

        return $this->maxPostResponseBytes;
    }

    /** @return array{ServiceRequest, string|null} */
    private function prepare(ServiceRequest $request, string $method): array
    {
        $outgoing = $request->withHeaders(['Accept' => 'text/event-stream', 'Cache-Control' => 'no-cache']);
        if ($method === 'GET') {
            return [$outgoing, null];
        }

        [$body, $contentType] = HttpRequestBody::encode($request);
        if ($body !== null && $request->header('Content-Type') === null) {
            $outgoing = $outgoing->withHeaders(['Content-Type' => $contentType]);
        }

        return [$outgoing, $body];
    }

    /** The media type essence, lower-cased; empty for an unavailable or ambiguous singleton. */
    private function contentType(?string $value): string
    {
        if ($value === null || $this->hasAmbiguousDelimiter($value)) {
            return '';
        }

        return strtolower(trim(explode(separator: ';', string: $value, limit: 2)[0]));
    }

    /** Reject an unquoted comma (a joined singleton) or an unterminated quoted parameter. */
    private function hasAmbiguousDelimiter(string $value): bool
    {
        $quoted = false;
        $length = strlen($value);
        for ($i = 0; $i < $length; ++$i) {
            if ($quoted && $value[$i] === '\\') {
                ++$i;

                continue;
            }

            if ($value[$i] === '"') {
                $quoted = !$quoted;
            } elseif (!$quoted && $value[$i] === ',') {
                return true;
            }
        }

        return $quoted;
    }
}
