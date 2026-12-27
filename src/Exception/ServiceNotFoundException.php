<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

/**
 * Reports a service name absent from the configured resolver.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\ServiceNotFoundException;
 *
 * $failure = ServiceNotFoundException::serviceNotFound('payments');
 * assert($failure->getCode() === 6401);
 * assert($failure->service === 'payments');
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class ServiceNotFoundException extends ConfigurationBase implements ConfigurationException
{
    /** The service no resolver knows. */
    public private(set) ?string $service = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::ServiceNotFound, message: $message, previous: $previous);
    }

    public static function serviceNotFound(string $service): self
    {
        $missing = new self('Service ' . self::quote($service) . ' is not registered.');
        $missing->service = $service;

        return $missing;
    }
}
