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
 *     public function interceptStream(ServiceRequest $request, callable $next): \Generator
 *     {
 *         foreach ($next($request) as $event) {
 *             if ($event->metadata['event_type'] !== 'heartbeat') {
 *                 yield $event;
 *             }
 *         }
 *     }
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
