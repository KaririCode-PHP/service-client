<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Exception\TransportNotFoundException;
use KaririCode\ServiceClient\Contract\BidirectionalTransport;
use KaririCode\ServiceClient\Contract\StreamingTransport;
use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;

// ── Core: TransportRegistry ──────────────────────────────────────────
// The transports of each call pattern, chosen by protocol.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds the transports of each call pattern (unary, streaming,
 * bidirectional) and picks, for a protocol, the first registered one that
 * supports it.
 *
 * Preconditions: register every transport before the first call.
 *
 * Thread-safety: the register methods change the instance; register at
 * boot, then only look up.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\TransportRegistry;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\Enum\Protocol;
 *
 * $registry = new TransportRegistry();
 * $transport = RecordingTransport::answering(200);
 * $registry->registerTransport($transport);
 * assert($registry->transport(Protocol::Http) === $transport);
 * ```
 *
 * References: ADR-001, ADR-002.
 *
 * @see https://github.com/KaririCode-PHP/service-client/blob/main/docs/adr/ADR-002-protocol-enum.md
 *
 * @api
 */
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

    /** @throws ConfigurationException When no unary transport supports the protocol */
    public function transport(Protocol $protocol): Transport
    {
        foreach ($this->unary as $transport) {
            if ($transport->supports($protocol)) {
                return $transport;
            }
        }

        throw TransportNotFoundException::transportNotFound($protocol, 'unary');
    }

    /** @throws ConfigurationException When no streaming transport supports the protocol */
    public function streamingTransport(Protocol $protocol): StreamingTransport
    {
        foreach ($this->streaming as $transport) {
            if ($transport->supports($protocol)) {
                return $transport;
            }
        }

        throw TransportNotFoundException::transportNotFound($protocol, 'streaming');
    }

    /** @throws ConfigurationException When no bidirectional transport supports the protocol */
    public function bidirectionalTransport(Protocol $protocol): BidirectionalTransport
    {
        foreach ($this->bidirectional as $transport) {
            if ($transport->supports($protocol)) {
                return $transport;
            }
        }

        throw TransportNotFoundException::transportNotFound($protocol, 'bidirectional');
    }
}
