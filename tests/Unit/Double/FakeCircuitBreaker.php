<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Double;

use KaririCode\Contract\Resilience\CircuitBreaker;

/**
 * A circuit breaker of kariricode/contract that records the failures its
 * operations throw, and rejects every call while it holds a rejection.
 */
final class FakeCircuitBreaker implements CircuitBreaker
{
    /** @var list<\Throwable> */
    public private(set) array $failures = [];

    public private(set) int $successes = 0;

    public function __construct(private readonly ?\Throwable $rejection = null) {}

    #[\Override]
    public function execute(callable $operation): mixed
    {
        if ($this->rejection !== null) {
            throw $this->rejection;
        }

        try {
            $result = $operation();
        } catch (\Throwable $failure) {
            $this->failures[] = $failure;

            throw $failure;
        }

        ++$this->successes;

        return $result;
    }

    #[\Override]
    public function isOpen(): bool
    {
        return $this->rejection !== null;
    }
}
