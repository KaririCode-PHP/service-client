<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Transport: GrpcTransport ─────────────────────────────────────────
// Unary gRPC through an injected invoker.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sends unary gRPC calls through an invoker the application supplies, so
 * the package needs neither ext-grpc nor a code generator: the invoker
 * gets the target ("host:port"), the method path, the payload and the
 * metadata (the request headers), and returns `[response, status]` the
 * way ext-grpc's `wait()` does, with `status->code` an integer. The gRPC
 * status maps to its HTTP equivalent; the code and details stay in the
 * `grpc_status` and `grpc_details` metadata. The invoker receives neither
 * the request's timeout nor the endpoint's `tls` setting: it sets its own
 * deadline and channel credentials.
 *
 * Preconditions: an invoker is given; it returns an array whose second
 * element is an object with an integer `code`.
 *
 * Thread-safety: no state of its own; the invoker's channels are its
 * own.
 *
 * Side effects: whatever the invoker does (network I/O).
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\Transport\GrpcTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $transport = new GrpcTransport(static fn(string $target, string $method, mixed $message, array $headers): array => [$message, (object) ["code" => 0, "details" => ""]]);
 * $request = ServiceRequest::rpc('catalog', 'Read', 'hello')->withMetadata(['_host' => 'catalog.example', '_port' => 443]);
 * $response = $transport->send($request);
 * assert($response->body === 'hello' && $response->statusCode === 200);
 * ```
 *
 * References: ADR-002; gRPC "Status codes"; google.rpc.Code (HTTP
 * mapping).
 *
 * @see https://grpc.github.io/grpc/core/md_doc_statuscodes.html
 *
 * @api
 */
final readonly class GrpcTransport implements Transport
{
    /** HTTP equivalents of the gRPC status codes, in code order (google.rpc.Code). */
    private const array HTTP_STATUS = [200, 499, 500, 400, 504, 404, 409, 403, 429, 400, 409, 400, 501, 500, 503, 500, 401];

    /** @param (\Closure(string, string, mixed, array<string, string>): mixed)|null $invoker */
    public function __construct(private ?\Closure $invoker = null) {}

    #[\Override]
    public function send(ServiceRequest $request): ServiceResponse
    {
        if ($this->invoker === null) {
            throw TransportErrorException::grpcInvokerMissing($request->service);
        }

        $target = sprintf('%s:%s', $this->metadata($request, '_host'), $this->metadata($request, '_port'));
        $start = hrtime(true);

        try {
            /** @var mixed $result Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
            $result = ($this->invoker)($target, $request->method, $request->payload, $request->headers);
        } catch (ServiceClientException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw TransportErrorException::grpcInvokerFailed(service: $request->service, previous: $exception);
        }

        $unpacked = $this->unpack(result: $result, request: $request);

        return new ServiceResponse(
            statusCode: self::HTTP_STATUS[$unpacked[1]] ?? 500,
            body: $unpacked[0],
            metadata: ['grpc_status' => $unpacked[1], 'grpc_details' => $unpacked[2]],
            durationMs: (hrtime(true) - $start) / 1_000_000,
        );
    }

    #[\Override]
    public function supports(Protocol $protocol): bool
    {
        return $protocol === Protocol::Grpc;
    }

    private function metadata(ServiceRequest $request, string $key): string
    {
        /** @var mixed $value metadata is untyped; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $value = $request->metadata[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The response message, the status code and its details.
     *
     * @return array{0: mixed, 1: int, 2: string}
     *
     * @throws TransportException When the invoker returned no status
     */
    private function unpack(mixed $result, ServiceRequest $request): array
    {
        /** @var mixed $status Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $status = is_array($result) ? ($result[1] ?? null) : null;
        $fields = is_object($status) ? get_object_vars($status) : [];
        $code = $fields['code'] ?? null;

        if (!is_array($result) || !is_int($code)) {
            throw TransportErrorException::grpcStatusMissing($request->service);
        }

        /** @var mixed $details Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $details = $fields['details'] ?? '';

        return [$result[0] ?? null, $code, is_string($details) ? $details : ''];
    }
}
