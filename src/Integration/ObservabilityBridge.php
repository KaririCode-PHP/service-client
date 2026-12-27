<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Integration;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Exception\ScCode;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Integration: ObservabilityBridge ─────────────────────────────────
// Reports spans and metrics of calls through callbacks.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports each call to the application's tracer and metrics through two
 * callbacks, since kariricode/contract defines no tracer or metrics
 * interface: a span named `service_client.<service>.<method>` with the
 * service, method, protocol, status (or a stable error token) and duration, and the
 * metrics `service_client_duration_ms` (labelled by service and status)
 * or `service_client_errors_total` (labelled by service).
 *
 * Preconditions: none; a missing callback is skipped.
 *
 * Thread-safety: no state of its own.
 *
 * Side effects: calls the callbacks once per call.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Integration\ObservabilityBridge;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $spans = [];
 * $policy = new ObservabilityBridge(spanFactory: static function (string $name, array $attributes) use (&$spans): void {
 *     $spans[$name] = $attributes;
 * });
 * $transport = RecordingTransport::answering(200, 'available');
 * $policy->intercept(ServiceRequest::http('catalog', 'GET', '/items'), $transport->send(...));
 * assert($spans['service_client.catalog.GET']['status'] === 200);
 * ```
 *
 * References: ADR-003, ADR-007; OpenTelemetry semantic conventions for
 * RPC spans.
 *
 * @see https://opentelemetry.io/docs/specs/semconv/rpc/
 *
 * @api
 */
final readonly class ObservabilityBridge implements Interceptor
{
    /**
     * @param (\Closure(string, array<string, mixed>): void)|null         $spanFactory    records a finished span
     * @param (\Closure(string, float, array<string, string>): void)|null $metricRecorder records a metric
     */
    public function __construct(
        private ?\Closure $spanFactory = null,
        private ?\Closure $metricRecorder = null,
    ) {}

    #[\Override]
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        $name = 'service_client.' . $request->service . '.' . $request->method;
        $start = hrtime(true);

        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            $this->span($name, ['service' => $request->service, 'error' => $this->failureCode($exception), 'duration_ms' => $this->elapsed($start)]);
            $this->metric(name: 'service_client_errors_total', value: 1.0, labels: ['service' => $request->service]);

            throw $exception;
        }

        $duration = $this->elapsed($start);
        $this->span($name, [
            'service' => $request->service,
            'method' => $request->method,
            'protocol' => $request->protocol->name,
            'status' => $response->statusCode,
            'duration_ms' => $duration,
        ]);
        $this->metric(name: 'service_client_duration_ms', value: $duration, labels: ['service' => $request->service, 'status' => (string) $response->statusCode]);

        return $response;
    }

    /** @param array<string, mixed> $attributes */
    private function span(string $name, array $attributes): void
    {
        if ($this->spanFactory !== null) {
            ($this->spanFactory)($name, $attributes);
        }
    }

    /** @param array<string, string> $labels */
    private function metric(string $name, float $value, array $labels): void
    {
        if ($this->metricRecorder !== null) {
            ($this->metricRecorder)($name, $value, $labels);
        }
    }

    private function failureCode(\Throwable $failure): string
    {
        $code = $failure->getCode();

        return $failure instanceof ServiceClientException && is_int($code) && ScCode::tryFrom($code) !== null
            ? ScCode::prefix() . '_' . $code
            : 'external_failure';
    }

    private function elapsed(int $start): float
    {
        return (hrtime(true) - $start) / 1_000_000;
    }
}
