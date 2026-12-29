<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ValidationException as ValidationBase;

/**
 * Reports a request path rejected before dispatch.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\InvalidPathException;
 *
 * $failure = InvalidPathException::invalidPath();
 * assert($failure->getCode() === 6472);
 * assert(str_contains($failure->getMessage(), 'control characters'));
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class InvalidPathException extends ValidationBase implements RequestException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::InvalidPath, message: $message, previous: $previous);
    }

    public static function invalidPath(): self
    {
        return new self('Request path contains control characters or spaces.');
    }
}
