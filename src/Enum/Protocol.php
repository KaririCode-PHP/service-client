<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Enum;

// ── Enum: Protocol ───────────────────────────────────────────────────
// The protocols a service speaks; each maps to transports.
// ─────────────────────────────────────────────────────────────────────

/**
 * The protocol of an endpoint, which picks the transport: HttpTransport
 * for Http, GraphqlTransport for GraphQL, GrpcTransport for Grpc,
 * SseTransport for Sse, WebSocketTransport for WebSocket. Pure enum (ARFA
 * 1.3 E-003): no external contract reads a backing value.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Enum\Protocol;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $request = ServiceRequest::sse('prices', '/events');
 * assert($request->protocol === Protocol::Sse);
 * assert(Protocol::Http->name === 'Http');
 * ```
 *
 * References: ADR-002. ARFA 1.3 E-003: pure enums.
 *
 * @see https://www.php.net/manual/en/language.enumerations.basics.php
 *
 * @api
 */
enum Protocol
{
    case Http;
    case Grpc;
    case GraphQL;
    case WebSocket;
    case Sse;
}
