<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ValidationException as ValidationBase;

/**
 * Reports a header name or value that fails HTTP syntax.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\InvalidHeaderException;
 *
 * $failure = InvalidHeaderException::headerValueHasControlCharacters('X-Name');
 * assert($failure->getCode() === 6470);
 * assert($failure->header === 'X-Name');
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class InvalidHeaderException extends ValidationBase implements RequestException
{
    /** The header whose value holds a control character. */
    public private(set) ?string $header = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::InvalidHeader, message: $message, previous: $previous);
    }

    public static function headerNameNotAToken(): self
    {
        return new self('A header name is not an HTTP token.');
    }

    public static function headerValueHasControlCharacters(string $name): self
    {
        $invalid = new self('Header ' . self::quote($name) . ' has a value with control characters.');
        $invalid->header = $name;

        return $invalid;
    }
}
