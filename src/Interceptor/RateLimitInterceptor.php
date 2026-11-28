<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Interceptor;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor ──────────────────────────────────────────────────────
// Client-side rate limiting using a token bucket.
// Prevents overwhelming downstream services.
//
// Built-in lightweight implementation. For production, use
// Integration\RateLimiterBridge → KaririCode\RateLimiter.
// ──────────────────────────────────────────────────────────────────

final class RateLimitInterceptor implements Interceptor
{
    private float $tokens;
    private float $lastRefill;

    public function __construct(
        private readonly float $maxTokens = 100.0,
        private readonly float $refillRate = 10.0,
    ) {
        $this->tokens = $this->maxTokens;
        $this->lastRefill = microtime(true);
    }

    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        $this->refill();

        if ($this->tokens < 1.0) {
            // Back-pressure: wait until a token is available
            $waitSeconds = (1.0 - $this->tokens) / $this->refillRate;
            usleep((int) ($waitSeconds * 1_000_000));
            $this->refill();
        }

        $this->tokens -= 1.0;

        return $next($request);
    }

    private function refill(): void
    {
        $now = microtime(true);
        $elapsed = $now - $this->lastRefill;
        $this->tokens = min($this->maxTokens, $this->tokens + ($elapsed * $this->refillRate));
        $this->lastRefill = $now;
    }
}
