<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Interceptor;

use KaririCode\ServiceClient\Contract\CredentialProvider;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor ──────────────────────────────────────────────────────
// Injects authentication credentials into outbound requests.
// Supports Bearer token, API key, and custom credential providers.
// ──────────────────────────────────────────────────────────────────

final class AuthInterceptor implements Interceptor
{
    private function __construct(
        private readonly ?\Closure $headerProvider,
    ) {
    }

    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        if ($this->headerProvider !== null) {
            $headers = ($this->headerProvider)($request);

            if (is_array($headers) && $headers !== []) {
                $request = $request->withHeaders($headers);
            }
        }

        return $next($request);
    }

    // ── Named Constructors ────────────────────────────────────────

    public static function bearer(string|\Closure $token): self
    {
        $provider = is_string($token)
            ? static fn (): array => ['Authorization' => 'Bearer ' . $token]
            : static fn (): array => ['Authorization' => 'Bearer ' . $token()];

        return new self($provider);
    }

    public static function apiKey(string $key, string $headerName = 'X-API-Key'): self
    {
        return new self(static fn (): array => [$headerName => $key]);
    }

    public static function basic(string $username, string $password): self
    {
        $encoded = base64_encode($username . ':' . $password);

        return new self(static fn (): array => ['Authorization' => 'Basic ' . $encoded]);
    }

    public static function fromProvider(CredentialProvider $provider, ServiceEndpoint $endpoint): self
    {
        return new self(static fn (): array => $provider->credentials($endpoint));
    }

    public static function custom(\Closure $headerProvider): self
    {
        return new self($headerProvider);
    }
}
