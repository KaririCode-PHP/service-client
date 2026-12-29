<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Exception\InvalidPathException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;

// ── Transport: HttpRequestTarget ─────────────────────────────────────
// Where an HTTP request goes: the peer, and the path it asks for.
// ─────────────────────────────────────────────────────────────────────

/**
 * Splits the URL of a request into what a connection and a request line
 * need. The URL is the endpoint's base URI, a slash and the request's `path`
 * metadata, so a path cannot change the authority; the path must be free of
 * spaces and control characters.
 *
 * Preconditions: the request went through ServiceClient, which adds the
 * `_endpoint` metadata.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $target = HttpRequestTarget::of($request);
 *     $target->address();   // 'ssl://catalog.internal:8443'
 *     $target->authority(); // 'catalog.internal:8443'
 *
 * References: ADR-008; RFC 9112 §3.2 (request target); RFC 9110 §7.2 (Host).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112#section-3.2
 *
 * @internal
 */
final readonly class HttpRequestTarget
{
    /** The schemes, each with its default port. */
    private const array PORTS = ['http' => 80, 'https' => 443];

    /** A request path: no space or control character. */
    private const string PATH = '/\A[^\x00-\x20\x7F]*\z/';

    /**
     * @param string $path        the path and query
     * @param string $credentials the user and password of the URL, or an empty string
     */
    private function __construct(private string $scheme, private string $host, private int $port, public string $path, #[\SensitiveParameter] public string $credentials) {}

    /** @throws RequestException|ConfigurationException|TransportException When the request has no path to send or no endpoint to send it to */
    public static function of(ServiceRequest $request): self
    {
        $parts = parse_url(self::url($request));
        $parts = $parts === false ? [] : $parts;
        $scheme = strtolower($parts['scheme'] ?? '');

        if (!isset($parts['host'], self::PORTS[$scheme])) {
            throw ConnectionFailedException::streamNotOpened(service: $request->service, previous: new \ErrorException('the endpoint is not an http or https URL'));
        }

        return new self(
            scheme: $scheme,
            host: $parts['host'],
            port: $parts['port'] ?? self::PORTS[$scheme],
            path: ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : ''),
            credentials: isset($parts['user']) ? urldecode($parts['user']) . ':' . urldecode($parts['pass'] ?? '') : '',
        );
    }

    /** The peer, as PHP's stream functions name it. */
    public function address(): string
    {
        return ($this->scheme === 'https' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
    }

    /** The value of the Host header: the port only when it is not the default one of the scheme. */
    public function authority(): string
    {
        return $this->host . ($this->port === self::PORTS[$this->scheme] ? '' : ':' . $this->port);
    }

    private static function url(ServiceRequest $request): string
    {
        $base = $request->metadata['_endpoint'] ?? null;
        $path = $request->metadata['path'] ?? '';

        if (!is_string($base)) {
            throw InvalidConfigurationException::requestWithoutEndpoint();
        }

        if (!is_string($path) || preg_match(self::PATH, $path) !== 1) {
            throw InvalidPathException::invalidPath();
        }

        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }
}
