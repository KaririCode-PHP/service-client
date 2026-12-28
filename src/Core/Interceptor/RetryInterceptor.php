<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Interceptor;

use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\Exception\Category;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\TimeoutException;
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
 * maximum) between attempts. It decides by the category of the response
 * (KaririCode Specification ADR-001, decision 4; ADR-010); every transport
 * reports its status as an HTTP status, and gRPC's codes keep their
 * category through it. What is repeated:
 *
 *   - ResourceExhausted (429) and Runtime (503), for any request: the
 *     server says it did not process it (RFC 9110 §15.6.4, RFC 6585 §4);
 *   - a fault of the server (500, 502) and DeadlineExceeded (504), and
 *     connection failures and timeouts (TransportException), only for
 *     requests that are safe to repeat: an idempotent method (GET, HEAD,
 *     PUT, DELETE, OPTIONS, TRACE, QUERY; RFC 9110 §9.2.2) or an
 *     Idempotency-Key header. The server may have processed a POST that
 *     timed out, so repeating it could charge a card twice.
 *
 * A Conflict (409, gRPC ABORTED) is not repeated here: the caller reads
 * again and retries at a higher level, as gRPC's guidance says.
 *
 * Anything else is returned or rethrown at once. The final response
 * carries the number of attempts in its `attempts` metadata.
 *
 * Preconditions: maxAttempts ≥ 1. A 503 is read as "not processed": when a
 * proxy can answer 503 after the work was done, a request that is not
 * idempotent needs an Idempotency-Key that the service honours.
 *
 * Thread-safety: no state of its own.
 *
 * Side effects: blocks the worker while waiting between attempts.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\Interceptor\RetryInterceptor;
 * use KaririCode\ServiceClient\ValueObject\Backoff;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 * use KaririCode\ServiceClient\ValueObject\ServiceResponse;
 *
 * $delays = [];
 * $policy = new RetryInterceptor(maxAttempts: 2, backoff: new Backoff(baseDelayMs: 100),
 *     sleep: static function (int $delay) use (&$delays): void { $delays[] = $delay; });
 * $transport = new RecordingTransport(new ServiceResponse(503, null), new ServiceResponse(200, 'available'));
 * $response = $policy->intercept(ServiceRequest::http('catalog', 'GET', '/items'), $transport->send(...));
 * assert($response->body === 'available' && count($transport->requests) === 2);
 * assert($delays !== []);
 * ```
 *
 * References: ADR-009, ADR-010; RFC 9110 §9.2.2 (idempotent methods), §10.2.3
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
            throw InvalidConfigurationException::retryAttemptsBelowOne();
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
        } catch (ConnectionFailedException|TimeoutException $exception) {
            if ($attempt >= $this->maxAttempts || !$this->repeatable($request)) {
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

    /**
     * ResourceExhausted and Runtime say the request was not processed, so any
     * request is repeated; after a fault of the server or a deadline it may
     * have been, so only one that is safe to repeat.
     */
    private function retryable(ServiceRequest $request, ServiceResponse $response): bool
    {
        return match (self::categoryOf($response->statusCode)) {
            Category::ResourceExhausted, Category::Runtime => true,
            Category::Internal, Category::DeadlineExceeded => $this->repeatable($request),
            default => false,
        };
    }

    /**
     * The category of a status this interceptor repeats, as the HTTP column
     * of Specification ADR-001 gives it; null for any other status, which is
     * returned at once.
     */
    private static function categoryOf(int $statusCode): ?Category
    {
        return match ($statusCode) {
            429 => Category::ResourceExhausted,
            503 => Category::Runtime,
            500, 502 => Category::Internal,
            504 => Category::DeadlineExceeded,
            default => null,
        };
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

        // PHP throws a ValueError for a date with a NUL byte.
        if (str_contains($value, "\0")) {
            return null;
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
