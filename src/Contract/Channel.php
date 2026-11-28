<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Contract ─────────────────────────────────────────────────────────
// Persistent bidirectional channel (WebSocket, gRPC bidi).
// ──────────────────────────────────────────────────────────────────

interface Channel
{
    public function send(mixed $payload): void;

    public function receive(): ServiceResponse;

    /** @return \Generator<int, ServiceResponse> */
    public function listen(): \Generator;

    public function close(): void;

    public function isOpen(): bool;
}
