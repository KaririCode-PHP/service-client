<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Interceptor;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor ──────────────────────────────────────────────────────
// Lightweight circuit breaker: CLOSED → OPEN → HALF_OPEN.
// Tracks failures per service name.
//
// Built-in for zero-dependency usage. For production, use
// Integration\CircuitBreakerBridge → KaririCode\CircuitBreaker.
// ──────────────────────────────────────────────────────────────────

final class CircuitBreakerInterceptor implements Interceptor
{
    /** @var array<string, int> */
    private array $failureCount = [];

    /** @var array<string, float> */
    private array $openUntil = [];

    /** @var array<string, bool> Track HALF_OPEN state per service */
    private array $halfOpen = [];

    public function __construct(
        private readonly int $failureThreshold = 5,
        private readonly float $openDurationSeconds = 30.0,
    ) {
    }

    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        $service = $request->service;

        if ($this->isOpen($service)) {
            throw ServiceClientException::circuitOpen($service);
        }

        try {
            $response = $next($request);

            if ($response->isServerError()) {
                $this->recordFailure($service);
            } else {
                $this->recordSuccess($service);
            }

            return $response;
        } catch (\Throwable $e) {
            $this->recordFailure($service);

            throw $e;
        }
    }

    // ── State Management ──────────────────────────────────────────

    private function isOpen(string $service): bool
    {
        if (!isset($this->openUntil[$service])) {
            return false;
        }

        if (microtime(true) >= $this->openUntil[$service]) {
            // Transition to HALF_OPEN: reset counter, allow one probe
            unset($this->openUntil[$service]);
            $this->failureCount[$service] = 0;
            $this->halfOpen[$service] = true;

            return false;
        }

        return true;
    }

    private function recordFailure(string $service): void
    {
        $this->failureCount[$service] = ($this->failureCount[$service] ?? 0) + 1;

        // In HALF_OPEN: single failure immediately re-opens
        if (isset($this->halfOpen[$service])) {
            unset($this->halfOpen[$service]);
            $this->openUntil[$service] = microtime(true) + $this->openDurationSeconds;

            return;
        }

        if ($this->failureCount[$service] >= $this->failureThreshold) {
            $this->openUntil[$service] = microtime(true) + $this->openDurationSeconds;
        }
    }

    private function recordSuccess(string $service): void
    {
        $this->failureCount[$service] = 0;
        unset($this->openUntil[$service], $this->halfOpen[$service]);
    }
}
