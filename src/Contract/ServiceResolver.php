<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\Exception\ServiceNotFoundException;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;

// ── Contract: ServiceResolver ────────────────────────────────────────
// Resolves a logical service name to an endpoint.
// ─────────────────────────────────────────────────────────────────────

/**
 * Resolves a logical service name ("payments") to the endpoint that
 * serves it, so code names services and the deployment decides where they
 * live: a static map, environment variables, DNS, a service registry.
 *
 * Preconditions: resolve() of a name has() rejects throws
 * ServiceNotFoundException::serviceNotFound().
 *
 * Thread-safety: implementations that cache or refresh endpoints keep
 * that state per instance.
 *
 * Side effects: implementations backed by a registry may perform I/O.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Contract\ServiceResolver;
 * use KaririCode\ServiceClient\Core\MapServiceResolver;
 * use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
 * use KaririCode\ServiceClient\Enum\Protocol;
 *
 * $resolver = new MapServiceResolver();
 * assert($resolver instanceof ServiceResolver);
 * $endpoint = new ServiceEndpoint('catalog.example', 443, Protocol::Http);
 * $resolver->register('catalog', $endpoint);
 * assert($resolver->has('catalog') && $resolver->resolve('catalog') === $endpoint);
 * ```
 *
 * References: ADR-001; Richardson, Microservices Patterns, ch. 3
 * (client-side service discovery).
 *
 * @see https://microservices.io/patterns/client-side-discovery.html
 *
 * @api
 */
interface ServiceResolver
{
    /** @throws ConfigurationException When the service is unknown */
    public function resolve(string $serviceName): ServiceEndpoint;

    public function has(string $serviceName): bool;
}
