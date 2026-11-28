<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

// ── Exception ────────────────────────────────────────────────────────
// Base exception for all ServiceClient errors.
// Error code range: SC-6000 to SC-6099
// ──────────────────────────────────────────────────────────────────

class ServiceClientException extends \RuntimeException
{
    // ── Semantic Factories ─────────────────────────────────────────

    public static function serviceNotFound(string $name): self
    {
        return new self(
            "Service '{$name}' is not registered in the resolver.",
            6001,
        );
    }

    public static function transportNotFound(string $protocol): self
    {
        return new self(
            "No transport registered for protocol '{$protocol}'.",
            6002,
        );
    }

    public static function connectionFailed(string $service, string $reason): self
    {
        return new self(
            "Connection to service '{$service}' failed: {$reason}",
            6010,
        );
    }

    public static function timeout(string $service, float $seconds): self
    {
        return new self(
            "Request to service '{$service}' timed out after {$seconds}s.",
            6011,
        );
    }

    public static function transportError(string $service, string $reason, ?\Throwable $previous = null): self
    {
        return new self(
            "Transport error calling service '{$service}': {$reason}",
            6020,
            $previous,
        );
    }

    public static function serializationFailed(string $reason, ?\Throwable $previous = null): self
    {
        return new self(
            "Serialization failed: {$reason}",
            6030,
            $previous,
        );
    }

    public static function circuitOpen(string $service): self
    {
        return new self(
            "Circuit breaker is open for service '{$service}'. Request rejected.",
            6040,
        );
    }

    public static function exhaustedRetries(string $service, int $attempts): self
    {
        return new self(
            "All {$attempts} retry attempts exhausted for service '{$service}'.",
            6050,
        );
    }

    public static function channelClosed(string $service): self
    {
        return new self(
            "Bidirectional channel to service '{$service}' is closed.",
            6060,
        );
    }

    public static function invalidConfiguration(string $reason): self
    {
        return new self(
            "Invalid ServiceClient configuration: {$reason}",
            6090,
        );
    }
}
