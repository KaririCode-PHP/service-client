<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\ServiceResolver;
use KaririCode\ServiceClient\Contract\StreamInterceptor;

// ── Core: ServiceClientFactory ───────────────────────────────────────
// Builds a ServiceClient: resolver, transports, interceptors.
// ─────────────────────────────────────────────────────────────────────

/**
 * Builds a ServiceClient fluently: the resolver (an empty
 * MapServiceResolver by default), the transports (an empty registry by
 * default), the global interceptors in the order they run, and the
 * per-service configurations. build() can be called again; each client
 * gets the settings of that moment.
 *
 * Preconditions: none.
 *
 * Thread-safety: a builder; use it at boot, from one place.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Core\ServiceClientFactory;
 * use KaririCode\ServiceClient\Core\ServiceConfiguration;
 * use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
 * use KaririCode\ServiceClient\Enum\Protocol;
 * use KaririCode\ServiceClient\Core\TransportRegistry;
 * use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 *
 * $registry = new TransportRegistry();
 * $transport = RecordingTransport::answering(200, 'available');
 * $registry->registerTransport($transport);
 * $client = ServiceClientFactory::create()->withTransports($registry)
 *     ->configureService('catalog', new ServiceConfiguration(
 *         new ServiceEndpoint('catalog.example', 443, Protocol::Http), defaultTimeoutSeconds: 3.0,
 *     ))->build();
 * assert($client->call(ServiceRequest::http('catalog', 'GET', '/items'))->response->body === 'available');
 * assert($transport->last()->timeoutSeconds === 3.0);
 * ```
 *
 * References: ADR-001; Gamma et al., Design Patterns, "Builder".
 *
 * @see https://github.com/KaririCode-PHP/service-client/blob/main/docs/adr/ADR-001-interceptor-pipeline.md
 *
 * @api
 */
final class ServiceClientFactory
{
    private ?ServiceResolver $resolver = null;

    private ?TransportRegistry $transports = null;

    /** @var list<Interceptor> */
    private array $globalInterceptors = [];

    /** @var list<StreamInterceptor> */
    private array $globalStreamInterceptors = [];

    /** @var array<string, ServiceConfiguration> */
    private array $serviceConfigurations = [];

    public static function create(): self
    {
        return new self();
    }

    public function withResolver(ServiceResolver $resolver): self
    {
        $this->resolver = $resolver;

        return $this;
    }

    public function withTransports(TransportRegistry $transports): self
    {
        $this->transports = $transports;

        return $this;
    }

    public function addGlobalInterceptor(Interceptor $interceptor): self
    {
        $this->globalInterceptors[] = $interceptor;

        return $this;
    }

    public function addGlobalStreamInterceptor(StreamInterceptor $interceptor): self
    {
        $this->globalStreamInterceptors[] = $interceptor;

        return $this;
    }

    public function configureService(string $name, ServiceConfiguration $configuration): self
    {
        $this->serviceConfigurations[$name] = $configuration;

        return $this;
    }

    public function build(): ServiceClient
    {
        return new ServiceClient(
            resolver: $this->resolver ?? new MapServiceResolver(),
            transports: $this->transports ?? new TransportRegistry(),
            globalPipeline: new InterceptorPipeline($this->globalInterceptors, $this->globalStreamInterceptors),
            configurations: $this->serviceConfigurations,
        );
    }
}
