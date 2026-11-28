<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Interceptor;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor ──────────────────────────────────────────────────────
// Retries failed requests with configurable backoff.
//
// Built-in exponential backoff with jitter (full jitter strategy
// per AWS Architecture Blog). Optionally composes with
// KaririCode\AsyncHelper\BackoffStrategy via Integration bridge.
//
// Idempotent methods (GET, HEAD, PUT, DELETE, OPTIONS) retry on
// any 5xx. Non-idempotent (POST) only retry on 502, 503, 504.
// ──────────────────────────────────────────────────────────────────

final class RetryInterceptor implements Interceptor
{
    private const IDEMPOTENT_METHODS = ['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS', 'QUERY'];

    private const ALWAYS_RETRY_CODES = [502, 503, 504, 429];

    private const IDEMPOTENT_RETRY_CODES = [500, 507, 510];

    /**
     * @param callable(int): void|null $sleepFn For testing — defaults to usleep()
     */
    public function __construct(
        private readonly int $maxAttempts = 3,
        private readonly int $baseDelayMs = 200,
        private readonly float $multiplier = 2.0,
        private readonly int $maxDelayMs = 10_000,
        private readonly float $jitter = 0.5,
        private readonly ?\Closure $sleepFn = null,
    ) {
    }

    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        $lastResponse = null;
        $lastException = null;

        for ($attempt = 1; $attempt <= $this->maxAttempts; $attempt++) {
            try {
                $response = $next($request);

                if (!$this->shouldRetry($request, $response, $attempt)) {
                    return $response;
                }

                $lastResponse = $response;
            } catch (\Throwable $e) {
                $lastException = $e;

                if ($attempt === $this->maxAttempts) {
                    throw $e;
                }

                // Only retry on transient errors (connection, timeout, transport).
                // Non-transient errors (serialization, config) must not be retried.
                if (!$this->isTransientException($e)) {
                    throw $e;
                }
            }

            if ($attempt < $this->maxAttempts) {
                $this->delay($attempt);
            }
        }

        if ($lastResponse !== null) {
            return $lastResponse;
        }

        throw $lastException ?? ServiceClientException::exhaustedRetries(
            $request->service,
            $this->maxAttempts,
        );
    }

    // ── Named Constructors ────────────────────────────────────────

    public static function conservative(): self
    {
        return new self(maxAttempts: 3, baseDelayMs: 500, multiplier: 2.0);
    }

    public static function aggressive(): self
    {
        return new self(maxAttempts: 5, baseDelayMs: 100, multiplier: 1.5);
    }

    // ── Internal ──────────────────────────────────────────────────

    private function shouldRetry(ServiceRequest $request, ServiceResponse $response, int $attempt): bool
    {
        if ($attempt >= $this->maxAttempts) {
            return false;
        }

        $code = $response->statusCode;

        if (in_array($code, self::ALWAYS_RETRY_CODES, true)) {
            return true;
        }

        $isIdempotent = in_array(strtoupper($request->method), self::IDEMPOTENT_METHODS, true);

        if ($isIdempotent && in_array($code, self::IDEMPOTENT_RETRY_CODES, true)) {
            return true;
        }

        return false;
    }

    private function isTransientException(\Throwable $e): bool
    {
        // ServiceClientException with transient error codes
        if ($e instanceof ServiceClientException) {
            return in_array($e->getCode(), [6010, 6011, 6020, 6040, 6050], true);
        }

        // RuntimeException subclasses are generally transient
        return $e instanceof \RuntimeException;
    }

    private function delay(int $attempt): void
    {
        $delay = (int) ($this->baseDelayMs * ($this->multiplier ** ($attempt - 1)));
        $delay = min($delay, $this->maxDelayMs);

        // Full jitter: uniform random in [0, delay]
        $jitteredDelay = (int) ($delay * (1 - $this->jitter + ($this->jitter * 2 * (random_int(0, 1000) / 1000))));
        $jitteredDelay = max(0, $jitteredDelay);

        if ($this->sleepFn !== null) {
            ($this->sleepFn)($jitteredDelay);
        } else {
            usleep($jitteredDelay * 1000);
        }
    }
}
