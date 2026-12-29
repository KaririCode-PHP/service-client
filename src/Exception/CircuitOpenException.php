<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Exception\RuntimeException as RuntimeBase;

// ── Exception: CircuitOpenException ──────────────────────────────────
// A call rejected because the circuit of its service is open.
// ─────────────────────────────────────────────────────────────────────

/**
 * Rejects a call without sending it, because the circuit of its service
 * is open: CircuitBreakerInterceptor tripped after repeated failures, or
 * the circuit breaker behind CircuitBreakerBridge refused the call. It is
 * the contract's CallNotPermittedException, so an HTTP edge answers 503
 * with Retry-After when `$retryAfterSeconds` is known.
 *
 * Preconditions: built only through its named constructor; a known
 * $retryAfterSeconds is at least 1.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\CircuitOpenException;
 *
 * $failure = CircuitOpenException::circuitOpen('payments', 5);
 * assert($failure->getCode() === 6440);
 * assert($failure->retryAfterSeconds === 5);
 * ```
 *
 * References: ADR-006, ADR-007; Spec V4.3.3 §8.4 (Runtime family); RFC
 * 9110 §10.2.3 (Retry-After).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-10.2.3
 *
 * @api
 */
final class CircuitOpenException extends RuntimeBase implements ServiceClientException, CallNotPermittedException
{
    private function __construct(
        public readonly string $service,
        public readonly ?int $retryAfterSeconds,
        string $message,
        ?\Throwable $previous,
    ) {
        parent::__construct(errorCode: ScCode::CircuitOpen, message: $message, previous: $previous);
    }

    public static function circuitOpen(string $service, ?int $retryAfterSeconds, ?\Throwable $previous = null): self
    {
        $hint = $retryAfterSeconds === null ? '' : "; retry in {$retryAfterSeconds} s";

        return new self(
            service: $service,
            retryAfterSeconds: $retryAfterSeconds,
            message: 'Circuit of service ' . self::quote($service) . " is open; call rejected{$hint}.",
            previous: $previous,
        );
    }
}
