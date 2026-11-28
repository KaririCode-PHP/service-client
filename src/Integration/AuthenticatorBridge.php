<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Integration;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Integration ──────────────────────────────────────────────────────
// Delegates credential injection to KaririCode\Authenticator.
// Duck-typed: accepts any object with issueToken(string): string.
// Handles token refresh transparently on 401 responses.
// ──────────────────────────────────────────────────────────────────

final class AuthenticatorBridge implements Interceptor
{
    /**
     * @param object $tokenIssuer Must have issueToken(string): string
     */
    public function __construct(
        private readonly object $tokenIssuer,
        private readonly string $audience = 'default',
    ) {
    }

    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        if (!method_exists($this->tokenIssuer, 'issueToken')) {
            return $next($request);
        }

        $token = $this->tokenIssuer->issueToken($this->audience);
        $enriched = $request->withHeaders(['Authorization' => 'Bearer ' . $token]);

        $response = $next($enriched);

        // Transparent token refresh on 401
        if ($response->statusCode === 401 && method_exists($this->tokenIssuer, 'refreshToken')) {
            $newToken = $this->tokenIssuer->refreshToken($this->audience);
            $retried = $request->withHeaders(['Authorization' => 'Bearer ' . $newToken]);

            return $next($retried);
        }

        return $response;
    }
}
