<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Contract\StreamingTransport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;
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
 * the silence between two lines. Nothing is sent until the caller
 * iterates, and the connection closes when the generator terminates.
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
    /** Read bounded fragments of a line without preallocating the response ceiling. */
    private const int READ_CHUNK_BYTES = 8192;

    public function __construct(
        private HttpStream $http = new HttpStream(),
        private SseParser $parser = new SseParser(),
        private ?int $maxPostResponseBytes = null,
    ) {
        if ($maxPostResponseBytes !== null && ($maxPostResponseBytes < 1 || $maxPostResponseBytes > PHP_INT_MAX - 2)) {
            throw ConfigurationException::postStreamLimitInvalid();
        }
    }

    /** @throws TransportException When the stream is refused, times out or fails */
    #[\Override]
    public function stream(ServiceRequest $request): \Generator
    {
        $method = strtoupper($request->method);
        $limit = $this->responseLimit($method);
        [$outgoing, $body] = $this->prepare($request, $method);
        [$stream, $status, $responseHeaders] = $this->http->open(request: $outgoing, method: $method, body: $body, timeout: $request->timeoutSeconds);

        try {
            if ($status < 200 || $status > 299) {
                throw TransportException::streamRejected($request->service, $status);
            }

            if ($this->contentType($responseHeaders) !== 'text/event-stream') {
                throw TransportException::notAnEventStream($request->service);
            }

            foreach ($this->parser->events($limit === null ? $this->lines($stream, $request) : $this->boundedLines(stream: $stream, request: $request, limit: $limit)) as [$type, $data, $id]) {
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

    /** @return int|null A null ceiling preserves the existing GET stream contract. */
    private function responseLimit(string $method): ?int
    {
        if ($method === 'GET') {
            return null;
        }

        if ($method !== 'POST' || $this->maxPostResponseBytes === null) {
            throw RequestException::unsupportedStreamMethod();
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

    /**
     * The media type of the response, lower-cased; empty when absent.
     *
     * @param array<string, string> $headers
     */
    private function contentType(array $headers): string
    {
        $media = null;
        foreach ($headers as $name => $value) {
            if (strcasecmp(strval($name), 'Content-Type') !== 0) {
                continue;
            }

            // A repeated singleton is ambiguous, including different case.
            if ($media !== null || $this->hasAmbiguousDelimiter($value)) {
                return '';
            }

            $media = strtolower(trim(explode(separator: ';', string: $value, limit: 2)[0]));
        }

        return $media ?? '';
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

        $this->assertNoTimeout($stream, $request);
    }

    /**
     * @param resource $stream
     *
     * @return \Generator<int, string>
     */
    private function boundedLines($stream, ServiceRequest $request, int $limit): \Generator
    {
        $remaining = $limit;
        $line = '';
        // Read one byte past the remaining ceiling when needed, never reserve
        // the configured ceiling itself. Complete long lines are reassembled.
        while (true) {
            if ($remaining < 0 || $remaining > PHP_INT_MAX - 2) {
                throw TransportException::responseTooLarge($request->service, $limit);
            }

            $chunk = fgets($stream, min($remaining + 2, self::READ_CHUNK_BYTES + 1));
            if ($chunk === false) {
                break;
            }

            if (strlen($chunk) > $remaining) {
                throw TransportException::responseTooLarge($request->service, $limit);
            }

            $remaining -= strlen($chunk);
            $this->assertNoTimeout($stream, $request);
            $line .= $chunk;
            if (str_ends_with($chunk, "\n")) {
                yield $line;
                $line = '';
            }
        }

        $this->assertNoTimeout($stream, $request);
        if (!feof($stream)) {
            throw TransportException::bodyNotRead($request->service);
        }
        if ($line !== '') {
            yield $line;
        }
    }

    /** @param resource $stream */
    private function assertNoTimeout($stream, ServiceRequest $request): void
    {
        if (stream_get_meta_data($stream)['timed_out']) {
            throw TransportException::timeout($request->service, $request->timeoutSeconds ?? (float) ini_get('default_socket_timeout'));
        }
    }
}
