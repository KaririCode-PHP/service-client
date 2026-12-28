<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Transport: HttpTransport ─────────────────────────────────────────
// Unary HTTP over PHP streams, without following redirects.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sends a request over HTTP/1.1 with PHP's http stream wrapper, without
 * ext-curl. A string payload goes as it is (application/octet-stream
 * unless the request sets Content-Type), any other payload as JSON
 * (application/json). The read timeout is the request's, or the default.
 * The body is read to the end that the response headers state (ADR-014):
 * one that stops before it, or is longer than the size limit, is refused.
 * 4xx and 5xx statuses are responses; 3xx responses are returned, not
 * followed (ADR-008).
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
 * ```php
 * use KaririCode\ServiceClient\Core\Transport\HttpTransport;
 * use KaririCode\ServiceClient\Tests\Integration\LocalServer;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $server = LocalServer::start();
 * try {
 *     $request = ServiceRequest::http('catalog', 'GET', '/echo')
 *         ->withMetadata(['_endpoint' => 'http://127.0.0.1:' . $server->port]);
 *     $response = (new HttpTransport())->send($request);
 *     assert($response->statusCode === 200 && $response->json()['method'] === 'GET');
 * } finally {
 *     $server->stop();
 * }
 * ```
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
    /** @throws ConfigurationException When the timeout is not finite and positive or the size limit cannot admit its detection byte */
    public function __construct(
        private float $defaultTimeoutSeconds = 30.0,
        private int $maxResponseBytes = 16_777_216,
        private HttpStream $http = new HttpStream(),
    ) {
        if (!($defaultTimeoutSeconds > 0.0 && $defaultTimeoutSeconds < INF) || $maxResponseBytes < 1 || $maxResponseBytes === PHP_INT_MAX) {
            throw InvalidConfigurationException::httpLimitsNotPositive();
        }
    }

    #[\Override]
    public function send(ServiceRequest $request): ServiceResponse
    {
        [$body, $contentType] = HttpRequestBody::encode($request);
        $outgoing = $body !== null && $request->header('Content-Type') === null ? $request->withHeaders(['Content-Type' => $contentType]) : $request;
        $timeout = $request->timeoutSeconds ?? $this->defaultTimeoutSeconds;
        $start = hrtime(true);
        $method = strtoupper($request->method);
        [$stream, $status, $responseHeaders] = $this->http->open(request: $outgoing, method: $method, body: $body, timeout: $timeout);

        try {
            $content = new HttpResponseBody(stream: $stream, service: $request->service, timeout: $timeout, limit: $this->maxResponseBytes)->read(method: $method, status: $status, headers: $responseHeaders);
        } finally {
            fclose($stream);
        }

        return new ServiceResponse(
            statusCode: $status,
            body: $content,
            headers: HttpResponseBody::withoutChunkedCoding($responseHeaders),
            durationMs: (hrtime(true) - $start) / 1_000_000,
        );
    }

    #[\Override]
    public function supports(Protocol $protocol): bool
    {
        return $protocol === Protocol::Http;
    }
}
