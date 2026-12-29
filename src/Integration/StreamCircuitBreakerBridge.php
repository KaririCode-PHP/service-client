<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Integration;

use KaririCode\ServiceClient\Exception\ChannelClosedException;
use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Contract\Resilience\CallPermit;
use KaririCode\Contract\Resilience\ManualCircuitBreaker;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\Exception\CircuitOpenException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;

/**
 * Holds a single permit until the upstream generator ends.
 *
 * Preconditions: register directly around a transport that throws on opening failure.
 * Use one breaker per dependency.
 *
 * Thread-safety: permits belong to each generator. The breaker owns shared state.
 *
 * Side effects: acquires and settles one permit for each admitted stream.
 * Consumer abandonment reports ChannelClosed for breaker classification.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Integration\StreamCircuitBreakerBridge;
 * use KaririCode\ServiceClient\Tests\Unit\Double\FakeCircuitBreaker;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 * use KaririCode\ServiceClient\ValueObject\ServiceResponse;
 *
 * $breaker = new FakeCircuitBreaker();
 * $policy = new StreamCircuitBreakerBridge($breaker);
 * $events = $policy->interceptStream(ServiceRequest::sse('catalog', '/events'), static function (): Generator {
 *     yield new ServiceResponse(200, 'available');
 * });
 * assert(iterator_to_array($events)[0]->body === 'available');
 * assert(count($breaker->acquiredPermits) === 1 && $breaker->settledPermits === $breaker->acquiredPermits);
 * assert($breaker->successes === 1);
 * ```
 *
 * References: ADR-001 and the ManualCircuitBreaker contract.
 *
 * @api
 */
final readonly class StreamCircuitBreakerBridge implements StreamInterceptor
{
    public function __construct(private ManualCircuitBreaker $breaker) {}

    #[\Override]
    public function interceptStream(ServiceRequest $request, callable $next): \Generator
    {
        try {
            $permit = $this->breaker->acquirePermit();
        } catch (CallNotPermittedException $denied) {
            throw CircuitOpenException::circuitOpen(service: $request->service, retryAfterSeconds: $denied->retryAfterSeconds, previous: $denied);
        }

        $completed = false;
        $error = null;

        try {
            yield from $next($request);
            $completed = true;
        } catch (\Throwable $failure) {
            $error = $failure;

            throw $failure;
        } finally {
            $this->settle(permit: $permit, service: $request->service, completed: $completed, error: $error);
        }
    }

    /** Destruction of a suspended generator enters finally without an exception. */
    private function settle(CallPermit $permit, string $service, bool $completed, ?\Throwable $error): void
    {
        if ($completed) {
            $this->breaker->recordSuccess($permit);

            return;
        }

        $this->breaker->recordFailure($permit, $error ?? ChannelClosedException::channelClosed($service));
    }
}
