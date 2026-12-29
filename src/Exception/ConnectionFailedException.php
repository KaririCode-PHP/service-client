<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;

/**
 * Reports a service connection or channel that could not be opened.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\ConnectionFailedException;
 *
 * $cause = new RuntimeException('example cause');
 * $failure = ConnectionFailedException::streamNotOpened('payments', $cause);
 * assert($failure->getCode() === 6410);
 * assert($failure->getPrevious() === $cause);
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class ConnectionFailedException extends RuntimeBase implements TransportException
{
    /** The service the call was for. */
    public private(set) string $service = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::ConnectionFailed, message: $message, previous: $previous);
    }

    public static function channelNotOpened(string $service): self
    {
        $failed = new self('Connection to service ' . self::quote($service) . ' failed: an interceptor answered without opening the channel.');
        $failed->service = $service;

        return $failed;
    }

    public static function streamNotOpened(string $service, ?\Throwable $previous = null): self
    {
        $failed = new self(message: 'Connection to service ' . self::quote($service) . ' failed (the previous exception says why).', previous: $previous);
        $failed->service = $service;

        return $failed;
    }
}
