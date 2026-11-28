<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\ValueObject;

use KaririCode\ServiceClient\Enum\Protocol;

// ── Value Object ─────────────────────────────────────────────────────
// Immutable description of where a service lives.
// Resolved by ServiceResolver from a logical service name.
// ──────────────────────────────────────────────────────────────────

final readonly class ServiceEndpoint
{
    /**
     * @param array<string, string> $metadata
     */
    public function __construct(
        public string $host,
        public int $port,
        public Protocol $protocol,
        public bool $tls = true,
        public string $basePath = '',
        public array $metadata = [],
    ) {
    }

    public function baseUri(): string
    {
        $scheme = match ($this->protocol) {
            Protocol::Http, Protocol::GraphQL => $this->tls ? 'https' : 'http',
            Protocol::Grpc => $this->tls ? 'https' : 'http',
            Protocol::WebSocket => $this->tls ? 'wss' : 'ws',
            Protocol::Sse => $this->tls ? 'https' : 'http',
        };

        $portSuffix = match (true) {
            $this->tls && $this->port === 443 => '',
            !$this->tls && $this->port === 80 => '',
            default => ':' . $this->port,
        };

        return $scheme . '://' . $this->host . $portSuffix . $this->basePath;
    }
}
