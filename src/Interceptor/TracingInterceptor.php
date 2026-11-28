<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Interceptor;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor ──────────────────────────────────────────────────────
// Injects W3C Trace Context headers (traceparent, tracestate)
// into outbound requests for distributed tracing propagation.
//
// Built-in generates a random trace ID if none exists.
// For production, use Integration\ObservabilityBridge which
// reads from KaririCode\Observability's active span.
// ──────────────────────────────────────────────────────────────────

final class TracingInterceptor implements Interceptor
{
    /**
     * @param callable(): string|null $traceIdProvider
     *   Returns current trace ID. Null = generate random.
     */
    public function __construct(
        private readonly ?\Closure $traceIdProvider = null,
    ) {
    }

    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        $traceId = $this->traceIdProvider !== null
            ? ($this->traceIdProvider)()
            : $this->generateTraceId();

        $spanId = $this->generateSpanId();

        // W3C Trace Context: version-traceId-spanId-flags
        $traceparent = "00-{$traceId}-{$spanId}-01";

        $enriched = $request->withHeaders([
            'traceparent' => $traceparent,
        ])->withMetadata([
            '_trace_id' => $traceId,
            '_span_id' => $spanId,
        ]);

        return $next($enriched);
    }

    // ── Named Constructors ────────────────────────────────────────

    public static function w3c(): self
    {
        return new self();
    }

    // ── Internal ──────────────────────────────────────────────────

    private function generateTraceId(): string
    {
        return bin2hex(random_bytes(16));
    }

    private function generateSpanId(): string
    {
        return bin2hex(random_bytes(8));
    }
}
