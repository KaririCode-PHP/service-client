<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\ServiceClient\Enum\Protocol;

// ── Exception: ConfigurationException ────────────────────────────────
// The deployment is wrong: services, transports, settings.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports what the application set up wrong: a service the resolver does
 * not know, a protocol no registered transport supports, a setting out of
 * range, an endpoint that is not a host and port. An operator fixes it;
 * retrying never helps, so the HTTP edge answers 500.
 *
 * Preconditions: built only through its named constructors.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $endpoint = $resolver->resolve('payments');
 *     } catch (ConfigurationException $e) {
 *         $message = $e->getMessage(); // [SC_6401] Service "payments" is not registered.
 *     }
 *
 * References: ADR-006; Spec V4.3.3 §8.4 (Configuration family). ARFA 1.3
 * P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class ConfigurationException extends ConfigurationBase implements ServiceClientException
{
    public static function serviceNotFound(string $service): self
    {
        return new self(ScCode::ServiceNotFound, 'Service ' . self::quote($service) . ' is not registered.');
    }

    /** $pattern is the call pattern that found no transport: unary, streaming or bidirectional. */
    public static function transportNotFound(Protocol $protocol, string $pattern): self
    {
        return new self(ScCode::TransportNotFound, "No {$pattern} transport supports {$protocol->name}.");
    }

    /** $component names the class whose setting is wrong; $reason says which setting and why. */
    public static function invalidConfiguration(string $component, string $reason): self
    {
        return new self(ScCode::InvalidConfiguration, "Invalid {$component} configuration: {$reason}.");
    }

    public static function invalidEndpoint(string $reason): self
    {
        return new self(ScCode::InvalidEndpoint, "Invalid service endpoint: {$reason}.");
    }
}
