<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Contract\ServiceResolver;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;

// ── Core ─────────────────────────────────────────────────────────────
// Simple map-based service resolver.
// For production: implement ServiceResolver with Consul, K8s DNS,
// or environment-variable-based resolution.
// ──────────────────────────────────────────────────────────────────

final class MapServiceResolver implements ServiceResolver
{
    /** @var array<string, ServiceEndpoint> */
    private array $services = [];

    public function register(string $name, ServiceEndpoint $endpoint): void
    {
        $this->services[$name] = $endpoint;
    }

    public function resolve(string $serviceName): ServiceEndpoint
    {
        if (!isset($this->services[$serviceName])) {
            throw ServiceClientException::serviceNotFound($serviceName);
        }

        return $this->services[$serviceName];
    }

    public function has(string $serviceName): bool
    {
        return isset($this->services[$serviceName]);
    }
}
