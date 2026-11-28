<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Integration;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Integration ──────────────────────────────────────────────────────
// Delegates circuit breaking to KaririCode\CircuitBreaker.
// Duck-typed: accepts any object with execute(callable): mixed.
// Falls back to built-in CircuitBreakerInterceptor if unavailable.
// ──────────────────────────────────────────────────────────────────

final class CircuitBreakerBridge implements Interceptor
{
    /**
     * @param object $circuitBreaker Must have execute(callable): mixed
     */
    public function __construct(
        private readonly object $circuitBreaker,
    ) {
    }

    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        if (!method_exists($this->circuitBreaker, 'execute')) {
            return $next($request);
        }

        try {
            return $this->circuitBreaker->execute(
                static fn (): ServiceResponse => $next($request),
            );
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'circuit') || str_contains($e->getMessage(), 'open')) {
                throw ServiceClientException::circuitOpen($request->service);
            }

            throw ServiceClientException::transportError($request->service, $e->getMessage(), $e);
        }
    }
}
