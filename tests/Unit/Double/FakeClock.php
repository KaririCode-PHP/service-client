<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Double;

/** A monotonic clock the test moves by hand; sleeping advances it. */
final class FakeClock
{
    /** @var list<int> */
    public private(set) array $sleeps = [];

    public function __construct(public private(set) float $now = 1000.0) {}

    public function advance(float $seconds): void
    {
        $this->now += $seconds;
    }

    /** @return \Closure(): float */
    public function reader(): \Closure
    {
        return fn(): float => $this->now;
    }

    /**
     * Records each wait and moves the clock by it.
     *
     * @return \Closure(int): void waits the given microseconds
     */
    public function sleeper(): \Closure
    {
        return function (int $microseconds): void {
            $this->sleeps[] = $microseconds;
            $this->now += $microseconds / 1_000_000;
        };
    }
}
