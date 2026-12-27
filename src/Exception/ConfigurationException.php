<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\Exception\ErrorCode;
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
    /** The service no resolver knows. */
    public private(set) ?string $service = null;

    /** The protocol no registered transport supports. */
    public private(set) ?Protocol $protocol = null;

    /** The call pattern asked of the transport: unary, streaming or bidirectional. */
    public private(set) ?string $pattern = null;

    /** The class whose settings are refused. */
    public private(set) ?string $component = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-012).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function serviceNotFound(string $service): self
    {
        $missing = new self(ScCode::ServiceNotFound, 'Service ' . self::quote($service) . ' is not registered.');
        $missing->service = $service;

        return $missing;
    }

    public static function transportNotFound(Protocol $protocol, string $pattern): self
    {
        $missing = new self(ScCode::TransportNotFound, "No {$pattern} transport supports {$protocol->name}.");
        $missing->protocol = $protocol;
        $missing->pattern = $pattern;

        return $missing;
    }

    public static function defaultTimeoutNotPositive(string $component): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, "Invalid {$component} configuration: the default timeout must be finite and greater than zero.");
        $invalid->component = $component;

        return $invalid;
    }

    public static function basicUserHasAColon(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid AuthInterceptor configuration: a Basic user name cannot contain a colon.');
        $invalid->component = 'AuthInterceptor';

        return $invalid;
    }

    public static function headerProviderMalformed(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid AuthInterceptor configuration: the header provider must return header names mapped to strings.');
        $invalid->component = 'AuthInterceptor';

        return $invalid;
    }

    public static function tokenNotAString(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid AuthInterceptor configuration: the token closure must return a string.');
        $invalid->component = 'AuthInterceptor';

        return $invalid;
    }

    public static function requestTimeoutNotPositive(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid ServiceRequest configuration: the timeout must be finite and greater than zero.');
        $invalid->component = 'ServiceRequest';

        return $invalid;
    }

    public static function requestWithoutEndpoint(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid ServiceRequest configuration: the request has no endpoint; send it through ServiceClient.');
        $invalid->component = 'ServiceRequest';

        return $invalid;
    }

    public static function backoffBaseDelayNegative(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid Backoff configuration: the base delay must not be negative.');
        $invalid->component = 'Backoff';

        return $invalid;
    }

    public static function backoffMultiplierBelowOne(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid Backoff configuration: the multiplier must be at least 1.');
        $invalid->component = 'Backoff';

        return $invalid;
    }

    public static function backoffMaximumBelowBase(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid Backoff configuration: the maximum delay must not be below the base delay.');
        $invalid->component = 'Backoff';

        return $invalid;
    }

    public static function backoffJitterOutOfRange(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid Backoff configuration: the jitter must be between 0 and 1.');
        $invalid->component = 'Backoff';

        return $invalid;
    }

    public static function postStreamLimitInvalid(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid SseTransport configuration: the POST response size limit is out of range.');
        $invalid->component = 'SseTransport';

        return $invalid;
    }

    public static function httpLimitsNotPositive(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid HttpTransport configuration: the default timeout must be finite and positive, and the response size limit must be positive with room for its detection byte.');
        $invalid->component = 'HttpTransport';

        return $invalid;
    }

    public static function rateLimitSettingsInvalid(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid RateLimitInterceptor configuration: the capacity must be at least 1 and the refill rate greater than zero.');
        $invalid->component = 'RateLimitInterceptor';

        return $invalid;
    }

    public static function retryAttemptsBelowOne(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid RetryInterceptor configuration: the number of attempts must be at least 1.');
        $invalid->component = 'RetryInterceptor';

        return $invalid;
    }

    public static function circuitBreakerSettingsInvalid(): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, 'Invalid CircuitBreakerInterceptor configuration: the failure threshold must be at least 1 and the open duration greater than zero.');
        $invalid->component = 'CircuitBreakerInterceptor';

        return $invalid;
    }

    public static function endpointHostInvalid(): self
    {
        return new self(ScCode::InvalidEndpoint, 'Invalid service endpoint: the host is not a host name or an IP address.');
    }

    public static function endpointPortOutOfRange(): self
    {
        return new self(ScCode::InvalidEndpoint, 'Invalid service endpoint: the port is outside 1-65535.');
    }

    public static function endpointBasePathInvalid(): self
    {
        return new self(ScCode::InvalidEndpoint, 'Invalid service endpoint: the base path must start with "/" and hold no query, fragment, space or control character.');
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the setting, such as retryAttemptsBelowOne() (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function invalidConfiguration(string $component, string $reason): self
    {
        $invalid = new self(ScCode::InvalidConfiguration, "Invalid {$component} configuration: {$reason}.");
        $invalid->component = $component;

        return $invalid;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, such as endpointHostInvalid() (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function invalidEndpoint(string $reason): self
    {
        return new self(ScCode::InvalidEndpoint, "Invalid service endpoint: {$reason}.");
    }
}
