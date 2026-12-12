<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;

// ── Contract: CredentialProvider ─────────────────────────────────────
// Headers that authenticate requests to one endpoint.
// ─────────────────────────────────────────────────────────────────────

/**
 * Supplies the headers that authenticate requests to an endpoint, so the
 * credential lifecycle (rotation, caching, a vault) stays out of the
 * transports. AuthInterceptor::fromProvider() adds them to each request.
 *
 * Preconditions: names are header tokens and values carry no control
 * characters; ServiceRequest rejects anything else.
 *
 * Thread-safety: implementations that cache credentials keep that state
 * per instance.
 *
 * Side effects: implementations may read a vault or a file.
 *
 * Example:
 *
 *     $auth = AuthInterceptor::fromProvider($vaultCredentials, $endpoint);
 *
 * References: ADR-001; OWASP ASVS 5.0 V13 (configuration and secrets).
 *
 * @see https://owasp.org/www-project-application-security-verification-standard/
 *
 * @api
 */
interface CredentialProvider
{
    /** @return array<string, string> the headers to add */
    public function credentials(ServiceEndpoint $endpoint): array;
}
