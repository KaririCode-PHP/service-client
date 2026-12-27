<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;

/**
 * Reports a service that rejected the event stream with its status.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\StreamRejectedException;
 *
 * $failure = StreamRejectedException::streamRejected('payments', 503);
 * assert($failure->getCode() === 6421);
 * assert($failure->status === 503);
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class StreamRejectedException extends RuntimeBase implements TransportException
{
    /** The service the call was for. */
    public private(set) string $service = '';

    /** The status the service answered a stream request with. */
    public private(set) ?int $status = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::StreamRejected, message: $message, previous: $previous);
    }

    public static function streamRejected(string $service, int $status): self
    {
        $rejected = new self('Service ' . self::quote($service) . " answered the stream request with status {$status}.");
        $rejected->service = $service;
        $rejected->status = $status;

        return $rejected;
    }
}
