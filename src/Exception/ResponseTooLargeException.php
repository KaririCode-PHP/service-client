<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;

/**
 * Reports a response over a byte ceiling: the configured one of its body, or
 * the fixed one of what comes before it.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\ResponseTooLargeException;
 *
 * $failure = ResponseTooLargeException::responseTooLarge('payments', 1024);
 * assert($failure->getCode() === 6422);
 * assert($failure->limit === 1024);
 * ```
 *
 * References: ADR-006, ADR-012, ADR-015; Specification §8.4 and §29.2.
 *
 * @api
 */
final class ResponseTooLargeException extends RuntimeBase implements TransportException
{
    /** The service the call was for. */
    public private(set) string $service = '';

    /** The limit that the response exceeded, in bytes. */
    public private(set) ?int $limit = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::ResponseTooLarge, message: $message, previous: $previous);
    }

    public static function responseTooLarge(string $service, int $limit): self
    {
        $tooLarge = new self('Response of service ' . self::quote($service) . " exceeds {$limit} bytes.");
        $tooLarge->service = $service;
        $tooLarge->limit = $limit;

        return $tooLarge;
    }

    /** The status line, the headers and the interim answers count together. */
    public static function headersTooLarge(string $service, int $limit): self
    {
        $tooLarge = new self('Headers of the response of service ' . self::quote($service) . " exceed {$limit} bytes.");
        $tooLarge->service = $service;
        $tooLarge->limit = $limit;

        return $tooLarge;
    }
}
