<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Core ─────────────────────────────────────────────────────────────
// Chains interceptors into a pipeline, executing left-to-right.
// The outbound mirror of the Router's middleware pipeline.
//
// Pipeline builds a nested callable stack:
//   auth → retry → circuitBreak → trace → transport.send()
// Each interceptor receives (request, next) and can:
//   - Modify the request before calling next
//   - Modify the response after calling next
//   - Short-circuit by returning without calling next
//   - Wrap next in try/catch for error handling
// ──────────────────────────────────────────────────────────────────

final class InterceptorPipeline
{
    /** @var list<Interceptor> */
    private array $interceptors = [];

    /** @var list<StreamInterceptor> */
    private array $streamInterceptors = [];

    public function addInterceptor(Interceptor $interceptor): self
    {
        $clone = clone $this;
        $clone->interceptors = [...$this->interceptors, $interceptor];

        return $clone;
    }

    public function addStreamInterceptor(StreamInterceptor $interceptor): self
    {
        $clone = clone $this;
        $clone->streamInterceptors = [...$this->streamInterceptors, $interceptor];

        return $clone;
    }

    /**
     * Executes the interceptor chain for a unary call.
     *
     * @param callable(ServiceRequest): ServiceResponse $transport
     */
    public function execute(ServiceRequest $request, callable $transport): ServiceResponse
    {
        $chain = $this->buildChain($transport);

        return $chain($request);
    }

    /**
     * Executes the stream interceptor chain.
     *
     * @param callable(ServiceRequest): \Generator<int, ServiceResponse> $transport
     * @return \Generator<int, ServiceResponse>
     */
    public function executeStream(ServiceRequest $request, callable $transport): \Generator
    {
        $chain = $this->buildStreamChain($transport);

        return $chain($request);
    }

    // ── Internal ──────────────────────────────────────────────────

    /**
     * @param callable(ServiceRequest): ServiceResponse $terminal
     * @return callable(ServiceRequest): ServiceResponse
     */
    private function buildChain(callable $terminal): callable
    {
        $next = $terminal;

        // Wrap from right to left so execution order is left to right
        foreach (array_reverse($this->interceptors) as $interceptor) {
            $current = $next;
            $next = static fn (ServiceRequest $req): ServiceResponse => $interceptor->intercept($req, $current);
        }

        return $next;
    }

    /**
     * @param callable(ServiceRequest): \Generator<int, ServiceResponse> $terminal
     * @return callable(ServiceRequest): \Generator<int, ServiceResponse>
     */
    private function buildStreamChain(callable $terminal): callable
    {
        $next = $terminal;

        foreach (array_reverse($this->streamInterceptors) as $interceptor) {
            $current = $next;
            $next = static fn (ServiceRequest $req): \Generator => $interceptor->interceptStream($req, $current);
        }

        return $next;
    }
}
