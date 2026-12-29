<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Contract: Interceptor ────────────────────────────────────────────
// Wraps a unary call: the outbound side of middleware.
// ─────────────────────────────────────────────────────────────────────

/**
 * Wraps a unary call, as gRPC interceptors do: it may change the request
 * before calling `$next`, change the response after, call `$next` again
 * (a retry) or not at all (a short circuit), and catch what `$next` throws.
 *
 * Preconditions: `$next` is called at most as often as the interceptor
 * means to send the request; each call sends it again.
 *
 * Thread-safety: implementations that keep state across calls (a circuit,
 * a token bucket) keep it in the process, per instance.
 *
 * Side effects: whatever `$next` does, plus the interceptor's own.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Contract\Interceptor;
 * use KaririCode\ServiceClient\Core\Interceptor\TimeoutInterceptor;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 * use KaririCode\ServiceClient\ValueObject\ServiceResponse;
 *
 * $policy = new TimeoutInterceptor(4.0);
 * assert($policy instanceof Interceptor);
 * $response = $policy->intercept(
 *     ServiceRequest::http('catalog', 'GET', '/items'),
 *     static fn(ServiceRequest $request): ServiceResponse => new ServiceResponse(200, $request->timeoutSeconds),
 * );
 * assert($response->body === 4.0);
 * ```
 *
 * References: ADR-001; gRPC "Interceptors". ARFA 1.3 P3: composition over
 * inheritance.
 *
 * @see https://grpc.io/docs/guides/interceptors/
 *
 * @api
 */
interface Interceptor
{
    /** @param callable(ServiceRequest): ServiceResponse $next */
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse;
}
