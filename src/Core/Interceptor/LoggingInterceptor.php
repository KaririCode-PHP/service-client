<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Interceptor;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor: LoggingInterceptor ──────────────────────────────────
// Logs each call: service, method, status, duration.
// ─────────────────────────────────────────────────────────────────────

/**
 * Logs each call through a closure with the signature of PSR-3's info():
 * a message and a context with the service, method, protocol, status (or
 * the error message) and duration. Nothing that may carry a secret is
 * logged: no headers, payloads, bodies or URLs, and the package's
 * exception messages leave them out too.
 *
 * Preconditions: none.
 *
 * Thread-safety: no state of its own.
 *
 * Side effects: calls the logger once per call.
 *
 * Example:
 *
 *     $logging = new LoggingInterceptor($logger->info(...));
 *
 * References: ADR-001; PSR-3; OWASP ASVS 5.0 V16 (security logging).
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final readonly class LoggingInterceptor implements Interceptor, StreamInterceptor
{
    /** @param \Closure(string, array<string, mixed>): void $logger */
    public function __construct(private \Closure $logger) {}

    #[\Override]
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        $start = hrtime(true);
        $context = ['service' => $request->service, 'method' => $request->method, 'protocol' => $request->protocol->name];

        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            ($this->logger)('ServiceClient call failed', [...$context, 'error' => $exception->getMessage(), 'duration_ms' => $this->elapsed($start)]);

            throw $exception;
        }

        ($this->logger)('ServiceClient call completed', [...$context, 'status' => $response->statusCode, 'duration_ms' => $this->elapsed($start)]);

        return $response;
    }

    #[\Override]
    public function interceptStream(ServiceRequest $request, callable $next): \Generator
    {
        $start = hrtime(true);
        $outcome = 'cancelled';

        try {
            yield from $next($request);
            $outcome = 'completed';
        } catch (\Throwable $failure) {
            $outcome = 'failed';

            throw $failure;
        } finally {
            try {
                ($this->logger)('ServiceClient stream ended', [
                    'service' => $request->service,
                    'outcome' => $outcome,
                    'duration_ms' => $this->elapsed($start),
                ]);
            } catch (\Throwable) {
                // Diagnostics must not replace an upstream failure during cleanup.
            }
        }
    }

    private function elapsed(int $start): float
    {
        return round((hrtime(true) - $start) / 1_000_000, 2);
    }
}
