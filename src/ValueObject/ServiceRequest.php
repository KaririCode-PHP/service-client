<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\ValueObject;

use KaririCode\ServiceClient\Exception\InvalidHeaderException;
use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;

// ── Value Object: ServiceRequest ─────────────────────────────────────
// A protocol-agnostic outbound request; immutable.
// ─────────────────────────────────────────────────────────────────────

/**
 * A protocol-agnostic outbound request: the logical service, the method
 * (an HTTP method, or the gRPC method path), the protocol, the payload,
 * the headers, metadata for transports and interceptors (`path` for HTTP,
 * SSE and WebSocket) and an optional timeout. Interceptors derive new
 * requests with the with*() methods.
 *
 * Header names must be tokens and values free of control characters
 * other than tab (RFC 9110 §5.1, §5.5), so a value taken from user input
 * cannot inject a header line (CWE-113); a timeout, when given, is
 * finite and greater than zero.
 *
 * Preconditions: none beyond the constructor's checks.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $original = ServiceRequest::http('catalog', 'GET', '/items');
 * $updated = $original->withHeaders(['Accept' => 'application/json'])->withTimeout(2.0);
 * assert($original->header('Accept') === null);
 * assert($updated->header('accept') === 'application/json');
 * assert($updated->timeoutSeconds === 2.0);
 * ```
 *
 * References: ADR-004, ADR-008; RFC 9110 §5.1, §5.5; CWE-113. ARFA 1.3 P2:
 * immutable values.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-5.5
 *
 * @api
 */
final readonly class ServiceRequest
{
    /** A header name: an RFC 9110 token. */
    private const string HEADER_NAME = '/\A[!#$%&\'*+\-.^_`|~0-9A-Za-z]+\z/';

    /** A header value: no control character but horizontal tab. */
    private const string HEADER_VALUE = '/\A[^\x00-\x08\x0A-\x1F\x7F]*\z/';

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $metadata
     *
     * @throws RequestException       When a header name is not a token or a value holds control characters
     * @throws ConfigurationException When the timeout is not finite and positive
     */
    public function __construct(
        public string $service,
        public string $method,
        public Protocol $protocol,
        public mixed $payload = null,
        public array $headers = [],
        public array $metadata = [],
        public ?float $timeoutSeconds = null,
    ) {
        foreach ($headers as $name => $value) {
            if (preg_match(self::HEADER_NAME, strval($name)) !== 1) {
                throw InvalidHeaderException::headerNameNotAToken();
            }

            if (preg_match(self::HEADER_VALUE, $value) !== 1) {
                throw InvalidHeaderException::headerValueHasControlCharacters(strval($name));
            }
        }

        if ($timeoutSeconds !== null && (!($timeoutSeconds > 0.0 && $timeoutSeconds < INF))) {
            throw InvalidConfigurationException::requestTimeoutNotPositive();
        }
    }

    // ── Named Constructors ───────────────────────────────────────────────

    public static function http(string $service, string $method, string $path, mixed $payload = null): self
    {
        return new self(service: $service, method: $method, protocol: Protocol::Http, payload: $payload, metadata: ['path' => $path]);
    }

    /** $rpcMethod is the gRPC method path, such as "/helloworld.Greeter/SayHello". */
    public static function rpc(string $service, string $rpcMethod, mixed $payload = null): self
    {
        return new self(service: $service, method: $rpcMethod, protocol: Protocol::Grpc, payload: $payload);
    }

    /** @param array<string, mixed>|null $variables */
    public static function graphql(string $service, string $query, ?array $variables = null): self
    {
        return new self(service: $service, method: 'POST', protocol: Protocol::GraphQL, payload: ['query' => $query, 'variables' => $variables]);
    }

    public static function sse(string $service, string $path): self
    {
        return new self(service: $service, method: 'GET', protocol: Protocol::Sse, metadata: ['path' => $path]);
    }

    /** Opens a bounded server event-stream by POST; requires a POST-enabled transport. */
    public static function ssePost(string $service, string $path, mixed $payload): self
    {
        return new self(service: $service, method: 'POST', protocol: Protocol::Sse, payload: $payload, metadata: ['path' => $path]);
    }

    /** The opening handshake of a WebSocket is a GET (RFC 6455 §4.1). */
    public static function websocket(string $service, string $path): self
    {
        return new self(service: $service, method: 'GET', protocol: Protocol::WebSocket, metadata: ['path' => $path]);
    }

    // ── Derived Requests ─────────────────────────────────────────────────

    /**
     * Adds or replaces headers. Header names are case-insensitive, so a
     * header already present under another case is replaced as well.
     *
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        $merged = $this->headers;

        foreach ($headers as $name => $value) {
            // Visit the header map directly; no temporary key list is required.
            foreach ($merged as $existing => $_) {
                if (strcasecmp(strval($existing), strval($name)) === 0) {
                    unset($merged[$existing]);
                }
            }

            $merged[$name] = $value;
        }

        return $this->copy(headers: $merged);
    }

    public function withTimeout(float $seconds): self
    {
        return $this->copy(timeoutSeconds: $seconds);
    }

    /** @param array<string, mixed> $metadata */
    public function withMetadata(array $metadata): self
    {
        return $this->copy(metadata: [...$this->metadata, ...$metadata]);
    }

    /** The value of a header, matched without regard to case; null when absent. */
    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $value) {
            if (strcasecmp(strval($key), $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param array<string, string>|null $headers
     * @param array<string, mixed>|null  $metadata
     */
    private function copy(?array $headers = null, ?array $metadata = null, ?float $timeoutSeconds = null): self
    {
        return new self(
            service: $this->service,
            method: $this->method,
            protocol: $this->protocol,
            payload: $this->payload,
            headers: $headers ?? $this->headers,
            metadata: $metadata ?? $this->metadata,
            timeoutSeconds: $timeoutSeconds ?? $this->timeoutSeconds,
        );
    }
}
