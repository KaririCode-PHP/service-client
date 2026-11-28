<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\ServiceResolver;
use KaririCode\ServiceClient\Contract\StreamInterceptor;

// ── Core ─────────────────────────────────────────────────────────────
// Fluent builder for ServiceClient.
// Separates construction from usage.
// ──────────────────────────────────────────────────────────────────

final class ServiceClientFactory
{
    private ?ServiceResolver $resolver = null;
    private ?TransportRegistry $transports = null;

    /** @var list<Interceptor> */
    private array $globalInterceptors = [];

    /** @var list<StreamInterceptor> */
    private array $globalStreamInterceptors = [];

    /** @var array<string, ServiceConfiguration> */
    private array $serviceConfigs = [];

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

    public function configureService(string $name, ServiceConfiguration $config): self
    {
        $this->serviceConfigs[$name] = $config;

        return $this;
    }

    public function build(): ServiceClient
    {
        $resolver = $this->resolver ?? new MapServiceResolver();
        $transports = $this->transports ?? new TransportRegistry();

        $pipeline = new InterceptorPipeline();

        foreach ($this->globalInterceptors as $interceptor) {
            $pipeline = $pipeline->addInterceptor($interceptor);
        }

        foreach ($this->globalStreamInterceptors as $interceptor) {
            $pipeline = $pipeline->addStreamInterceptor($interceptor);
        }

        $client = new ServiceClient($resolver, $transports, $pipeline);

        foreach ($this->serviceConfigs as $name => $config) {
            $client->configure($name, $config);
        }

        return $client;
    }
}
