<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Interceptor;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor ──────────────────────────────────────────────────────
// Ensures every request has a timeout set.
// Applies a default timeout if the request doesn't specify one.
// ──────────────────────────────────────────────────────────────────

final class TimeoutInterceptor implements Interceptor
{
    public function __construct(
        private readonly float $defaultTimeoutSeconds = 30.0,
    ) {
    }

    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        if ($request->timeoutSeconds === null) {
            $request = $request->withTimeout($this->defaultTimeoutSeconds);
        }

        return $next($request);
    }
}
