<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Contract: StreamInterceptor ──────────────────────────────────────
// Wraps a streaming call and its stream of responses.
// ─────────────────────────────────────────────────────────────────────

/**
 * Wraps a streaming call: it may change the request before calling
 * `$next` and decorate the generator `$next` returns (filter, map, count
 * the responses).
 *
 * Preconditions: the returned generator yields the responses of the
 * stream, in order, unless the interceptor filters them.
 *
 * Thread-safety: as for Interceptor.
 *
 * Side effects: whatever iterating `$next` does, plus the interceptor's
 * own.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Contract\StreamInterceptor;
 * use KaririCode\ServiceClient\Core\Interceptor\TimeoutInterceptor;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 * use KaririCode\ServiceClient\ValueObject\ServiceResponse;
 *
 * $policy = new TimeoutInterceptor(3.0);
 * assert($policy instanceof StreamInterceptor);
 * $events = $policy->interceptStream(
 *     ServiceRequest::sse('catalog', '/events'),
 *     static function (ServiceRequest $request): Generator {
 *         yield new ServiceResponse(200, $request->timeoutSeconds);
 *     },
 * );
 * assert(iterator_to_array($events)[0]->body === 3.0);
 * ```
 *
 * References: ADR-001; gRPC "Interceptors" (stream interceptors).
 *
 * @see https://grpc.io/docs/guides/interceptors/
 *
 * @api
 */
interface StreamInterceptor
{
    /**
     * @param callable(ServiceRequest): \Generator<int, ServiceResponse> $next
     *
     * @return \Generator<int, ServiceResponse>
     */
    public function interceptStream(ServiceRequest $request, callable $next): \Generator;
}
