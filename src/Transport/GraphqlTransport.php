<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Transport;

use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Transport ────────────────────────────────────────────────────────
// GraphQL transport: wraps a unary HTTP call with GraphQL
// semantics (query/variables envelope, error extraction).
// ──────────────────────────────────────────────────────────────────

final class GraphqlTransport implements Transport
{
    public function __construct(
        private readonly Transport $httpTransport,
    ) {
    }

    public function send(ServiceRequest $request): ServiceResponse
    {
        // GraphQL always POST to the endpoint root (or /graphql)
        $graphqlRequest = new ServiceRequest(
            service: $request->service,
            method: 'POST',
            protocol: $request->protocol,
            payload: $request->payload,
            headers: array_merge($request->headers, ['Content-Type' => 'application/json']),
            metadata: array_merge($request->metadata, [
                'path' => $request->metadata['path'] ?? '/graphql',
            ]),
            timeoutSeconds: $request->timeoutSeconds,
        );

        $response = $this->httpTransport->send($graphqlRequest);

        // Extract GraphQL-level errors from the response body
        $body = $response->json();
        if (isset($body['errors']) && !empty($body['errors'])) {
            return new ServiceResponse(
                statusCode: 200,
                body: $body,
                headers: $response->headers,
                metadata: ['graphql_errors' => $body['errors']],
                durationMs: $response->durationMs,
            );
        }

        return new ServiceResponse(
            statusCode: $response->statusCode,
            body: $body['data'] ?? $body,
            headers: $response->headers,
            durationMs: $response->durationMs,
        );
    }

    public function supports(string $protocol): bool
    {
        return $protocol === 'GraphQL';
    }
}
