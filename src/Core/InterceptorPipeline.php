<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Core: InterceptorPipeline ────────────────────────────────────────
// Chains interceptors around a transport, left to right.
// ─────────────────────────────────────────────────────────────────────

/**
 * Chains interceptors around a transport call, the outbound mirror of a
 * middleware pipeline: the first interceptor added runs first and sees
 * the response last (`auth → retry → breaker → transport`). Unary and
 * stream interceptors are kept apart; adding one returns a new pipeline.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; one pipeline serves every call.
 *
 * Side effects: none of its own; execute() runs the interceptors and the
 * transport.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\InterceptorPipeline;
 * use KaririCode\ServiceClient\Core\Interceptor\TimeoutInterceptor;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $pipeline = (new InterceptorPipeline())->addInterceptor(new TimeoutInterceptor(2.0));
 * $transport = RecordingTransport::answering(200, 'available');
 * $response = $pipeline->execute(ServiceRequest::http('catalog', 'GET', '/items'), $transport->send(...));
 * assert($response->body === 'available' && $transport->last()->timeoutSeconds === 2.0);
 * ```
 *
 * References: ADR-001; gRPC "Interceptors". ARFA 1.3 P3: composition.
 *
 * @see https://grpc.io/docs/guides/interceptors/
 *
 * @api
 */
final readonly class InterceptorPipeline
{
    /**
     * @param list<Interceptor>       $interceptors
     * @param list<StreamInterceptor> $streamInterceptors
     */
    public function __construct(
        private array $interceptors = [],
        private array $streamInterceptors = [],
    ) {}

    public function addInterceptor(Interceptor $interceptor): self
    {
        return new self([...$this->interceptors, $interceptor], $this->streamInterceptors);
    }

    public function addStreamInterceptor(StreamInterceptor $interceptor): self
    {
        return new self($this->interceptors, [...$this->streamInterceptors, $interceptor]);
    }

    /** @param callable(ServiceRequest): ServiceResponse $transport */
    public function execute(ServiceRequest $request, callable $transport): ServiceResponse
    {
        $next = $transport;

        foreach (array_reverse($this->interceptors) as $interceptor) {
            $inner = $next;
            $next = static fn(ServiceRequest $current): ServiceResponse => $interceptor->intercept($current, $inner);
        }

        return $next($request);
    }

    /**
     * @param callable(ServiceRequest): \Generator<int, ServiceResponse> $transport
     *
     * @return \Generator<int, ServiceResponse>
     */
    public function executeStream(ServiceRequest $request, callable $transport): \Generator
    {
        $next = $transport;

        foreach (array_reverse($this->streamInterceptors) as $interceptor) {
            $inner = $next;
            $next = static fn(ServiceRequest $current): \Generator => $interceptor->interceptStream($current, $inner);
        }

        return $next($request);
    }
}
