<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ResponseException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Transport: GraphqlTransport ──────────────────────────────────────
// GraphQL over HTTP: query envelope in, data or errors out.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sends a GraphQL operation as a POST of its JSON envelope (query and
 * variables, as ServiceRequest::graphql() builds it) through an HTTP
 * transport, to the request's `path` or /graphql. The response keeps the
 * HTTP status: `data` becomes the body; when the result has `errors`, the
 * body is the whole result and the errors go to the `graphql_errors`
 * metadata. An HTTP error whose body is not JSON comes back unchanged.
 *
 * Preconditions: the wrapped transport sends HTTP (HttpTransport).
 *
 * Thread-safety: no state.
 *
 * Side effects: network I/O through the wrapped transport.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\Transport\GraphqlTransport;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $http = RecordingTransport::answering(200, '{"data":{"name":"Ada"}}');
 * $transport = new GraphqlTransport($http);
 * $response = $transport->send(ServiceRequest::graphql('catalog', '{ name }'));
 * assert($response->body === ['name' => 'Ada']);
 * assert($http->last()->method === 'POST');
 * ```
 *
 * References: ADR-002; GraphQL over HTTP (draft), §5 and §6; GraphQL
 * specification §7.1 (response format).
 *
 * @see https://graphql.github.io/graphql-over-http/draft/
 *
 * @api
 */
final readonly class GraphqlTransport implements Transport
{
    public function __construct(private Transport $httpTransport) {}

    /** @throws ResponseException When a successful response is not a JSON result */
    #[\Override]
    public function send(ServiceRequest $request): ServiceResponse
    {
        $response = $this->httpTransport->send(new ServiceRequest(
            service: $request->service,
            method: 'POST',
            protocol: $request->protocol,
            payload: $request->payload,
            headers: $request->withHeaders(['Content-Type' => 'application/json', 'Accept' => 'application/graphql-response+json, application/json'])->headers,
            metadata: [...$request->metadata, 'path' => $request->metadata['path'] ?? '/graphql'],
            timeoutSeconds: $request->timeoutSeconds,
        ));

        if (!$response->isSuccess() && !str_contains(strtolower($response->header('Content-Type') ?? ''), 'json')) {
            return $response;
        }

        $result = $response->json();
        /** @var mixed $errors a GraphQL result is untyped; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $errors = $result['errors'] ?? null;
        $hasErrors = is_array($errors) && $errors !== [];

        return new ServiceResponse(
            statusCode: $response->statusCode,
            body: $hasErrors ? $result : ($result['data'] ?? $result),
            headers: $response->headers,
            metadata: $hasErrors ? [...$response->metadata, 'graphql_errors' => $errors] : $response->metadata,
            durationMs: $response->durationMs,
        );
    }

    #[\Override]
    public function supports(Protocol $protocol): bool
    {
        return $protocol === Protocol::GraphQL;
    }
}
