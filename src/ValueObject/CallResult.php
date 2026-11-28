<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\ValueObject;

// ── Value Object ─────────────────────────────────────────────────────
// Rich result wrapping a ServiceResponse with attempt metadata.
// Tracks retries, circuit breaker state, and tracing context.
// ──────────────────────────────────────────────────────────────────

final readonly class CallResult
{
    public function __construct(
        public ServiceResponse $response,
        public int $attemptCount = 1,
        public float $totalDurationMs = 0.0,
        public ?string $traceId = null,
        public bool $fromCache = false,
    ) {
    }
}
