<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\ValueObject;

use KaririCode\ServiceClient\Exception\InvalidEndpointException;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;

// ── Value Object: ServiceEndpoint ────────────────────────────────────
// Where a service lives: host, port, protocol, TLS, base path.
// ─────────────────────────────────────────────────────────────────────

/**
 * Where a service lives: the host, port, protocol, TLS and base path that
 * a ServiceResolver returns for a logical service name. The constructor
 * rejects what would build an ambiguous URL: a host that is not a host
 * name or an IP address, a port outside 1–65535, a base path that does not
 * start with "/" or carries a query, a fragment, spaces or control
 * characters.
 *
 * Preconditions: none beyond the constructor's checks; an IPv6 host is
 * given without brackets ("::1").
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
 * use KaririCode\ServiceClient\Enum\Protocol;
 *
 * $endpoint = new ServiceEndpoint('catalog.example', 443, Protocol::Http, basePath: '/v1');
 * assert($endpoint->baseUri() === 'https://catalog.example/v1');
 * ```
 *
 * References: ADR-008; RFC 3986 §3.2 (authority); RFC 1123 §2.1 (host
 * names). ARFA 1.3 P2: immutable values.
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-3.2
 *
 * @api
 */
final readonly class ServiceEndpoint
{
    /** A base path: empty, or "/" followed by no space, control character, "?" or "#". */
    private const string BASE_PATH = '~\A(?:/[^\x00-\x20\x7F?#]*)?\z~';

    /**
     * @param array<string, string> $metadata
     *
     * @throws ConfigurationException When the host, port or base path cannot form a URL
     */
    public function __construct(
        public string $host,
        public int $port,
        public Protocol $protocol,
        public bool $tls = true,
        public string $basePath = '',
        public array $metadata = [],
    ) {
        if (filter_var($host, FILTER_VALIDATE_IP) === false && filter_var(value: $host, filter: FILTER_VALIDATE_DOMAIN, options: FILTER_FLAG_HOSTNAME) === false) {
            throw InvalidEndpointException::endpointHostInvalid();
        }

        if ($port < 1 || $port > 65535) {
            throw InvalidEndpointException::endpointPortOutOfRange();
        }

        if (preg_match(self::BASE_PATH, $basePath) !== 1) {
            throw InvalidEndpointException::endpointBasePathInvalid();
        }
    }

    /** The scheme, authority and base path, without a trailing slash of its own. */
    public function baseUri(): string
    {
        $scheme = match ($this->protocol) {
            Protocol::WebSocket => $this->tls ? 'wss' : 'ws',
            default => $this->tls ? 'https' : 'http',
        };
        $host = str_contains($this->host, ':') ? '[' . $this->host . ']' : $this->host;
        $port = $this->port === ($this->tls ? 443 : 80) ? '' : ':' . $this->port;

        return $scheme . '://' . $host . $port . $this->basePath;
    }
}
