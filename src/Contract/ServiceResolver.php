<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;

// ── Contract ─────────────────────────────────────────────────────────
// Resolves a logical service name to a physical endpoint.
// Enables service discovery, load balancing, and environment
// switching without changing application code.
// ──────────────────────────────────────────────────────────────────

interface ServiceResolver
{
    public function resolve(string $serviceName): ServiceEndpoint;

    public function has(string $serviceName): bool;
}
