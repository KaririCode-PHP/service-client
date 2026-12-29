<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;

/**
 * Reports a service call or read that exceeded its idle timeout.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\TimeoutException;
 *
 * $failure = TimeoutException::timeout('payments', 2.5);
 * assert($failure->getCode() === 6411);
 * assert($failure->seconds === 2.5);
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class TimeoutException extends RuntimeBase implements TransportException
{
    /** The service the call was for. */
    public private(set) string $service = '';

    /** The seconds the service had to answer. */
    public private(set) ?float $seconds = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::Timeout, message: $message, previous: $previous);
    }

    public static function timeout(string $service, float $seconds): self
    {
        $timeout = new self('Service ' . self::quote($service) . ' did not answer within ' . self::seconds($seconds) . ' s.');
        $timeout->service = $service;
        $timeout->seconds = $seconds;

        return $timeout;
    }

    private static function seconds(float $seconds): string
    {
        return rtrim(rtrim(sprintf('%.3F', $seconds), '0'), '.');
    }
}
