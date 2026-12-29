<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;

/**
 * Reports an operation attempted on a closed channel.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\ChannelClosedException;
 *
 * $failure = ChannelClosedException::channelClosed('payments');
 * assert($failure->getCode() === 6460);
 * assert($failure->service === 'payments');
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class ChannelClosedException extends RuntimeBase implements TransportException
{
    /** The service the call was for. */
    public private(set) string $service = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::ChannelClosed, message: $message, previous: $previous);
    }

    public static function channelClosed(string $service): self
    {
        $closed = new self('Channel to service ' . self::quote($service) . ' is closed.');
        $closed->service = $service;

        return $closed;
    }
}
