<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Enum;

// ── Enum ─────────────────────────────────────────────────────────────
// Communication patterns, not wire protocols.
// Each maps to a Transport implementation.
// Pure enum per ARFA 1.3 E-003 — no external contract.
// ──────────────────────────────────────────────────────────────────

enum Protocol
{
    case Http;
    case Grpc;
    case GraphQL;
    case WebSocket;
    case Sse;
}
