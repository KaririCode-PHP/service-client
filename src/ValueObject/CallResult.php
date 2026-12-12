<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\ValueObject;

// ── Value Object: CallResult ─────────────────────────────────────────
// A unary call: response, attempts, duration and trace.
// ─────────────────────────────────────────────────────────────────────

/**
 * The outcome of a unary call: the response, how many attempts it took
 * (RetryInterceptor records them in the response's `attempts` metadata;
 * 1 without it), the total duration including retries and waits, and the
 * trace ID TracingInterceptor propagated (null without it).
 *
 * Preconditions: $attemptCount is at least 1.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $result = $client->call($request);
 *     $logger->info('charged', ['attempts' => $result->attemptCount, 'trace' => $result->traceId]);
 *
 * References: ADR-004; W3C Trace Context §3.2. ARFA 1.3 P2: immutable
 * values.
 *
 * @see https://www.w3.org/TR/trace-context/#traceparent-header
 *
 * @api
 */
final readonly class CallResult
{
    public function __construct(
        public ServiceResponse $response,
        public int $attemptCount = 1,
        public float $totalDurationMs = 0.0,
        public ?string $traceId = null,
    ) {}
}
