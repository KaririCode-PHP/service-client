<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Contract ─────────────────────────────────────────────────────────
// Unary transport: one request in, one response out.
// Implemented by HTTP, gRPC unary, and GraphQL transports.
// ──────────────────────────────────────────────────────────────────

interface Transport
{
    public function send(ServiceRequest $request): ServiceResponse;

    public function supports(string $protocol): bool;
}
