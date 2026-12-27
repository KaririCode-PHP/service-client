<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Exception\ServiceNotFoundException;
use KaririCode\ServiceClient\Contract\ServiceResolver;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;

// ── Core: MapServiceResolver ─────────────────────────────────────────
// A ServiceResolver over a map of registered endpoints.
// ─────────────────────────────────────────────────────────────────────

/**
 * Resolves service names from endpoints registered at boot. For a fleet
 * that moves, implement ServiceResolver over DNS, environment variables
 * or a registry such as Consul.
 *
 * Preconditions: register every service before the first call.
 *
 * Thread-safety: register() changes the instance; register at boot, then
 * only resolve.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\MapServiceResolver;
 * use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
 * use KaririCode\ServiceClient\Enum\Protocol;
 *
 * $resolver = new MapServiceResolver();
 * $resolver->register('catalog', new ServiceEndpoint('catalog.example', 443, Protocol::Http));
 * assert($resolver->has('catalog'));
 * assert($resolver->resolve('catalog')->baseUri() === 'https://catalog.example');
 * ```
 *
 * References: ADR-001; Richardson, Microservices Patterns, ch. 3.
 *
 * @see https://microservices.io/patterns/client-side-discovery.html
 *
 * @api
 */
final class MapServiceResolver implements ServiceResolver
{
    /** @var array<string, ServiceEndpoint> */
    private array $services = [];

    public function register(string $name, ServiceEndpoint $endpoint): void
    {
        $this->services[$name] = $endpoint;
    }

    #[\Override]
    public function resolve(string $serviceName): ServiceEndpoint
    {
        return $this->services[$serviceName] ?? throw ServiceNotFoundException::serviceNotFound($serviceName);
    }

    #[\Override]
    public function has(string $serviceName): bool
    {
        return isset($this->services[$serviceName]);
    }
}
