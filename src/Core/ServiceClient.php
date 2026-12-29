<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Contract\Channel;
use KaririCode\ServiceClient\Contract\ServiceResolver;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\CallResult;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Core: ServiceClient ──────────────────────────────────────────────
// Resolves, intercepts and sends unary, stream and channel calls.
// ─────────────────────────────────────────────────────────────────────

/**
 * The outbound mirror of the router: each call resolves the service name
 * to an endpoint (its ServiceConfiguration first, then the resolver),
 * adds the endpoint metadata (`_endpoint`, `_host`, `_port`, `_tls`) and
 * the service's default timeout, and runs the global interceptors, then
 * the service's, around the transport of the endpoint's protocol (the
 * endpoint, not the request, decides how a service is reached).
 *
 *   call()    unary request and response (HTTP, GraphQL, gRPC)
 *   stream()  server streaming (SSE)
 *   connect() a bidirectional channel (WebSocket); the unary
 *             interceptors see the opening as a 101 response, so auth,
 *             tracing and logging wrap it
 *
 * Preconditions: the transports of every protocol in use are registered.
 *
 * Thread-safety: immutable; one client serves every call of a worker.
 *
 * Side effects: network I/O through the transports.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\ServiceClient;
 * use KaririCode\ServiceClient\Core\MapServiceResolver;
 * use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
 * use KaririCode\ServiceClient\Enum\Protocol;
 * use KaririCode\ServiceClient\Core\TransportRegistry;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\Core\InterceptorPipeline;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $resolver = new MapServiceResolver();
 * $resolver->register('catalog', new ServiceEndpoint('catalog.example', 443, Protocol::Http));
 * $registry = new TransportRegistry();
 * $registry->registerTransport(RecordingTransport::answering(200, 'available'));
 * $client = new ServiceClient($resolver, $registry, new InterceptorPipeline());
 * $result = $client->call(ServiceRequest::http('catalog', 'GET', '/items'));
 * assert($result->response->body === 'available' && $result->attemptCount === 1);
 * ```
 *
 * References: ADR-001, ADR-004; Richardson, Microservices Patterns, ch. 3.
 * ARFA 1.3 P4: protocol-agnostic core.
 *
 * @see https://github.com/KaririCode-PHP/service-client/blob/main/docs/spec/SPEC-001-service-client.md
 *
 * @api
 */
final readonly class ServiceClient
{
    /** @var array<string, InterceptorPipeline> the global interceptors, then those of the service, per service name */
    private array $pipelines;

    /** @param array<string, ServiceConfiguration> $configurations per service name */
    public function __construct(
        private ServiceResolver $resolver,
        private TransportRegistry $transports,
        private InterceptorPipeline $globalPipeline,
        private array $configurations = [],
    ) {
        $this->pipelines = array_map(
            static fn(ServiceConfiguration $configuration): InterceptorPipeline => self::pipeline(global: $globalPipeline, configuration: $configuration),
            $configurations,
        );
    }

    /** @throws ServiceClientException When the call cannot complete */
    public function call(ServiceRequest $request): CallResult
    {
        $start = hrtime(true);
        [$enriched, $pipeline, $protocol] = $this->prepare($request);
        $transport = $this->transports->transport($protocol);
        $response = $pipeline->execute($enriched, $transport->send(...));
        /** @var mixed $attempts set by RetryInterceptor; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $attempts = $response->metadata['attempts'] ?? 1;
        /** @var mixed $traceId set by TracingInterceptor; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $traceId = $response->metadata['trace_id'] ?? null;

        return new CallResult(
            response: $response,
            attemptCount: is_int($attempts) ? $attempts : 1,
            totalDurationMs: (hrtime(true) - $start) / 1_000_000,
            traceId: is_string($traceId) ? $traceId : null,
        );
    }

    /**
     * @return \Generator<int, ServiceResponse>
     *
     * @throws ServiceClientException When the stream cannot be opened
     */
    public function stream(ServiceRequest $request): \Generator
    {
        [$enriched, $pipeline, $protocol] = $this->prepare($request);
        $transport = $this->transports->streamingTransport($protocol);

        return $pipeline->executeStream($enriched, $transport->stream(...));
    }

    /** @throws ServiceClientException When the channel cannot be opened */
    public function connect(ServiceRequest $request): Channel
    {
        [$enriched, $pipeline, $protocol] = $this->prepare($request);
        $transport = $this->transports->bidirectionalTransport($protocol);
        $channel = null;

        $pipeline->execute($enriched, static function (ServiceRequest $current) use ($transport, &$channel): ServiceResponse {
            $channel?->close();
            $channel = $transport->connect($current);

            return new ServiceResponse(statusCode: 101, body: null, metadata: ['channel_open' => true]);
        });

        return $channel ?? throw ConnectionFailedException::channelNotOpened($request->service);
    }

    /**
     * The request with its endpoint metadata and default timeout, the
     * pipeline of its service and the protocol of its endpoint, which
     * picks the transport.
     *
     * @return array{0: ServiceRequest, 1: InterceptorPipeline, 2: Protocol}
     */
    private function prepare(ServiceRequest $request): array
    {
        $configuration = $this->configurations[$request->service] ?? null;
        $endpoint = $configuration === null ? $this->resolver->resolve($request->service) : $configuration->endpoint;
        $enriched = self::enrich(request: $request, endpoint: $endpoint, defaultTimeoutSeconds: $configuration?->defaultTimeoutSeconds);

        return [$enriched, $this->pipelines[$request->service] ?? $this->globalPipeline, $endpoint->protocol];
    }

    private static function pipeline(InterceptorPipeline $global, ServiceConfiguration $configuration): InterceptorPipeline
    {
        $pipeline = $global;

        foreach ($configuration->interceptors as $interceptor) {
            $pipeline = $pipeline->addInterceptor($interceptor);
        }

        foreach ($configuration->streamInterceptors as $interceptor) {
            $pipeline = $pipeline->addStreamInterceptor($interceptor);
        }

        return $pipeline;
    }

    private static function enrich(ServiceRequest $request, ServiceEndpoint $endpoint, ?float $defaultTimeoutSeconds): ServiceRequest
    {
        return new ServiceRequest(
            service: $request->service,
            method: $request->method,
            protocol: $request->protocol,
            payload: $request->payload,
            headers: $request->headers,
            metadata: [
                ...$request->metadata,
                '_endpoint' => $endpoint->baseUri(),
                '_host' => $endpoint->host,
                '_port' => $endpoint->port,
                '_tls' => $endpoint->tls,
            ],
            timeoutSeconds: $request->timeoutSeconds ?? $defaultTimeoutSeconds,
        );
    }
}
