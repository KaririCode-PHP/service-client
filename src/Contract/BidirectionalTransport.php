<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\ValueObject\ServiceRequest;

// ── Contract ─────────────────────────────────────────────────────────
// Bidirectional transport: persistent channel, both sides send.
// Used by WebSocket and gRPC bidirectional streaming.
// ──────────────────────────────────────────────────────────────────

interface BidirectionalTransport
{
    public function connect(ServiceRequest $request): Channel;

    public function supports(string $protocol): bool;
}
