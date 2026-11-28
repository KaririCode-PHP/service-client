<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Contract ─────────────────────────────────────────────────────────
// Stream interceptor: wraps streaming calls.
// Can modify the request or decorate the response generator.
// ──────────────────────────────────────────────────────────────────

interface StreamInterceptor
{
    /**
     * @param callable(ServiceRequest): \Generator<int, ServiceResponse> $next
     * @return \Generator<int, ServiceResponse>
     */
    public function interceptStream(ServiceRequest $request, callable $next): \Generator;
}
