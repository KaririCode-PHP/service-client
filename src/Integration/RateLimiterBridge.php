<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Integration;

use KaririCode\Contract\Resilience\RateLimiter;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Integration: RateLimiterBridge ───────────────────────────────────
// Admits calls through a rate limiter of kariricode/contract.
// ─────────────────────────────────────────────────────────────────────

/**
 * Admits each call through a `Resilience\RateLimiter` of
 * kariricode/contract (kariricode/rate-limiter implements it, with the
 * quota shared between workers), keyed by service. A denied call is not
 * sent: the caller gets a 429 response with the limiter's Retry-After
 * header and `rate_limited` metadata, which RetryInterceptor may wait out.
 *
 * Preconditions: none.
 *
 * Thread-safety: no state of its own; the limiter keeps the quota.
 *
 * Side effects: the limiter consumes one unit per admitted call.
 *
 * Example:
 *
 *     $pipeline = new InterceptorPipeline()->addInterceptor(new RateLimiterBridge($limiter));
 *
 * References: ADR-007; kariricode/contract Resilience\RateLimiter; RFC
 * 6585 §4 (429); RFC 9110 §10.2.3 (Retry-After).
 *
 * @see https://www.rfc-editor.org/rfc/rfc6585#section-4
 *
 * @api
 */
final readonly class RateLimiterBridge implements Interceptor, StreamInterceptor
{
    public function __construct(private RateLimiter $limiter, private string $keyPrefix = 'service-client:') {}

    #[\Override]
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        return $this->denial($request) ?? $next($request);
    }

    #[\Override]
    public function interceptStream(ServiceRequest $request, callable $next): \Generator
    {
        $denial = $this->denial($request);

        if ($denial !== null) {
            yield $denial;

            return;
        }

        yield from $next($request);
    }

    private function denial(ServiceRequest $request): ?ServiceResponse
    {
        $decision = $this->limiter->attempt($this->keyPrefix . $request->service);

        if ($decision->allowed) {
            return null;
        }

        return new ServiceResponse(
            statusCode: 429,
            body: ['error' => 'Rate limit exceeded for service ' . $request->service],
            headers: ['Retry-After' => (string) $decision->retryAfter],
            metadata: ['rate_limited' => true],
        );
    }
}
