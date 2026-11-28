<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\ValueObject;

use KaririCode\ServiceClient\Enum\Protocol;

// ── Value Object ─────────────────────────────────────────────────────
// Protocol-agnostic outbound request.
// Immutable — interceptors produce new instances via with*().
// ──────────────────────────────────────────────────────────────────

final readonly class ServiceRequest
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $metadata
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
    }

    // ── Named Constructors ────────────────────────────────────────

    public static function http(
        string $service,
        string $method,
        string $path,
        mixed $payload = null,
    ): self {
        return new self(
            service: $service,
            method: $method,
            protocol: Protocol::Http,
            payload: $payload,
            metadata: ['path' => $path],
        );
    }

    public static function rpc(
        string $service,
        string $rpcMethod,
        mixed $payload = null,
    ): self {
        return new self(
            service: $service,
            method: $rpcMethod,
            protocol: Protocol::Grpc,
            payload: $payload,
        );
    }

    public static function graphql(
        string $service,
        string $query,
        ?array $variables = null,
    ): self {
        return new self(
            service: $service,
            method: 'POST',
            protocol: Protocol::GraphQL,
            payload: ['query' => $query, 'variables' => $variables],
        );
    }

    public static function sse(string $service, string $path): self
    {
        return new self(
            service: $service,
            method: 'GET',
            protocol: Protocol::Sse,
            metadata: ['path' => $path],
        );
    }

    public static function websocket(string $service, string $path): self
    {
        return new self(
            service: $service,
            method: 'CONNECT',
            protocol: Protocol::WebSocket,
            metadata: ['path' => $path],
        );
    }

    // ── Immutable Transformers ────────────────────────────────────

    /** @param array<string, string> $headers */
    public function withHeaders(array $headers): self
    {
        return new self(
            service: $this->service,
            method: $this->method,
            protocol: $this->protocol,
            payload: $this->payload,
            headers: array_merge($this->headers, $headers),
            metadata: $this->metadata,
            timeoutSeconds: $this->timeoutSeconds,
        );
    }

    public function withTimeout(float $seconds): self
    {
        return new self(
            service: $this->service,
            method: $this->method,
            protocol: $this->protocol,
            payload: $this->payload,
            headers: $this->headers,
            metadata: $this->metadata,
            timeoutSeconds: $seconds,
        );
    }

    /** @param array<string, mixed> $metadata */
    public function withMetadata(array $metadata): self
    {
        return new self(
            service: $this->service,
            method: $this->method,
            protocol: $this->protocol,
            payload: $this->payload,
            headers: $this->headers,
            metadata: array_merge($this->metadata, $metadata),
            timeoutSeconds: $this->timeoutSeconds,
        );
    }
}
