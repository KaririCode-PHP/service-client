<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;

// ── Contract: BidirectionalTransport ─────────────────────────────────
// Bidirectional transport: opens a channel both sides use.
// ─────────────────────────────────────────────────────────────────────

/**
 * Opens a persistent channel on which both sides send: WebSocket, gRPC
 * bidirectional streaming. The caller owns the channel and closes it.
 *
 * Preconditions: the request carries the endpoint metadata ServiceClient
 * adds.
 *
 * Thread-safety: each call opens its own channel; one instance serves
 * every call of a worker.
 *
 * Side effects: opens a network connection that stays open until the
 * channel is closed.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Contract\BidirectionalTransport;
 * use KaririCode\ServiceClient\Core\Transport\WebSocketTransport;
 * use KaririCode\ServiceClient\Tests\Unit\Double\FakeChannel;
 * use KaririCode\ServiceClient\Enum\Protocol;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $transport = new WebSocketTransport(static fn(ServiceRequest $request): FakeChannel => new FakeChannel());
 * assert($transport instanceof BidirectionalTransport);
 * assert($transport->supports(Protocol::WebSocket));
 * $channel = $transport->connect(ServiceRequest::websocket('catalog', '/updates'));
 * $channel->close();
 * assert(!$channel->isOpen());
 * ```
 *
 * References: ADR-001; RFC 6455 (WebSocket).
 *
 * @see https://www.rfc-editor.org/rfc/rfc6455
 *
 * @api
 */
interface BidirectionalTransport
{
    /** @throws ServiceClientException When the channel cannot be opened */
    public function connect(ServiceRequest $request): Channel;

    public function supports(Protocol $protocol): bool;
}
