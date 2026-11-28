<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Contract\BidirectionalTransport;
use KaririCode\ServiceClient\Contract\Channel;
use KaririCode\ServiceClient\Contract\ServiceResolver;
use KaririCode\ServiceClient\Contract\StreamingTransport;
use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\CallResult;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Core ─────────────────────────────────────────────────────────────
// Protocol-agnostic service client — the outbound mirror of Router.
//
// Three interaction patterns:
//   call()    → unary request/response (HTTP, gRPC, GraphQL)
//   stream()  → server-streaming (SSE, gRPC server-stream)
//   connect() → bidirectional (WebSocket, gRPC bidi)
//
// Each call resolves: service name → endpoint → transport → pipeline
// The interceptor chain wraps every call transparently.
// ──────────────────────────────────────────────────────────────────

final class ServiceClient
{
    /** @var array<string, ServiceConfiguration> */
    private array $configurations = [];

    public function __construct(
        private readonly ServiceResolver $resolver,
        private readonly TransportRegistry $transports,
        private readonly InterceptorPipeline $globalPipeline,
    ) {
    }

    // ── Configuration (boot-time only) ────────────────────────────

    /**
     * Register a per-service configuration. Call during bootstrap only —
     * modifying configurations after the first call() is undefined behavior
     * in long-running workers (RoadRunner, Swoole).
     */
    public function configure(string $serviceName, ServiceConfiguration $config): void
    {
        $this->configurations[$serviceName] = $config;
    }

    // ── Unary Call ─────────────────────────────────────────────────

    public function call(ServiceRequest $request): CallResult
    {
        $start = hrtime(true);
        $pipeline = $this->buildPipeline($request->service);
        $endpoint = $this->resolveEndpoint($request->service);

        $enriched = $this->enrichRequest($request, $endpoint);
        $transport = $this->transports->transport($endpoint->protocol->name);

        $response = $pipeline->execute(
            $enriched,
            static fn (ServiceRequest $req): ServiceResponse => $transport->send($req),
        );

        $durationMs = (hrtime(true) - $start) / 1_000_000;

        return new CallResult(
            response: $response,
            totalDurationMs: $durationMs,
        );
    }

    // ── Streaming ─────────────────────────────────────────────────

    /** @return \Generator<int, ServiceResponse> */
    public function stream(ServiceRequest $request): \Generator
    {
        $pipeline = $this->buildPipeline($request->service);
        $endpoint = $this->resolveEndpoint($request->service);

        $enriched = $this->enrichRequest($request, $endpoint);
        $streaming = $this->transports->streamingTransport($endpoint->protocol->name);

        return $pipeline->executeStream(
            $enriched,
            static fn (ServiceRequest $req): \Generator => $streaming->stream($req),
        );
    }

    // ── Bidirectional ─────────────────────────────────────────────

    public function connect(ServiceRequest $request): Channel
    {
        $pipeline = $this->buildPipeline($request->service);
        $endpoint = $this->resolveEndpoint($request->service);

        $enriched = $this->enrichRequest($request, $endpoint);
        $bidi = $this->transports->bidirectionalTransport($endpoint->protocol->name);

        // Run interceptors against the connect request.
        // Interceptors see a synthetic 101 response (WebSocket Upgrade).
        // This ensures auth, tracing, and logging wrap the connection.
        $channel = null;

        $pipeline->execute(
            $enriched,
            static function (ServiceRequest $req) use ($bidi, &$channel): ServiceResponse {
                $channel = $bidi->connect($req);

                return new ServiceResponse(
                    statusCode: 101,
                    body: null,
                    metadata: ['channel_open' => true],
                );
            },
        );

        if ($channel === null) {
            throw ServiceClientException::connectionFailed(
                $request->service,
                'Interceptor pipeline short-circuited the connection.',
            );
        }

        return $channel;
    }

    // ── Internal ──────────────────────────────────────────────────

    private function resolveEndpoint(string $service): ServiceEndpoint
    {
        if (isset($this->configurations[$service])) {
            return $this->configurations[$service]->endpoint;
        }

        return $this->resolver->resolve($service);
    }

    private function buildPipeline(string $service): InterceptorPipeline
    {
        $pipeline = $this->globalPipeline;

        if (isset($this->configurations[$service])) {
            $config = $this->configurations[$service];

            foreach ($config->interceptors as $interceptor) {
                $pipeline = $pipeline->addInterceptor($interceptor);
            }

            foreach ($config->streamInterceptors as $interceptor) {
                $pipeline = $pipeline->addStreamInterceptor($interceptor);
            }
        }

        return $pipeline;
    }

    private function enrichRequest(ServiceRequest $request, ServiceEndpoint $endpoint): ServiceRequest
    {
        $enriched = $request->withMetadata([
            '_endpoint' => $endpoint->baseUri(),
            '_host' => $endpoint->host,
            '_port' => $endpoint->port,
            '_tls' => $endpoint->tls,
        ]);

        // Apply per-service default timeout if request has none
        if ($enriched->timeoutSeconds === null && isset($this->configurations[$request->service])) {
            $defaultTimeout = $this->configurations[$request->service]->defaultTimeoutSeconds;

            if ($defaultTimeout !== null) {
                $enriched = $enriched->withTimeout($defaultTimeout);
            }
        }

        return $enriched;
    }
}
