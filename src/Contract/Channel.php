<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\Exception\ChannelClosedException;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Contract: Channel ────────────────────────────────────────────────
// An open bidirectional channel (WebSocket, gRPC bidi).
// ─────────────────────────────────────────────────────────────────────

/**
 * An open bidirectional channel: send payloads, receive messages one at a
 * time or as a stream, close it. Implementations come from the channel
 * factory of WebSocketTransport or another BidirectionalTransport.
 *
 * Preconditions: send() and receive() on a closed channel throw
 * ChannelClosedException::channelClosed().
 *
 * Thread-safety: a channel belongs to one caller; implementations need
 * not be safe for concurrent use.
 *
 * Side effects: network I/O; close() releases the connection.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Contract\Channel;
 * use KaririCode\ServiceClient\Tests\Unit\Double\FakeChannel;
 *
 * $channel = new FakeChannel();
 * assert($channel instanceof Channel);
 * $channel->send('hello');
 * assert($channel->receive()->body === 'hello');
 * $channel->close();
 * assert(!$channel->isOpen());
 * ```
 *
 * References: ADR-001; RFC 6455 §5 (data framing).
 *
 * @see https://www.rfc-editor.org/rfc/rfc6455#section-5
 *
 * @api
 */
interface Channel
{
    /** @throws ServiceClientException When the channel is closed or the send fails */
    public function send(mixed $payload): void;

    /** @throws ServiceClientException When the channel is closed or the receive fails */
    public function receive(): ServiceResponse;

    /** @return \Generator<int, ServiceResponse> the messages until the channel closes */
    public function listen(): \Generator;

    public function close(): void;

    public function isOpen(): bool;
}
