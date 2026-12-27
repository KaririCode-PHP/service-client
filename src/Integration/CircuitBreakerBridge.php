<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Integration;

use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Contract\Resilience\CircuitBreaker;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Exception\CircuitOpenException;
use KaririCode\ServiceClient\Exception\UpstreamErrorException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Integration: CircuitBreakerBridge ────────────────────────────────
// Runs calls inside a circuit breaker of kariricode/contract.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs each call inside a `Resilience\CircuitBreaker` of
 * kariricode/contract (kariricode/circuit-breaker implements it, with
 * state shared between workers). A 5xx response counts as a failure: it
 * travels through the breaker as UpstreamErrorException and comes back
 * out as the response. A rejected call becomes CircuitOpenException for
 * the service, with the breaker's Retry-After; every other exception is
 * rethrown unchanged.
 *
 * One breaker guards one dependency: wrap a service, not the whole client.
 *
 * Preconditions: none.
 *
 * Thread-safety: no state of its own; the breaker keeps the circuit.
 *
 * Side effects: the breaker records each outcome.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Integration\CircuitBreakerBridge;
 * use KaririCode\ServiceClient\Tests\Unit\Double\FakeCircuitBreaker;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $breaker = new FakeCircuitBreaker();
 * $policy = new CircuitBreakerBridge($breaker);
 * $transport = RecordingTransport::answering(200, 'available');
 * assert($policy->intercept(ServiceRequest::http('catalog', 'GET', '/items'), $transport->send(...))->body === 'available');
 * assert($breaker->successes === 1);
 * ```
 *
 * References: ADR-007; kariricode/contract Resilience\CircuitBreaker;
 * Nygard, Release It! (2nd ed.), ch. 5.
 *
 * @see https://martinfowler.com/bliki/CircuitBreaker.html
 *
 * @api
 */
final readonly class CircuitBreakerBridge implements Interceptor
{
    public function __construct(private CircuitBreaker $breaker) {}

    /** @throws CircuitOpenException When the breaker rejects the call */
    #[\Override]
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        try {
            return $this->breaker->execute(static function () use ($request, $next): ServiceResponse {
                $response = $next($request);

                if ($response->isServerError()) {
                    throw UpstreamErrorException::serverError($request->service, $response);
                }

                return $response;
            });
        } catch (Runtime $failure) {
            return $this->settle(failure: $failure, request: $request);
        }
    }

    /**
     * Turns what left the breaker into the call's outcome: the response a
     * 5xx carried, CircuitOpenException for a rejection, the failure itself
     * otherwise.
     *
     * @throws Runtime
     */
    private function settle(Runtime $failure, ServiceRequest $request): ServiceResponse
    {
        return match (true) {
            $failure instanceof UpstreamErrorException => $failure->response,
            $failure instanceof CallNotPermittedException && !$failure instanceof CircuitOpenException => throw CircuitOpenException::circuitOpen(service: $request->service, retryAfterSeconds: $failure->retryAfterSeconds, previous: $failure),
            default => throw $failure,
        };
    }
}
