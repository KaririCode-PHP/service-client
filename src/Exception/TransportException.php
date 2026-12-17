<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;
use KaririCode\Exception\ErrorCode;

// ── Exception: TransportException ────────────────────────────────────
// A call that could not complete: connection, timeout, I/O.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a call the transport could not complete: the connection failed,
 * the service did not answer in time, the transport broke, a stream was
 * refused, a response exceeded the size limit, a channel was closed. Often
 * transient; RetryInterceptor repeats connection failures and timeouts of
 * requests that are safe to repeat. The message names the service and the
 * cause, never the URL, which may carry credentials.
 *
 * Preconditions: built only through its named constructors; a $reason is
 * a description, never a URL, header value or payload.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $result = $client->call($request);
 *     } catch (TransportException $e) {
 *         $message = $e->getMessage(); // [SC_6411] Service "payments" did not answer within 2.5 s.
 *     }
 *
 * References: ADR-006, ADR-008; Spec V4.3.3 §8.4 (Runtime family). ARFA
 * 1.3 P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class TransportException extends RuntimeBase implements ServiceClientException
{
    /** The service the call was for. */
    public private(set) string $service = '';

    /** The seconds the service had to answer. */
    public private(set) ?float $seconds = null;

    /** The status the service answered a stream request with. */
    public private(set) ?int $status = null;

    /** The response size limit, in bytes. */
    public private(set) ?int $limit = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-012).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function channelNotOpened(string $service): self
    {
        $failed = new self(ScCode::ConnectionFailed, 'Connection to service ' . self::quote($service) . ' failed: an interceptor answered without opening the channel.');
        $failed->service = $service;

        return $failed;
    }

    public static function streamNotOpened(string $service, ?\Throwable $previous = null): self
    {
        $failed = new self(errorCode: ScCode::ConnectionFailed, message: 'Connection to service ' . self::quote($service) . ' failed (the previous exception says why).', previous: $previous);
        $failed->service = $service;

        return $failed;
    }

    public static function timeout(string $service, float $seconds): self
    {
        $timeout = new self(ScCode::Timeout, 'Service ' . self::quote($service) . ' did not answer within ' . self::seconds($seconds) . ' s.');
        $timeout->service = $service;
        $timeout->seconds = $seconds;

        return $timeout;
    }

    public static function notAnEventStream(string $service): self
    {
        $failed = new self(errorCode: ScCode::TransportError, message: 'Transport error calling service ' . self::quote($service) . ': the response is not a text/event-stream.');
        $failed->service = $service;

        return $failed;
    }

    public static function webSocketFactoryMissing(string $service): self
    {
        $failed = new self(errorCode: ScCode::TransportError, message: 'Transport error calling service ' . self::quote($service) . ': no WebSocket channel factory is configured.');
        $failed->service = $service;

        return $failed;
    }

    public static function webSocketFactoryReturnedNoChannel(string $service): self
    {
        $failed = new self(errorCode: ScCode::TransportError, message: 'Transport error calling service ' . self::quote($service) . ': the WebSocket channel factory did not return a Channel.');
        $failed->service = $service;

        return $failed;
    }

    public static function grpcInvokerMissing(string $service): self
    {
        $failed = new self(errorCode: ScCode::TransportError, message: 'Transport error calling service ' . self::quote($service) . ': no gRPC invoker is configured.');
        $failed->service = $service;

        return $failed;
    }

    public static function grpcInvokerFailed(string $service, ?\Throwable $previous = null): self
    {
        $failed = new self(errorCode: ScCode::TransportError, message: 'Transport error calling service ' . self::quote($service) . ': the gRPC invoker failed.', previous: $previous);
        $failed->service = $service;

        return $failed;
    }

    public static function grpcStatusMissing(string $service): self
    {
        $failed = new self(errorCode: ScCode::TransportError, message: 'Transport error calling service ' . self::quote($service) . ': the gRPC invoker returned no status code.');
        $failed->service = $service;

        return $failed;
    }

    public static function bodyNotRead(string $service): self
    {
        $failed = new self(errorCode: ScCode::TransportError, message: 'Transport error calling service ' . self::quote($service) . ': the response body could not be read.');
        $failed->service = $service;

        return $failed;
    }

    public static function streamRejected(string $service, int $status): self
    {
        $rejected = new self(ScCode::StreamRejected, 'Service ' . self::quote($service) . " answered the stream request with status {$status}.");
        $rejected->service = $service;
        $rejected->status = $status;

        return $rejected;
    }

    public static function responseTooLarge(string $service, int $limit): self
    {
        $tooLarge = new self(ScCode::ResponseTooLarge, 'Response of service ' . self::quote($service) . " exceeds {$limit} bytes.");
        $tooLarge->service = $service;
        $tooLarge->limit = $limit;

        return $tooLarge;
    }

    public static function channelClosed(string $service): self
    {
        $closed = new self(ScCode::ChannelClosed, 'Channel to service ' . self::quote($service) . ' is closed.');
        $closed->service = $service;

        return $closed;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, such as channelNotOpened(); a reason from PHP goes in the previous exception (E-047) (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function connectionFailed(string $service, string $reason): self
    {
        $failed = new self(ScCode::ConnectionFailed, 'Connection to service ' . self::quote($service) . " failed: {$reason}.");
        $failed->service = $service;

        return $failed;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, such as grpcInvokerMissing() (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function transportError(string $service, string $reason, ?\Throwable $previous = null): self
    {
        $failed = new self(errorCode: ScCode::TransportError, message: 'Transport error calling service ' . self::quote($service) . ": {$reason}.", previous: $previous);
        $failed->service = $service;

        return $failed;
    }

    private static function seconds(float $seconds): string
    {
        return rtrim(rtrim(sprintf('%.3F', $seconds), '0'), '.');
    }
}
