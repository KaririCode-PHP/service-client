<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Interceptor;

use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor: TimeoutInterceptor ──────────────────────────────────
// Gives requests without a timeout a default one.
// ─────────────────────────────────────────────────────────────────────

/**
 * Gives a request without a timeout the default one; a request's own
 * timeout wins. The transports apply it as the read timeout of the
 * connection (HttpTransport, SseTransport), which bounds each wait for
 * data rather than the whole call.
 *
 * Preconditions: the default is finite and greater than zero.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\Interceptor\TimeoutInterceptor;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $policy = new TimeoutInterceptor(3.0);
 * $transport = RecordingTransport::answering(200);
 * $policy->intercept(ServiceRequest::http('catalog', 'GET', '/items'), $transport->send(...));
 * assert($transport->last()->timeoutSeconds === 3.0);
 * ```
 *
 * References: ADR-001; Nygard, Release It! (2nd ed.), ch. 5 "Timeouts".
 *
 * @see https://www.php.net/manual/en/context.http.php#context.http.timeout
 *
 * @api
 */
final readonly class TimeoutInterceptor implements Interceptor, StreamInterceptor
{
    /** @throws ConfigurationException When the default is not finite and positive */
    public function __construct(private float $defaultTimeoutSeconds = 30.0)
    {
        if (!($defaultTimeoutSeconds > 0.0 && $defaultTimeoutSeconds < INF)) {
            throw InvalidConfigurationException::defaultTimeoutNotPositive('TimeoutInterceptor');
        }
    }

    #[\Override]
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        return $next($request->timeoutSeconds === null ? $request->withTimeout($this->defaultTimeoutSeconds) : $request);
    }

    #[\Override]
    public function interceptStream(ServiceRequest $request, callable $next): \Generator
    {
        yield from $next($request->timeoutSeconds === null ? $request->withTimeout($this->defaultTimeoutSeconds) : $request);
    }
}
