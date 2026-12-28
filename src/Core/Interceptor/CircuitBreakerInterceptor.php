<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Interceptor;

use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Exception\CircuitOpenException;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\ResponseException;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor: CircuitBreakerInterceptor ───────────────────────────
// A per-service circuit breaker in process memory.
// ─────────────────────────────────────────────────────────────────────

/**
 * A circuit breaker per service name, kept in process memory: closed, it
 * counts consecutive failures; at the threshold it opens and rejects
 * calls with CircuitOpenException (with the seconds left) for the open
 * duration; then it lets one trial call through (half-open), which closes
 * the circuit on success and reopens it on failure. A failure is a 5xx
 * response, a TransportException, a ResponseException or an exception
 * from outside the package; a rejected request or a configuration error
 * is the caller's fault and does not count. Time comes from the monotonic
 * clock. For state shared between workers, use CircuitBreakerBridge.
 *
 * Preconditions: failureThreshold ≥ 1 and openDurationSeconds > 0.
 *
 * Thread-safety: state lives in the instance; it is not shared between
 * processes, and on PHP-FPM it starts closed on every request.
 *
 * Side effects: none beyond its state.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\Interceptor\CircuitBreakerInterceptor;
 * use KaririCode\ServiceClient\Exception\CircuitOpenException;
 * use KaririCode\ServiceClient\Tests\Unit\Double\FakeClock;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $clock = new FakeClock();
 * $policy = new CircuitBreakerInterceptor(failureThreshold: 1, openDurationSeconds: 5.0, clock: $clock->reader());
 * $transport = RecordingTransport::answering(503);
 * $request = ServiceRequest::http('catalog', 'GET', '/items');
 * assert($policy->intercept($request, $transport->send(...))->statusCode === 503);
 * try {
 *     $policy->intercept($request, $transport->send(...));
 *     throw new LogicException('Circuit should be open');
 * } catch (CircuitOpenException $refusal) {
 *     assert($refusal->retryAfterSeconds === 5 && count($transport->requests) === 1);
 * }
 * ```
 *
 * References: ADR-007; Nygard, Release It! (2nd ed.), ch. 5 "Circuit
 * Breaker"; Fowler, "CircuitBreaker" (2014).
 *
 * @see https://martinfowler.com/bliki/CircuitBreaker.html
 *
 * @api
 */
final class CircuitBreakerInterceptor implements Interceptor
{
    /** @var array<string, int> consecutive failures per service */
    private array $failures = [];

    /** @var array<string, float> when each open circuit may admit a trial, in clock seconds */
    private array $openUntil = [];

    /** @var \Closure(): float */
    private readonly \Closure $clock;

    /**
     * @param (\Closure(): float)|null $clock seconds on a monotonic clock; hrtime() when null
     *
     * @throws ConfigurationException When the threshold or the open duration is out of range
     */
    public function __construct(
        private readonly int $failureThreshold = 5,
        private readonly float $openDurationSeconds = 30.0,
        ?\Closure $clock = null,
    ) {
        if ($failureThreshold < 1 || !($openDurationSeconds > 0.0)) {
            throw InvalidConfigurationException::circuitBreakerSettingsInvalid();
        }

        $this->clock = $clock ?? static fn(): float => (float) hrtime(true) / 1e9;
    }

    #[\Override]
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        $service = $request->service;
        $this->admit($service);

        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            if ($this->countsAsFailure($exception)) {
                $this->recordFailure($service);
            }

            throw $exception;
        }

        if ($response->isServerError()) {
            $this->recordFailure($service);
        } else {
            $this->recordSuccess($service);
        }

        return $response;
    }

    /**
     * Rejects the call while the circuit is open; once the open duration
     * is over, admits it as the half-open trial: one more failure reopens.
     *
     * @throws CircuitOpenException When the circuit is open
     */
    private function admit(string $service): void
    {
        if (!isset($this->openUntil[$service])) {
            return;
        }

        $remaining = $this->openUntil[$service] - ($this->clock)();

        if ($remaining > 0.0) {
            throw CircuitOpenException::circuitOpen($service, max(1, (int) ceil($remaining)));
        }

        unset($this->openUntil[$service]);
        $this->failures[$service] = $this->failureThreshold - 1;
    }

    private function countsAsFailure(\Throwable $exception): bool
    {
        return !$exception instanceof ServiceClientException
            || $exception instanceof TransportException
            || $exception instanceof ResponseException;
    }

    private function recordFailure(string $service): void
    {
        $this->failures[$service] = ($this->failures[$service] ?? 0) + 1;

        if ($this->failures[$service] >= $this->failureThreshold) {
            $this->openUntil[$service] = ($this->clock)() + $this->openDurationSeconds;
        }
    }

    private function recordSuccess(string $service): void
    {
        unset($this->failures[$service]);
    }
}
