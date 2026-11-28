<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Integration;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Integration ──────────────────────────────────────────────────────
// Delegates tracing and metrics to KaririCode\Observability.
// Duck-typed: accepts span creator and metric recorder callables.
//
// Dual-mode:
//   Standalone: generates W3C traceparent + logs duration
//   Ecosystem:  creates spans via Observability's Tracer
// ──────────────────────────────────────────────────────────────────

final class ObservabilityBridge implements Interceptor
{
    /**
     * @param callable(string, array<string, mixed>): void|null $spanFactory
     *   fn(operationName, attributes) — creates and finishes a span
     * @param callable(string, float, array<string, string>): void|null $metricRecorder
     *   fn(metricName, value, labels) — records a metric
     */
    public function __construct(
        private readonly ?\Closure $spanFactory = null,
        private readonly ?\Closure $metricRecorder = null,
    ) {
    }

    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        $operationName = 'service_client.' . $request->service . '.' . $request->method;
        $start = hrtime(true);

        try {
            $response = $next($request);

            $durationMs = (hrtime(true) - $start) / 1_000_000;

            $this->recordSpan($operationName, [
                'service' => $request->service,
                'method' => $request->method,
                'protocol' => $request->protocol->name,
                'status' => $response->statusCode,
                'duration_ms' => $durationMs,
            ]);

            $this->recordMetric('service_client_duration_ms', $durationMs, [
                'service' => $request->service,
                'status' => (string) $response->statusCode,
            ]);

            return $response;
        } catch (\Throwable $e) {
            $durationMs = (hrtime(true) - $start) / 1_000_000;

            $this->recordSpan($operationName, [
                'service' => $request->service,
                'error' => $e->getMessage(),
                'duration_ms' => $durationMs,
            ]);

            $this->recordMetric('service_client_errors_total', 1.0, [
                'service' => $request->service,
            ]);

            throw $e;
        }
    }

    /** @param array<string, mixed> $attributes */
    private function recordSpan(string $name, array $attributes): void
    {
        if ($this->spanFactory !== null) {
            ($this->spanFactory)($name, $attributes);
        }
    }

    /** @param array<string, string> $labels */
    private function recordMetric(string $name, float $value, array $labels): void
    {
        if ($this->metricRecorder !== null) {
            ($this->metricRecorder)($name, $value, $labels);
        }
    }
}
