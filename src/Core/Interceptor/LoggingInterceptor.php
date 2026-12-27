<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Interceptor;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\Exception\ScCode;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor: LoggingInterceptor ──────────────────────────────────
// Logs each call: service, method, status, duration.
// ─────────────────────────────────────────────────────────────────────

/**
 * Logs each call through a closure with the signature of PSR-3's info():
 * a message and a context with the service, method, protocol, status (or
 * a stable failure code) and duration. Exceptions may carry arbitrary
 * sensitive text, including from custom transports and legacy constructors;
 * no exception message, header, payload, body or URL is logged. The optional
 * diagnostic callback cannot replace the result or the original failure.
 *
 * Preconditions: none.
 *
 * Thread-safety: no state of its own.
 *
 * Side effects: calls the logger once per call.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\Interceptor\LoggingInterceptor;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $entries = [];
 * $policy = new LoggingInterceptor(static function (string $message, array $context) use (&$entries): void {
 *     $entries[] = $context;
 * });
 * $transport = RecordingTransport::answering(200, 'available');
 * $response = $policy->intercept(ServiceRequest::http('catalog', 'GET', '/items'), $transport->send(...));
 * assert($response->body === 'available');
 * assert($entries[0]['service'] === 'catalog');
 * ```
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
            $this->report('ServiceClient call failed', [...$context, 'error' => $this->failureCode($exception), 'duration_ms' => $this->elapsed($start)]);

            throw $exception;
        }

        $this->report('ServiceClient call completed', [...$context, 'status' => $response->statusCode, 'duration_ms' => $this->elapsed($start)]);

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
            $this->report('ServiceClient stream ended', [
                'service' => $request->service,
                'outcome' => $outcome,
                'duration_ms' => $this->elapsed($start),
            ]);
        }
    }

    private function failureCode(\Throwable $failure): string
    {
        $code = $failure->getCode();

        return $failure instanceof ServiceClientException && is_int($code) && ScCode::tryFrom($code) !== null
            ? ScCode::prefix() . '_' . $code
            : 'external_failure';
    }

    /** @param array<string, mixed> $context */
    private function report(string $message, array $context): void
    {
        try {
            ($this->logger)($message, $context);
        } catch (\Throwable) {
            // Optional diagnostics are not an execution or admission authority.
        }
    }

    private function elapsed(int $start): float
    {
        return round((hrtime(true) - $start) / 1_000_000, 2);
    }
}
