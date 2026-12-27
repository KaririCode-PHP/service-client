<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\ValueObject;

use KaririCode\ServiceClient\Exception\ResponseException;

// ── Value Object: ServiceResponse ────────────────────────────────────
// A protocol-agnostic response; immutable.
// ─────────────────────────────────────────────────────────────────────

/**
 * A protocol-agnostic response: the status (HTTP, or the HTTP equivalent
 * of a gRPC status), the body, the headers, the metadata transports and
 * interceptors add (`attempts` from RetryInterceptor, `trace_id` from
 * TracingInterceptor, `grpc_status`, `event_type`) and the duration.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\ValueObject\ServiceResponse;
 *
 * $response = new ServiceResponse(200, '{"name":"Ada"}', ['Content-Type' => 'application/json']);
 * assert($response->isSuccess());
 * assert($response->header('content-type') === 'application/json');
 * assert($response->json() === ['name' => 'Ada']);
 * ```
 *
 * References: ADR-004; RFC 9110 §15 (status codes); RFC 8259 (JSON).
 * ARFA 1.3 P2: immutable values.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-15
 *
 * @api
 */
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
    ) {}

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
     * The body as an array: an array body as it is, a JSON text decoded (a
     * decoded scalar under the key "data"), any other body empty.
     *
     * @return array<array-key, mixed>
     *
     * @throws ResponseException When a string body is not valid JSON
     */
    public function json(): array
    {
        if (is_array($this->body)) {
            return $this->body;
        }

        if (!is_string($this->body)) {
            return [];
        }

        try {
            /** @var mixed $decoded a response body is untyped; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
            $decoded = json_decode(json: $this->body, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw ResponseException::bodyNotJson($exception);
        }

        return is_array($decoded) ? $decoded : ['data' => $decoded];
    }

    /** @param array<string, mixed> $metadata */
    public function withMetadata(array $metadata): self
    {
        return new self(
            statusCode: $this->statusCode,
            body: $this->body,
            headers: $this->headers,
            metadata: [...$this->metadata, ...$metadata],
            durationMs: $this->durationMs,
        );
    }
}
