<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ValidationException as ValidationBase;

/**
 * Reports a request payload that cannot be encoded as JSON.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\PayloadNotEncodableException;
 *
 * $cause = new JsonException('example cause');
 * $failure = PayloadNotEncodableException::payloadNotJson($cause);
 * assert($failure->getCode() === 6431);
 * assert($failure->getPrevious() === $cause);
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class PayloadNotEncodableException extends ValidationBase implements RequestException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::PayloadNotEncodable, message: $message, previous: $previous);
    }

    public static function payloadNotJson(?\Throwable $previous = null): self
    {
        return new self(message: 'Request payload cannot be encoded as JSON (the previous exception says why).', previous: $previous);
    }
}
