<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Transport;

use KaririCode\ServiceClient\Contract\BidirectionalTransport;
use KaririCode\ServiceClient\Contract\Channel;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;

// ── Transport ────────────────────────────────────────────────────────
// WebSocket bidirectional transport.
// Uses PHP streams for the handshake and frame I/O.
//
// For production, inject a WebSocket connection from
// KaririCode\WebSocket or a Ratchet/Amp adapter.
// ──────────────────────────────────────────────────────────────────

final class WebSocketTransport implements BidirectionalTransport
{
    /**
     * @param callable(ServiceRequest): Channel|null $channelFactory
     *   Allows injecting a real WebSocket implementation.
     */
    public function __construct(
        private readonly ?\Closure $channelFactory = null,
    ) {
    }

    public function connect(ServiceRequest $request): Channel
    {
        if ($this->channelFactory !== null) {
            return ($this->channelFactory)($request);
        }

        throw ServiceClientException::transportError(
            $request->service,
            'WebSocket channel factory not configured. Inject via constructor or use KaririCode\\WebSocket bridge.',
        );
    }

    public function supports(string $protocol): bool
    {
        return $protocol === 'WebSocket';
    }
}
