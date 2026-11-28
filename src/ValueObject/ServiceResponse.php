<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\ValueObject;

// ── Value Object ─────────────────────────────────────────────────────
// Protocol-agnostic outbound response.
// Wraps the raw response with protocol-independent accessors.
// ──────────────────────────────────────────────────────────────────

final readonly class ServiceResponse
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $metadata
     */
    public function __construct(
        public int $statusCode,
        public mixed $body,
        public array $headers = [],
        public array $metadata = [],
        public float $durationMs = 0.0,
    ) {
    }

    public function isSuccess(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }

    public function isClientError(): bool
    {
        return $this->statusCode >= 400 && $this->statusCode < 500;
    }

    public function isServerError(): bool
    {
        return $this->statusCode >= 500;
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        if (is_array($this->body)) {
            return $this->body;
        }

        if (is_string($this->body)) {
            $decoded = json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : ['data' => $decoded];
        }

        return [];
    }
}
