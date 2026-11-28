<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;

// ── Contract ─────────────────────────────────────────────────────────
// Provides credentials for a given endpoint.
// Separates credential lifecycle from transport concerns.
// ──────────────────────────────────────────────────────────────────

interface CredentialProvider
{
    /** @return array<string, string> Headers to inject */
    public function credentials(ServiceEndpoint $endpoint): array;
}
