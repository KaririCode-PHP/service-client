<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Integration;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Integration ──────────────────────────────────────────────────────
// Delegates rate limiting to KaririCode\RateLimiter.
// Duck-typed: accepts any object with attempt(string): bool.
// ──────────────────────────────────────────────────────────────────

final class RateLimiterBridge implements Interceptor
{
    /**
     * @param object $rateLimiter Must have attempt(string): bool
     */
    public function __construct(
        private readonly object $rateLimiter,
    ) {
    }

    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        if (method_exists($this->rateLimiter, 'attempt')) {
            $key = 'service_client:' . $request->service;

            if (!$this->rateLimiter->attempt($key)) {
                // Back-pressure: wait and retry once
                usleep(100_000);

                if (!$this->rateLimiter->attempt($key)) {
                    return new ServiceResponse(
                        statusCode: 429,
                        body: ['error' => 'Rate limit exceeded for service: ' . $request->service],
                    );
                }
            }
        }

        return $next($request);
    }
}
