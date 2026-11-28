<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Double;

use KaririCode\Contract\Resilience\RateLimitDecision;
use KaririCode\Contract\Resilience\RateLimiter;

/** A rate limiter of kariricode/contract that admits a fixed number of calls per key. */
final class FakeRateLimiter implements RateLimiter
{
    /** @var array<string, int> */
    public private(set) array $attempts = [];

    public function __construct(private readonly int $limit, private readonly int $retryAfter = 7) {}

    #[\Override]
    public function attempt(string $key, int $cost = 1): RateLimitDecision
    {
        $used = $this->attempts[$key] ?? 0;
        $allowed = $used + $cost <= $this->limit;

        if ($allowed) {
            $this->attempts[$key] = $used + $cost;
        }

        return $this->decision(allowed: $allowed, remaining: $this->limit - ($this->attempts[$key] ?? 0));
    }

    #[\Override]
    public function peek(string $key): RateLimitDecision
    {
        $remaining = $this->limit - ($this->attempts[$key] ?? 0);

        return $this->decision(allowed: $remaining > 0, remaining: $remaining);
    }

    #[\Override]
    public function reset(string $key): void
    {
        unset($this->attempts[$key]);
    }

    private function decision(bool $allowed, int $remaining): RateLimitDecision
    {
        return new readonly class ($allowed, $this->limit, $remaining, $allowed ? 0 : $this->retryAfter) implements RateLimitDecision {
            public function __construct(
                public bool $allowed,
                public int $limit,
                public int $remaining,
                public int $retryAfter,
                public int $resetAfter = 60,
            ) {}
        };
    }
}
