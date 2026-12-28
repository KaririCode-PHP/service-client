<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Interceptor;

use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor: RateLimitInterceptor ────────────────────────────────
// A token bucket in process memory that waits for a token.
// ─────────────────────────────────────────────────────────────────────

/**
 * A token bucket shared by every call through the instance: `maxTokens`
 * calls at once, refilled at `refillRate` tokens per second. A call that
 * finds the bucket empty waits until a token is due (back-pressure), so
 * the downstream service sees at most the configured rate from this
 * process. Time comes from the monotonic clock. To limit across workers,
 * or to reject rather than wait, use RateLimiterBridge.
 *
 * Preconditions: maxTokens ≥ 1 and refillRate > 0.
 *
 * Thread-safety: the bucket lives in the instance; it is not shared
 * between processes, and on PHP-FPM it starts full on every request.
 *
 * Side effects: blocks the worker while waiting for a token.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\Interceptor\RateLimitInterceptor;
 * use KaririCode\ServiceClient\Tests\Unit\Double\FakeClock;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $clock = new FakeClock();
 * $policy = new RateLimitInterceptor(maxTokens: 1, refillRate: 1.0, clock: $clock->reader(), sleep: $clock->sleeper());
 * $transport = RecordingTransport::answering(200, 'available');
 * $request = ServiceRequest::http('catalog', 'GET', '/items');
 * $policy->intercept($request, $transport->send(...));
 * $policy->intercept($request, $transport->send(...));
 * assert(count($transport->requests) === 2 && $clock->now === 1001.0);
 * ```
 *
 * References: ADR-007; Tanenbaum and Wetherall, Computer Networks (5th
 * ed.), §5.4.2 "token bucket".
 *
 * @see https://en.wikipedia.org/wiki/Token_bucket
 *
 * @api
 */
final class RateLimitInterceptor implements Interceptor
{
    private float $tokens;

    private float $lastRefill;

    /** @var \Closure(): float */
    private readonly \Closure $clock;

    /** @var \Closure(int): void */
    private readonly \Closure $sleep;

    /**
     * @param (\Closure(): float)|null $clock seconds on a monotonic clock; hrtime() when null
     * @param (\Closure(int): void)|null $sleep waits the given microseconds; usleep() when null
     *
     * @throws ConfigurationException When the capacity or the rate is out of range
     */
    public function __construct(
        private readonly float $maxTokens = 100.0,
        private readonly float $refillRate = 10.0,
        ?\Closure $clock = null,
        ?\Closure $sleep = null,
    ) {
        if (!($maxTokens >= 1.0 && $refillRate > 0.0)) {
            throw InvalidConfigurationException::rateLimitSettingsInvalid();
        }

        $this->clock = $clock ?? static fn(): float => (float) hrtime(true) / 1e9;
        $this->sleep = $sleep ?? static function (int $microseconds): void {
            usleep($microseconds);
        };
        $this->tokens = $maxTokens;
        $this->lastRefill = ($this->clock)();
    }

    #[\Override]
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        $this->refill();

        if ($this->tokens < 1.0) {
            ($this->sleep)((int) ceil((1.0 - $this->tokens) / $this->refillRate * 1_000_000.0));
            $this->refill();
        }

        $this->tokens -= 1.0;

        return $next($request);
    }

    private function refill(): void
    {
        $now = ($this->clock)();
        $this->tokens = min($this->maxTokens, $this->tokens + ($now - $this->lastRefill) * $this->refillRate);
        $this->lastRefill = $now;
    }
}
