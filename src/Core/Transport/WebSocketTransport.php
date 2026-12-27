<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Contract\BidirectionalTransport;
use KaririCode\ServiceClient\Contract\Channel;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;

// ── Transport: WebSocketTransport ────────────────────────────────────
// Opens WebSocket channels through an injected factory.
// ─────────────────────────────────────────────────────────────────────

/**
 * Opens WebSocket channels through a factory the application supplies (a
 * Ratchet, Amp or Swoole client wrapped as a Channel): the package ships
 * no WebSocket handshake or framing of its own. The factory receives the
 * request, whose `_endpoint` metadata is the ws:// or wss:// base URI and
 * whose `path` metadata is the resource.
 *
 * Preconditions: a factory is given and returns a Channel.
 *
 * Thread-safety: no state of its own.
 *
 * Side effects: whatever the factory does (opens a connection).
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\Transport\WebSocketTransport;
 * use KaririCode\ServiceClient\Tests\Unit\Double\FakeChannel;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $transport = new WebSocketTransport(static fn(ServiceRequest $request): FakeChannel => new FakeChannel());
 * $channel = $transport->connect(ServiceRequest::websocket('catalog', '/updates'));
 * $channel->send('hello');
 * assert($channel->receive()->body === 'hello');
 * $channel->close();
 * assert(!$channel->isOpen());
 * ```
 *
 * References: ADR-002; RFC 6455.
 *
 * @see https://www.rfc-editor.org/rfc/rfc6455
 *
 * @api
 */
final readonly class WebSocketTransport implements BidirectionalTransport
{
    /** @param (\Closure(ServiceRequest): mixed)|null $channelFactory */
    public function __construct(private ?\Closure $channelFactory = null) {}

    #[\Override]
    public function connect(ServiceRequest $request): Channel
    {
        if ($this->channelFactory === null) {
            throw TransportErrorException::webSocketFactoryMissing($request->service);
        }

        $channel = ($this->channelFactory)($request);

        if (!$channel instanceof Channel) {
            throw TransportErrorException::webSocketFactoryReturnedNoChannel($request->service);
        }

        return $channel;
    }

    #[\Override]
    public function supports(Protocol $protocol): bool
    {
        return $protocol === Protocol::WebSocket;
    }
}
