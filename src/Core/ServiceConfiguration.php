<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;

// ── Core: ServiceConfiguration ───────────────────────────────────────
// Per-service endpoint, interceptors and default timeout.
// ─────────────────────────────────────────────────────────────────────

/**
 * The settings of one service: its endpoint (which takes precedence over
 * the resolver), the interceptors that run after the global ones, and a
 * default timeout for its requests that have none.
 *
 * Preconditions: a default timeout, when given, is finite and greater than zero.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\ServiceConfiguration;
 * use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
 * use KaririCode\ServiceClient\Enum\Protocol;
 * use KaririCode\ServiceClient\Core\Interceptor\TimeoutInterceptor;
 *
 * $endpoint = new ServiceEndpoint('catalog.example', 443, Protocol::Http);
 * $policy = new TimeoutInterceptor(2.0);
 * $config = new ServiceConfiguration($endpoint, [$policy], defaultTimeoutSeconds: 3.0);
 * assert($config->endpoint === $endpoint && $config->interceptors === [$policy]);
 * assert($config->defaultTimeoutSeconds === 3.0);
 * ```
 *
 * References: ADR-001, ADR-004. ARFA 1.3 P2: immutable values.
 *
 * @see https://github.com/KaririCode-PHP/service-client/blob/main/docs/adr/ADR-001-interceptor-pipeline.md
 *
 * @api
 */
final readonly class ServiceConfiguration
{
    /**
     * @param list<Interceptor>       $interceptors
     * @param list<StreamInterceptor> $streamInterceptors
     *
     * @throws ConfigurationException When the default timeout is not finite and positive
     */
    public function __construct(
        public ServiceEndpoint $endpoint,
        public array $interceptors = [],
        public array $streamInterceptors = [],
        public ?float $defaultTimeoutSeconds = null,
    ) {
        if ($defaultTimeoutSeconds !== null && (!($defaultTimeoutSeconds > 0.0 && $defaultTimeoutSeconds < INF))) {
            throw InvalidConfigurationException::defaultTimeoutNotPositive('ServiceConfiguration');
        }
    }
}
