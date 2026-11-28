<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Contract ─────────────────────────────────────────────────────────
// Server-streaming transport: one request in, N responses out.
// Used by SSE, gRPC server-stream, and GraphQL subscriptions.
// ──────────────────────────────────────────────────────────────────

interface StreamingTransport
{
    /** @return \Generator<int, ServiceResponse> */
    public function stream(ServiceRequest $request): \Generator;

    public function supports(string $protocol): bool;
}
