<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;

// ── Core ─────────────────────────────────────────────────────────────
// Per-service configuration: endpoint + interceptor chain.
// Built via ServiceClientFactory, consumed by ServiceClient.
// ──────────────────────────────────────────────────────────────────

final readonly class ServiceConfiguration
{
    /**
     * @param list<Interceptor>       $interceptors
     * @param list<StreamInterceptor> $streamInterceptors
     */
    public function __construct(
        public ServiceEndpoint $endpoint,
        public array $interceptors = [],
        public array $streamInterceptors = [],
        public ?float $defaultTimeoutSeconds = null,
    ) {
    }
}
