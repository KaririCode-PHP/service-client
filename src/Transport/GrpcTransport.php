<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Transport;

use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Transport ────────────────────────────────────────────────────────
// gRPC unary transport.
// Delegates to ext-grpc when available, or to grpc-over-http/2.
//
// In production, inject the Grpc\Channel from KaririCode\Grpc.
// This implementation provides the contract and duck-typed bridge.
// ──────────────────────────────────────────────────────────────────

final class GrpcTransport implements Transport
{
    /**
     * @param callable(string, string, mixed, array<string, string>): array{0: mixed, 1: object, 2: object}|null $grpcInvoker
     *   Signature: fn(host, method, payload, metadata) => [response, status, metadata]
     */
    public function __construct(
        private readonly ?\Closure $grpcInvoker = null,
    ) {
    }

    public function send(ServiceRequest $request): ServiceResponse
    {
        if ($this->grpcInvoker === null) {
            throw ServiceClientException::transportError(
                $request->service,
                'gRPC invoker not configured. Inject a Closure or use KaririCode\\Grpc bridge.',
            );
        }

        $host = ($request->metadata['_endpoint'] ?? '') ?: ($request->metadata['_host'] ?? 'localhost');
        $start = hrtime(true);

        try {
            [$response, $status] = ($this->grpcInvoker)(
                $host,
                $request->method,
                $request->payload,
                $request->headers,
            );
        } catch (\Throwable $e) {
            throw ServiceClientException::transportError($request->service, $e->getMessage(), $e);
        }

        $durationMs = (hrtime(true) - $start) / 1_000_000;

        // gRPC status code 0 = OK
        $grpcCode = is_object($status) && property_exists($status, 'code')
            ? (int) $status->code
            : 0;

        $httpEquivalent = $this->grpcToHttp($grpcCode);

        return new ServiceResponse(
            statusCode: $httpEquivalent,
            body: $response,
            metadata: ['grpc_status' => $grpcCode],
            durationMs: $durationMs,
        );
    }

    public function supports(string $protocol): bool
    {
        return $protocol === 'Grpc';
    }

    // ── Internal ──────────────────────────────────────────────────

    private function grpcToHttp(int $grpcCode): int
    {
        // google.golang.org/grpc/codes → HTTP status mapping
        return match ($grpcCode) {
            0 => 200,    // OK
            1 => 499,    // CANCELLED
            2 => 500,    // UNKNOWN
            3 => 400,    // INVALID_ARGUMENT
            4 => 504,    // DEADLINE_EXCEEDED
            5 => 404,    // NOT_FOUND
            6 => 409,    // ALREADY_EXISTS
            7 => 403,    // PERMISSION_DENIED
            8 => 429,    // RESOURCE_EXHAUSTED
            9 => 400,    // FAILED_PRECONDITION
            10 => 409,   // ABORTED
            11 => 400,   // OUT_OF_RANGE
            12 => 501,   // UNIMPLEMENTED
            13 => 500,   // INTERNAL
            14 => 503,   // UNAVAILABLE
            15 => 500,   // DATA_LOSS
            16 => 401,   // UNAUTHENTICATED
            default => 500,
        };
    }
}
