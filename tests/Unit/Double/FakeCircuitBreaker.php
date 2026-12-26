<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Double;

use KaririCode\Contract\Resilience\CallPermit;
use KaririCode\Contract\Resilience\ManualCircuitBreaker;

/**
 * A circuit breaker of kariricode/contract that records the failures its
 * operations throw, and rejects every call while it holds a rejection.
 */
final class FakeCircuitBreaker implements ManualCircuitBreaker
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

    #[\Override]
    public function tryAcquirePermit(): ?CallPermit
    {
        return $this->isOpen() ? null : $this->acquirePermit();
    }

    #[\Override]
    public function acquirePermit(): CallPermit
    {
        if ($this->rejection !== null) {
            throw $this->rejection;
        }

        return new class implements CallPermit {};
    }

    #[\Override]
    public function recordSuccess(CallPermit $permit): void
    {
        ++$this->successes;
    }

    #[\Override]
    public function recordFailure(CallPermit $permit, \Throwable $error): void
    {
        $this->failures[] = $error;
    }

    #[\Override]
    public function releasePermit(CallPermit $permit): void {}
}
