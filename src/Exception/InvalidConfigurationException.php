<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

/**
 * Reports a component setting rejected by its invariant.
 *
 * Preconditions: construct through a named factory corresponding to the failed rule.
 * Thread-safety: immutable once built.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
 *
 * $failure = InvalidConfigurationException::retryAttemptsBelowOne();
 * assert($failure->getCode() === 6490);
 * assert($failure->component === 'RetryInterceptor');
 * ```
 *
 * References: ADR-006, ADR-012; Specification §8.4 and §29.2.
 *
 * @api
 */
final class InvalidConfigurationException extends ConfigurationBase implements ConfigurationException
{
    /** The class whose settings are refused. */
    public private(set) ?string $component = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::InvalidConfiguration, message: $message, previous: $previous);
    }

    public static function defaultTimeoutNotPositive(string $component): self
    {
        $invalid = new self("Invalid {$component} configuration: the default timeout must be finite and greater than zero.");
        $invalid->component = $component;

        return $invalid;
    }

    public static function basicUserHasAColon(): self
    {
        $invalid = new self('Invalid AuthInterceptor configuration: a Basic user name cannot contain a colon.');
        $invalid->component = 'AuthInterceptor';

        return $invalid;
    }

    public static function headerProviderMalformed(): self
    {
        $invalid = new self('Invalid AuthInterceptor configuration: the header provider must return header names mapped to strings.');
        $invalid->component = 'AuthInterceptor';

        return $invalid;
    }

    public static function tokenNotAString(): self
    {
        $invalid = new self('Invalid AuthInterceptor configuration: the token closure must return a string.');
        $invalid->component = 'AuthInterceptor';

        return $invalid;
    }

    public static function requestTimeoutNotPositive(): self
    {
        $invalid = new self('Invalid ServiceRequest configuration: the timeout must be finite and greater than zero.');
        $invalid->component = 'ServiceRequest';

        return $invalid;
    }

    public static function requestWithoutEndpoint(): self
    {
        $invalid = new self('Invalid ServiceRequest configuration: the request has no endpoint; send it through ServiceClient.');
        $invalid->component = 'ServiceRequest';

        return $invalid;
    }

    public static function backoffBaseDelayNegative(): self
    {
        $invalid = new self('Invalid Backoff configuration: the base delay must not be negative.');
        $invalid->component = 'Backoff';

        return $invalid;
    }

    public static function backoffMultiplierBelowOne(): self
    {
        $invalid = new self('Invalid Backoff configuration: the multiplier must be finite and at least 1.');
        $invalid->component = 'Backoff';

        return $invalid;
    }

    public static function backoffMaximumBelowBase(): self
    {
        $invalid = new self('Invalid Backoff configuration: the maximum delay must not be below the base delay.');
        $invalid->component = 'Backoff';

        return $invalid;
    }

    public static function backoffJitterOutOfRange(): self
    {
        $invalid = new self('Invalid Backoff configuration: the jitter must be finite and between 0 and 1.');
        $invalid->component = 'Backoff';

        return $invalid;
    }

    public static function postStreamLimitInvalid(): self
    {
        $invalid = new self('Invalid SseTransport configuration: the POST response size limit is out of range.');
        $invalid->component = 'SseTransport';

        return $invalid;
    }

    public static function httpLimitsNotPositive(): self
    {
        $invalid = new self('Invalid HttpTransport configuration: the default timeout must be finite and positive, and the response size limit must be positive with room for its detection byte.');
        $invalid->component = 'HttpTransport';

        return $invalid;
    }

    public static function rateLimitSettingsInvalid(): self
    {
        $invalid = new self('Invalid RateLimitInterceptor configuration: the capacity must be at least 1 and the refill rate greater than zero.');
        $invalid->component = 'RateLimitInterceptor';

        return $invalid;
    }

    public static function retryAttemptsBelowOne(): self
    {
        $invalid = new self('Invalid RetryInterceptor configuration: the number of attempts must be at least 1.');
        $invalid->component = 'RetryInterceptor';

        return $invalid;
    }

    public static function circuitBreakerSettingsInvalid(): self
    {
        $invalid = new self('Invalid CircuitBreakerInterceptor configuration: the failure threshold must be at least 1 and the open duration greater than zero.');
        $invalid->component = 'CircuitBreakerInterceptor';

        return $invalid;
    }
}
