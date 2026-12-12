<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;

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
    public static function connectionFailed(string $service, string $reason): self
    {
        return new self(ScCode::ConnectionFailed, 'Connection to service ' . self::quote($service) . " failed: {$reason}.");
    }

    public static function timeout(string $service, float $seconds): self
    {
        return new self(ScCode::Timeout, 'Service ' . self::quote($service) . ' did not answer within ' . self::seconds($seconds) . ' s.');
    }

    public static function transportError(string $service, string $reason, ?\Throwable $previous = null): self
    {
        return new self(errorCode: ScCode::TransportError, message: 'Transport error calling service ' . self::quote($service) . ": {$reason}.", previous: $previous);
    }

    public static function streamRejected(string $service, int $status): self
    {
        return new self(ScCode::StreamRejected, 'Service ' . self::quote($service) . " answered the stream request with status {$status}.");
    }

    public static function responseTooLarge(string $service, int $limit): self
    {
        return new self(ScCode::ResponseTooLarge, 'Response of service ' . self::quote($service) . " exceeds {$limit} bytes.");
    }

    public static function channelClosed(string $service): self
    {
        return new self(ScCode::ChannelClosed, 'Channel to service ' . self::quote($service) . ' is closed.');
    }

    private static function seconds(float $seconds): string
    {
        return rtrim(rtrim(sprintf('%.3F', $seconds), '0'), '.');
    }
}
