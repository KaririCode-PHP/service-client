<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\ServiceClient\Enum\Protocol;

/**
 * Reports a protocol for which the requested call pattern has no transport.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\TransportNotFoundException;
 * use KaririCode\ServiceClient\Enum\Protocol;
 *
 * $failure = TransportNotFoundException::transportNotFound(Protocol::Sse, 'streaming');
 * assert($failure->getCode() === 6402);
 * assert($failure->protocol === Protocol::Sse && $failure->pattern === 'streaming');
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class TransportNotFoundException extends ConfigurationBase implements ConfigurationException
{
    /** The protocol no registered transport supports. */
    public private(set) ?Protocol $protocol = null;

    /** The call pattern asked of the transport: unary, streaming or bidirectional. */
    public private(set) ?string $pattern = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::TransportNotFound, message: $message, previous: $previous);
    }

    public static function transportNotFound(Protocol $protocol, string $pattern): self
    {
        $missing = new self("No {$pattern} transport supports {$protocol->name}.");
        $missing->protocol = $protocol;
        $missing->pattern = $pattern;

        return $missing;
    }
}
