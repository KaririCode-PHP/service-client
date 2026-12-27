<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Exception: UpstreamErrorException ────────────────────────────────
// A server error carried through a circuit breaker.
// ─────────────────────────────────────────────────────────────────────

/**
 * Carries a server-error response (5xx) through a circuit breaker of
 * kariricode/contract, which counts only exceptions as failures:
 * CircuitBreakerBridge throws it inside `execute()` and turns it back into
 * the response outside, so the caller still receives the response and
 * the breaker still counts the failure.
 *
 * Preconditions: built only through its named constructor, with a
 * response whose status is 500 or higher.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\UpstreamErrorException;
 * use KaririCode\ServiceClient\ValueObject\ServiceResponse;
 *
 * $response = new ServiceResponse(503, null);
 * $failure = UpstreamErrorException::serverError('payments', $response);
 * assert($failure->getCode() === 6423);
 * assert($failure->response === $response);
 * ```
 *
 * References: ADR-007; Spec V4.3.3 §8.4 (Runtime family); Nygard,
 * Release It! (2nd ed.), ch. 5.
 *
 * @see https://martinfowler.com/bliki/CircuitBreaker.html
 *
 * @api
 */
final class UpstreamErrorException extends RuntimeBase implements ServiceClientException
{
    private function __construct(public readonly ServiceResponse $response, string $message)
    {
        parent::__construct(errorCode: ScCode::UpstreamError, message: $message);
    }

    public static function serverError(string $service, ServiceResponse $response): self
    {
        return new self($response, 'Service ' . self::quote($service) . " answered with status {$response->statusCode}.");
    }
}
