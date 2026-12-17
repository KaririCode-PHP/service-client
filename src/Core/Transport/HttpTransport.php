<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Transport: HttpTransport ─────────────────────────────────────────
// Unary HTTP over PHP streams, without following redirects.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sends a request over HTTP/1.1 with PHP's http stream wrapper, without
 * ext-curl. A string payload goes as it is (application/octet-stream
 * unless the request sets Content-Type), any other payload as JSON
 * (application/json). The read timeout is the request's, or the default;
 * a body longer than the size limit is refused. 4xx and 5xx statuses are
 * responses; 3xx responses are returned, not followed (ADR-008).
 *
 * Preconditions: the request went through ServiceClient, which adds the
 * `_endpoint` metadata; its `path` metadata is the path and query.
 *
 * Thread-safety: no state; one instance serves every call of a worker.
 *
 * Side effects: network I/O.
 *
 * Example:
 *
 *     $transports->registerTransport(new HttpTransport(defaultTimeoutSeconds: 5.0, maxResponseBytes: 1_048_576));
 *
 * References: ADR-002, ADR-008; RFC 9110; RFC 9112 (HTTP/1.1); PHP
 * manual, "HTTP context options".
 *
 * @see https://www.php.net/manual/en/context.http.php
 *
 * @api
 */
final readonly class HttpTransport implements Transport
{
    /** @throws ConfigurationException When the timeout or the size limit is not positive */
    public function __construct(
        private float $defaultTimeoutSeconds = 30.0,
        private int $maxResponseBytes = 16_777_216,
        private HttpStream $http = new HttpStream(),
    ) {
        if ($defaultTimeoutSeconds <= 0.0 || $maxResponseBytes < 1) {
            throw ConfigurationException::invalidConfiguration('HttpTransport', 'the default timeout and the response size limit must be greater than zero');
        }
    }

    #[\Override]
    public function send(ServiceRequest $request): ServiceResponse
    {
        [$body, $contentType] = $this->encode($request);
        $outgoing = $body !== null && $request->header('Content-Type') === null ? $request->withHeaders(['Content-Type' => $contentType]) : $request;
        $timeout = $request->timeoutSeconds ?? $this->defaultTimeoutSeconds;
        $start = hrtime(true);
        [$stream, $status, $responseHeaders] = $this->http->open(request: $outgoing, method: strtoupper($request->method), body: $body, timeout: $timeout);

        try {
            $content = $this->read(stream: $stream, request: $request, timeout: $timeout);
        } finally {
            fclose($stream);
        }

        return new ServiceResponse(
            statusCode: $status,
            body: $content,
            headers: $responseHeaders,
            durationMs: (hrtime(true) - $start) / 1_000_000,
        );
    }

    #[\Override]
    public function supports(Protocol $protocol): bool
    {
        return $protocol === Protocol::Http;
    }

    /**
     * The body to send and the content type it implies.
     *
     * @return array{0: string|null, 1: string}
     *
     * @throws RequestException When the payload cannot be encoded as JSON
     */
    private function encode(ServiceRequest $request): array
    {
        if ($request->payload === null) {
            return [null, ''];
        }

        if (is_string($request->payload)) {
            return [$request->payload, 'application/octet-stream'];
        }

        try {
            return [json_encode(value: $request->payload, flags: JSON_THROW_ON_ERROR), 'application/json'];
        } catch (\JsonException $exception) {
            throw RequestException::payloadNotEncodable($exception->getMessage(), $exception);
        }
    }

    /**
     * @param resource $stream
     *
     * @throws TransportException When the read times out, fails or exceeds the size limit
     */
    private function read($stream, ServiceRequest $request, float $timeout): string
    {
        $content = stream_get_contents($stream, $this->maxResponseBytes + 1);

        if (stream_get_meta_data($stream)['timed_out']) {
            throw TransportException::timeout($request->service, $timeout);
        }

        if ($content === false) {
            throw TransportException::transportError($request->service, 'the response body could not be read');
        }

        if (strlen($content) > $this->maxResponseBytes) {
            throw TransportException::responseTooLarge($request->service, $this->maxResponseBytes);
        }

        return $content;
    }
}
