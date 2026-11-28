<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Interceptor;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor ──────────────────────────────────────────────────────
// Logs outbound calls: service, method, status, duration.
// Duck-typed: accepts any callable(string, array): void logger.
// For KaririCode\Logging integration, use ObservabilityBridge.
// ──────────────────────────────────────────────────────────────────

final class LoggingInterceptor implements Interceptor
{
    /**
     * @param callable(string, array<string, mixed>): void $logger
     *   Signature matches PSR-3 LoggerInterface::info()
     */
    public function __construct(
        private readonly \Closure $logger,
    ) {
    }

    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        $start = hrtime(true);

        try {
            $response = $next($request);

            $durationMs = (hrtime(true) - $start) / 1_000_000;

            ($this->logger)('ServiceClient call completed', [
                'service' => $request->service,
                'method' => $request->method,
                'protocol' => $request->protocol->name,
                'status' => $response->statusCode,
                'duration_ms' => round($durationMs, 2),
            ]);

            return $response;
        } catch (\Throwable $e) {
            $durationMs = (hrtime(true) - $start) / 1_000_000;

            ($this->logger)('ServiceClient call failed', [
                'service' => $request->service,
                'method' => $request->method,
                'protocol' => $request->protocol->name,
                'error' => $e->getMessage(),
                'duration_ms' => round($durationMs, 2),
            ]);

            throw $e;
        }
    }
}
