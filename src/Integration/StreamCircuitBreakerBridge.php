<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Integration;

use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Contract\Resilience\ManualCircuitBreaker;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\Exception\CircuitOpenException;
use KaririCode\ServiceClient\Exception\TransportException;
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
 * Example: $factory->addGlobalStreamInterceptor(new StreamCircuitBreakerBridge($breaker));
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

        $settled = false;

        try {
            try {
                yield from $next($request);
            } catch (\Throwable $failure) {
                $settled = true;
                $this->breaker->recordFailure($permit, $failure);

                throw $failure;
            }

            $settled = true;
            $this->breaker->recordSuccess($permit);
        } finally {
            if (!$settled) {
                $this->breaker->recordFailure($permit, TransportException::channelClosed($request->service));
            }
        }
    }
}
