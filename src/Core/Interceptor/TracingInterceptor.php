<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Interceptor;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor: TracingInterceptor ──────────────────────────────────
// Propagates W3C Trace Context with a traceparent header.
// ─────────────────────────────────────────────────────────────────────

/**
 * Propagates W3C Trace Context: each request gets a `traceparent` header
 * (version 00, the trace ID, a new span ID, the sampled flag) and the
 * `_trace_id` and `_span_id` metadata; the response gets the trace ID in
 * its `trace_id` metadata, which ServiceClient reports in CallResult. The
 * trace ID comes from the provider (the active span of the application's
 * tracer); a provider that returns none, or an invalid one (not 32
 * lower-case hex digits, or all zeros), starts a new trace, as the
 * specification requires. The package does not propagate `tracestate`.
 *
 * Preconditions: none.
 *
 * Thread-safety: no state of its own.
 *
 * Side effects: draws random span and trace IDs from random_bytes().
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\Interceptor\TracingInterceptor;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $id = str_repeat('a', 32);
 * $policy = new TracingInterceptor(static fn(): string => $id);
 * $transport = RecordingTransport::answering(200);
 * $policy->intercept(ServiceRequest::http('catalog', 'GET', '/items'), $transport->send(...));
 * assert(str_starts_with($transport->last()->header('traceparent'), '00-' . $id . '-'));
 * ```
 *
 * References: ADR-007; W3C Trace Context Level 1 §3.2 (traceparent).
 *
 * @see https://www.w3.org/TR/trace-context/#traceparent-header
 *
 * @api
 */
final readonly class TracingInterceptor implements Interceptor, StreamInterceptor
{
    /** A trace ID: 32 lower-case hex digits, not all zeros. */
    private const string TRACE_ID = '/\A(?!0{32})[0-9a-f]{32}\z/';

    /** @param (\Closure(): mixed)|null $traceIdProvider returns the current trace ID, or null */
    public function __construct(private ?\Closure $traceIdProvider = null) {}

    #[\Override]
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        [$traced, $traceId] = $this->traced($request);

        return $next($traced)->withMetadata(['trace_id' => $traceId]);
    }

    #[\Override]
    public function interceptStream(ServiceRequest $request, callable $next): \Generator
    {
        [$traced, $traceId] = $this->traced($request);

        foreach ($next($traced) as $key => $event) {
            yield $key => $event->withMetadata(['trace_id' => $traceId]);
        }
    }

    /** @return array{ServiceRequest, string} */
    private function traced(ServiceRequest $request): array
    {
        $traceId = $this->traceId();
        $spanId = bin2hex(random_bytes(8));
        $traced = $request
            ->withHeaders(['traceparent' => "00-{$traceId}-{$spanId}-01"])
            ->withMetadata(['_trace_id' => $traceId, '_span_id' => $spanId]);

        return [$traced, $traceId];
    }

    public static function w3c(): self
    {
        return new self();
    }

    private function traceId(): string
    {
        /** @var mixed $provided Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $provided = $this->traceIdProvider === null ? null : ($this->traceIdProvider)();

        return is_string($provided) && preg_match(self::TRACE_ID, $provided) === 1 ? $provided : bin2hex(random_bytes(16));
    }
}
