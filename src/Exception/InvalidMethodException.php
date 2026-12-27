<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ValidationException as ValidationBase;

/**
 * Reports a malformed or unsupported request method.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\InvalidMethodException;
 *
 * $failure = InvalidMethodException::methodNotAToken();
 * assert($failure->getCode() === 6471);
 * assert(str_contains($failure->getMessage(), 'HTTP token'));
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class InvalidMethodException extends ValidationBase implements RequestException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::InvalidMethod, message: $message, previous: $previous);
    }

    public static function methodNotAToken(): self
    {
        return new self('The request method is not an HTTP token.');
    }

    public static function unsupportedStreamMethod(): self
    {
        return new self('The method is not enabled for this server event-stream transport.');
    }
}
