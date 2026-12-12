<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Contract: StreamingTransport ─────────────────────────────────────
// Server streaming: one request in, a stream of responses out.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sends one request and yields the responses the server streams back:
 * Server-Sent Events, gRPC server streaming. The generator runs lazily:
 * nothing is sent until the caller starts iterating, and the connection
 * closes when iteration ends or the generator is destroyed.
 *
 * Preconditions: the request carries the endpoint metadata ServiceClient
 * adds.
 *
 * Thread-safety: each call opens its own connection; one instance serves
 * every call of a worker.
 *
 * Side effects: network I/O while the generator is iterated.
 *
 * Example:
 *
 *     foreach ($registry->streamingTransport(Protocol::Sse)->stream($request) as $event) {
 *         $handler->handle($event->body);
 *     }
 *
 * References: ADR-001, ADR-008; WHATWG HTML §9.2 (server-sent events).
 *
 * @see https://html.spec.whatwg.org/multipage/server-sent-events.html
 *
 * @api
 */
interface StreamingTransport
{
    /**
     * @return \Generator<int, ServiceResponse>
     *
     * @throws ServiceClientException When the stream cannot be opened or breaks
     */
    public function stream(ServiceRequest $request): \Generator;

    public function supports(Protocol $protocol): bool;
}
