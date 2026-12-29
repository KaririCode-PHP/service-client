<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;

/**
 * Reports a failed transport operation or invalid upstream response framing.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\TransportErrorException;
 *
 * $failure = TransportErrorException::notAnEventStream('payments');
 * assert($failure->getCode() === 6420);
 * assert($failure->service === 'payments');
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class TransportErrorException extends RuntimeBase implements TransportException
{
    /** The service the call was for. */
    public private(set) string $service = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::TransportError, message: $message, previous: $previous);
    }

    public static function notAnEventStream(string $service): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': the response is not a text/event-stream.');
        $failed->service = $service;

        return $failed;
    }

    public static function webSocketFactoryMissing(string $service): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': no WebSocket channel factory is configured.');
        $failed->service = $service;

        return $failed;
    }

    public static function webSocketFactoryReturnedNoChannel(string $service): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': the WebSocket channel factory did not return a Channel.');
        $failed->service = $service;

        return $failed;
    }

    public static function grpcInvokerMissing(string $service): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': no gRPC invoker is configured.');
        $failed->service = $service;

        return $failed;
    }

    public static function grpcInvokerFailed(string $service, ?\Throwable $previous = null): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': the gRPC invoker failed.', previous: $previous);
        $failed->service = $service;

        return $failed;
    }

    public static function grpcStatusMissing(string $service): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': the gRPC invoker returned no status code.');
        $failed->service = $service;

        return $failed;
    }

    public static function bodyCutShort(string $service): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': the response body ended before its stated end.');
        $failed->service = $service;

        return $failed;
    }

    public static function bodyFramingInvalid(string $service): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': the header fields or chunks of the response do not say where its body ends.');
        $failed->service = $service;

        return $failed;
    }

    public static function statusMissing(string $service): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': the response has no HTTP status code.');
        $failed->service = $service;

        return $failed;
    }

    public static function headersCutShort(string $service): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': the response ended inside its headers.');
        $failed->service = $service;

        return $failed;
    }

    public static function headerLineInvalid(string $service): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': the response has a line in its headers that is not a header.');
        $failed->service = $service;

        return $failed;
    }

    public static function bodyNotRead(string $service): self
    {
        $failed = new self(message: 'Transport error calling service ' . self::quote($service) . ': the response body could not be read.');
        $failed->service = $service;

        return $failed;
    }
}
