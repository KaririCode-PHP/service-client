<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Interceptor;

use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Contract\CredentialProvider;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\Contract\TokenSource;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Interceptor: AuthInterceptor ─────────────────────────────────────
// Adds credentials to requests; refreshes a token on 401.
// ─────────────────────────────────────────────────────────────────────

/**
 * Adds credentials to each request: a bearer token, an API key, Basic
 * credentials, the headers of a CredentialProvider or of any closure. With
 * a TokenSource, a 401 response sends the request once more with a
 * refreshed token: a 401 means the server did not process the request
 * (RFC 9110 §15.5.2), so repeating it is safe for any method.
 *
 * Credentials go to every service the interceptor wraps: register it per
 * service (ServiceConfiguration), not globally, unless every service
 * shares them.
 *
 * Preconditions: providers return header names mapped to strings without
 * control characters; a Basic user name has no colon (RFC 7617 §2).
 *
 * Thread-safety: no state of its own; providers and token sources keep
 * theirs.
 *
 * Side effects: calls the provider for each request.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\Interceptor\AuthInterceptor;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $policy = AuthInterceptor::custom(static fn(ServiceRequest $request): array => ['X-Audience' => 'catalog']);
 * $transport = RecordingTransport::answering(200, 'available');
 * $policy->intercept(ServiceRequest::http('catalog', 'GET', '/items'), $transport->send(...));
 * assert($transport->last()->header('X-Audience') === 'catalog');
 * ```
 *
 * References: ADR-007; RFC 6750 (bearer tokens); RFC 7617 (Basic); RFC
 * 9110 §11 (authentication). OWASP ASVS 5.0 V13.
 *
 * @see https://www.rfc-editor.org/rfc/rfc6750
 *
 * @api
 */
final readonly class AuthInterceptor implements Interceptor, StreamInterceptor
{
    /**
     * @param \Closure(ServiceRequest): mixed        $headers
     * @param (\Closure(ServiceRequest): mixed)|null $refreshedHeaders headers for the second attempt after a 401
     */
    private function __construct(private \Closure $headers, private ?\Closure $refreshedHeaders = null) {}

    #[\Override]
    public function intercept(ServiceRequest $request, callable $next): ServiceResponse
    {
        $response = $next($request->withHeaders($this->headersFrom($this->headers, $request)));

        if ($response->statusCode !== 401 || $this->refreshedHeaders === null) {
            return $response;
        }

        return $next($request->withHeaders($this->headersFrom($this->refreshedHeaders, $request)));
    }

    #[\Override]
    public function interceptStream(ServiceRequest $request, callable $next): \Generator
    {
        yield from $next($request->withHeaders($this->headersFrom($this->headers, $request)));
    }

    // ── Named Constructors ───────────────────────────────────────────────

    /** @param string|(\Closure(): mixed) $token a token, or a closure that returns the current one as a string */
    public static function bearer(#[\SensitiveParameter] string|\Closure $token): self
    {
        return new self(static fn(): array => ['Authorization' => 'Bearer ' . (is_string($token) ? $token : self::text($token()))]);
    }

    public static function apiKey(#[\SensitiveParameter] string $key, string $headerName = 'X-API-Key'): self
    {
        return new self(static fn(): array => [$headerName => $key]);
    }

    /** @throws ConfigurationException When the user name contains a colon */
    public static function basic(string $username, #[\SensitiveParameter] string $password): self
    {
        if (str_contains($username, ':')) {
            throw InvalidConfigurationException::basicUserHasAColon();
        }

        $credentials = base64_encode($username . ':' . $password);

        return new self(static fn(): array => ['Authorization' => 'Basic ' . $credentials]);
    }

    public static function fromProvider(CredentialProvider $provider, ServiceEndpoint $endpoint): self
    {
        return new self(static fn(): array => $provider->credentials($endpoint));
    }

    /** Sends the source's token; on a 401, refreshes it and sends the request once more. */
    public static function fromTokenSource(TokenSource $source, string $audience): self
    {
        return new self(
            headers: static fn(): array => ['Authorization' => 'Bearer ' . $source->token($audience)],
            refreshedHeaders: static fn(): array => ['Authorization' => 'Bearer ' . $source->refresh($audience)],
        );
    }

    /** @param \Closure(ServiceRequest): mixed $headerProvider returns header names mapped to strings */
    public static function custom(\Closure $headerProvider): self
    {
        return new self($headerProvider);
    }

    /**
     * @param \Closure(ServiceRequest): mixed $provider
     *
     * @return array<string, string>
     *
     * @throws ConfigurationException When the provider returns anything but header names mapped to strings
     */
    private function headersFrom(\Closure $provider, ServiceRequest $request): array
    {
        $headers = $provider($request);

        if (!is_array($headers) || !array_all($headers, static fn(mixed $value, int|string $name): bool => is_string($name) && is_string($value))) {
            throw InvalidConfigurationException::headerProviderMalformed();
        }

        /** @var array<string, string> $headers the analysers do not narrow an array from array_all() over its keys and values (E-077) */
        return $headers;
    }

    /** @throws ConfigurationException When a token closure returns anything but a string */
    private static function text(mixed $token): string
    {
        if (!is_string($token)) {
            throw InvalidConfigurationException::tokenNotAString();
        }

        return $token;
    }
}
