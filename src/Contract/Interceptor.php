<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Contract ─────────────────────────────────────────────────────────
// Interceptor: the outbound equivalent of server-side middleware.
// Wraps the call chain — can modify request, response, or both.
// Mirrors gRPC interceptor semantics: intercept(request, next).
// ──────────────────────────────────────────────────────────────────

interface Interceptor
{
    /**
     * @param callable(ServiceRequest): ServiceResponse $next
     */
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse;
}
