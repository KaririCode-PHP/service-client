<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Interceptor;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\ScCode;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\ValueObject\Backoff;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor: RetryInterceptor ────────────────────────────────────
// Repeats failed calls that are safe to repeat, with backoff.
// ─────────────────────────────────────────────────────────────────────

/**
 * Repeats a failed call, up to `maxAttempts` calls in all, waiting the
 * Backoff delay (or the response's Retry-After, capped at the backoff's
 * maximum) between attempts. What is repeated:
 *
 *   - 429 and 503 responses, for any request: the server says it did not
 *     process it (RFC 9110 §15.6.4, RFC 6585 §4);
 *   - 500, 502 and 504 responses, and connection failures and timeouts
 *     (TransportException), only for requests that are safe to repeat:
 *     an idempotent method (GET, HEAD, PUT, DELETE, OPTIONS, TRACE,
 *     QUERY; RFC 9110 §9.2.2) or an Idempotency-Key header. The server
 *     may have processed a POST that timed out, so repeating it could
 *     charge a card twice.
 *
 * Anything else is returned or rethrown at once. The final response
 * carries the number of attempts in its `attempts` metadata.
 *
 * Preconditions: maxAttempts ≥ 1.
 *
 * Thread-safety: no state of its own.
 *
 * Side effects: blocks the worker while waiting between attempts.
 *
 * Example:
 *
 *     $retry = new RetryInterceptor(maxAttempts: 4, backoff: new Backoff(baseDelayMs: 100, maxDelayMs: 2_000));
 *
 * References: ADR-009; RFC 9110 §9.2.2 (idempotent methods), §10.2.3
 * (Retry-After); draft-ietf-httpapi-idempotency-key-header; Brooker,
 * "Exponential Backoff And Jitter" (2015).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-9.2.2
 *
 * @api
 */
final readonly class RetryInterceptor implements Interceptor
{
    /** Methods whose repetition has the same effect as one request (RFC 9110 §9.2.2). */
    private const array IDEMPOTENT_METHODS = ['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS', 'TRACE', 'QUERY'];

    /** Statuses that say the request was not processed: repeated for any request. */
    private const array ALWAYS_RETRYABLE_STATUSES = [429, 503];

    /** Statuses after which the request may have been processed: repeated only when that is safe. */
    private const array REPEATABLE_RETRYABLE_STATUSES = [500, 502, 504];

    /** Transport failures repeated when the request is safe to repeat. */
    private const array RETRYABLE_FAILURES = [ScCode::ConnectionFailed, ScCode::Timeout];

    /** The IMF-fixdate of an HTTP-date, always in GMT (RFC 9110 §5.6.7); PHP 8.5 deprecates DATE_RFC7231. */
    private const string IMF_FIXDATE = 'D, d M Y H:i:s \G\M\T';

    /**
     * @param (\Closure(int): void)|null $sleep waits the given milliseconds; usleep() when null
     *
     * @throws ConfigurationException When maxAttempts is below 1
     */
    public function __construct(
        private int $maxAttempts = 3,
        private Backoff $backoff = new Backoff(),
        private ?\Closure $sleep = null,
    ) {
        if ($maxAttempts < 1) {
            throw ConfigurationException::invalidConfiguration('RetryInterceptor', 'the number of attempts must be at least 1');
        }
    }

    #[\Override]
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        for ($attempt = 1; ; ++$attempt) {
            $response = $this->send(request: $request, next: $next, attempt: $attempt);

            if ($response === null) {
                continue;
            }

            if ($attempt >= $this->maxAttempts || !$this->retryable(request: $request, response: $response)) {
                return $response->withMetadata(['attempts' => $attempt]);
            }

            $this->wait($this->delayAfter(response: $response, attempt: $attempt));
        }
    }

    // ── Named Constructors ───────────────────────────────────────────────

    public static function conservative(): self
    {
        return new self(maxAttempts: 3, backoff: new Backoff(baseDelayMs: 500));
    }

    public static function aggressive(): self
    {
        return new self(maxAttempts: 5, backoff: new Backoff(baseDelayMs: 100, multiplier: 1.5));
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * One attempt: the response, or null after a transport failure that
     * will be repeated, once its wait is over.
     *
     * @param callable(ServiceRequest): ServiceResponse $next
     *
     * @throws TransportException When the failure is not repeated
     */
    private function send(ServiceRequest $request, callable $next, int $attempt): ?ServiceResponse
    {
        try {
            return $next($request);
        } catch (TransportException $exception) {
            if ($attempt >= $this->maxAttempts || !$this->repeatable($request) || !in_array(needle: $exception->errorCode, haystack: self::RETRYABLE_FAILURES, strict: true)) {
                throw $exception;
            }

            $this->wait($this->backoff->delayMilliseconds($attempt));

            return null;
        }
    }

    /** Whether sending the request twice has the effect of sending it once. */
    private function repeatable(ServiceRequest $request): bool
    {
        return in_array(needle: strtoupper($request->method), haystack: self::IDEMPOTENT_METHODS, strict: true)
            || $request->header('Idempotency-Key') !== null;
    }

    private function retryable(ServiceRequest $request, ServiceResponse $response): bool
    {
        return in_array(needle: $response->statusCode, haystack: self::ALWAYS_RETRYABLE_STATUSES, strict: true)
            || ($this->repeatable($request) && in_array(needle: $response->statusCode, haystack: self::REPEATABLE_RETRYABLE_STATUSES, strict: true));
    }

    /** The server's Retry-After, capped at the backoff's maximum, or the backoff delay. */
    private function delayAfter(ServiceResponse $response, int $attempt): int
    {
        $retryAfter = $this->retryAfterMilliseconds($response->header('Retry-After') ?? '');

        return $retryAfter === null ? $this->backoff->delayMilliseconds($attempt) : min($retryAfter, $this->backoff->maxDelayMs);
    }

    /** Retry-After as delay-seconds or an HTTP-date (RFC 9110 §10.2.3); null when absent or invalid. */
    private function retryAfterMilliseconds(string $value): ?int
    {
        if (preg_match('/\A\d{1,9}\z/', $value) === 1) {
            return (int) $value * 1000;
        }

        $date = \DateTimeImmutable::createFromFormat(format: self::IMF_FIXDATE, datetime: $value, timezone: new \DateTimeZone('UTC'));

        return $date === false ? null : max(0, ($date->getTimestamp() - time()) * 1000);
    }

    private function wait(int $milliseconds): void
    {
        if ($milliseconds <= 0) {
            return;
        }

        if ($this->sleep !== null) {
            ($this->sleep)($milliseconds);

            return;
        }

        usleep($milliseconds * 1000);
    }
}
