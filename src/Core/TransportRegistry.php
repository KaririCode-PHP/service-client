<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Contract\BidirectionalTransport;
use KaririCode\ServiceClient\Contract\StreamingTransport;
use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Exception\ServiceClientException;

// ── Core ─────────────────────────────────────────────────────────────
// Registry of transport implementations indexed by protocol.
// Auto-selects the correct transport for a given protocol string.
// ──────────────────────────────────────────────────────────────────

final class TransportRegistry
{
    /** @var list<Transport> */
    private array $unary = [];

    /** @var list<StreamingTransport> */
    private array $streaming = [];

    /** @var list<BidirectionalTransport> */
    private array $bidirectional = [];

    public function registerTransport(Transport $transport): void
    {
        $this->unary[] = $transport;
    }

    public function registerStreamingTransport(StreamingTransport $transport): void
    {
        $this->streaming[] = $transport;
    }

    public function registerBidirectionalTransport(BidirectionalTransport $transport): void
    {
        $this->bidirectional[] = $transport;
    }

    public function transport(string $protocol): Transport
    {
        foreach ($this->unary as $transport) {
            if ($transport->supports($protocol)) {
                return $transport;
            }
        }

        throw ServiceClientException::transportNotFound($protocol);
    }

    public function streamingTransport(string $protocol): StreamingTransport
    {
        foreach ($this->streaming as $transport) {
            if ($transport->supports($protocol)) {
                return $transport;
            }
        }

        throw ServiceClientException::transportNotFound($protocol . ' (streaming)');
    }

    public function bidirectionalTransport(string $protocol): BidirectionalTransport
    {
        foreach ($this->bidirectional as $transport) {
            if ($transport->supports($protocol)) {
                return $transport;
            }
        }

        throw ServiceClientException::transportNotFound($protocol . ' (bidirectional)');
    }
}
