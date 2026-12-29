<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Contract: Transport ──────────────────────────────────────────────
// Unary transport: one request in, one response out.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sends one request and returns its response: HTTP, GraphQL and unary
 * gRPC. TransportRegistry picks the first registered transport that
 * supports the endpoint's protocol.
 *
 * Preconditions: the request carries the endpoint metadata ServiceClient
 * adds (`_endpoint`, `_host`, `_port`, `_tls`); a status of 4xx or 5xx is
 * a response, not an exception.
 *
 * Thread-safety: implementations keep no per-call state, so one instance
 * serves every call of a worker.
 *
 * Side effects: network I/O.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Contract\Transport;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\Enum\Protocol;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $transport = RecordingTransport::answering(200, 'available');
 * assert($transport instanceof Transport && $transport->supports(Protocol::Http));
 * assert($transport->send(ServiceRequest::http('catalog', 'GET', '/items'))->body === 'available');
 * ```
 *
 * References: ADR-001, ADR-002, ADR-008. ARFA 1.3 P4: protocol-agnostic
 * core, protocol-specific edges.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110
 *
 * @api
 */
interface Transport
{
    /** @throws ServiceClientException When the call cannot complete */
    public function send(ServiceRequest $request): ServiceResponse;

    public function supports(Protocol $protocol): bool;
}
