<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

/**
 * Reports an endpoint host, port or path rejected before dispatch.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\InvalidEndpointException;
 *
 * $failure = InvalidEndpointException::endpointPortOutOfRange();
 * assert($failure->getCode() === 6491);
 * assert(str_contains($failure->getMessage(), '1-65535'));
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class InvalidEndpointException extends ConfigurationBase implements ConfigurationException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::InvalidEndpoint, message: $message, previous: $previous);
    }

    public static function endpointHostInvalid(): self
    {
        return new self('Invalid service endpoint: the host is not a host name or an IP address.');
    }

    public static function endpointPortOutOfRange(): self
    {
        return new self('Invalid service endpoint: the port is outside 1-65535.');
    }

    public static function endpointBasePathInvalid(): self
    {
        return new self('Invalid service endpoint: the base path must start with "/" and hold no query, fragment, space or control character.');
    }
}
