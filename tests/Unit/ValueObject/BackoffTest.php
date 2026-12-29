<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\ValueObject;

use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\ValueObject\Backoff;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BackoffTest extends TestCase
{
    #[Test]
    public function withoutJitterTheDelaysGrowByTheMultiplierUpToTheCap(): void
    {
        $backoff = new Backoff(baseDelayMs: 100, multiplier: 2.0, maxDelayMs: 1_000, jitter: 0.0);

        self::assertSame([100, 100, 200, 400, 800, 1_000, 1_000], array_map($backoff->delayMilliseconds(...), [0, 1, 2, 3, 4, 5, 6]));
    }

    #[Test]
    public function aFractionalMultiplier(): void
    {
        $backoff = new Backoff(baseDelayMs: 100, multiplier: 1.5, maxDelayMs: 10_000, jitter: 0.0);

        self::assertSame([100, 150, 225, 337], array_map($backoff->delayMilliseconds(...), [1, 2, 3, 4]));
    }

    #[Test]
    public function aHugeAttemptNumberStaysAtTheCap(): void
    {
        self::assertSame(5_000, new Backoff(baseDelayMs: 100, maxDelayMs: 5_000, jitter: 0.0)->delayMilliseconds(10_000));
    }

    #[Test]
    public function jitterSubtractsUpToItsShareAndNeverExceedsTheCap(): void
    {
        $half = new Backoff(baseDelayMs: 1_000, multiplier: 1.0, maxDelayMs: 1_000, jitter: 0.5);
        $full = new Backoff(baseDelayMs: 1_000, multiplier: 1.0, maxDelayMs: 1_000, jitter: 1.0);
        $halfDelays = [];
        $fullDelays = [];

        for ($i = 0; $i < 300; ++$i) {
            $halfDelays[] = $half->delayMilliseconds(1);
            $fullDelays[] = $full->delayMilliseconds(1);
        }

        self::assertNotEmpty($halfDelays);
        self::assertNotEmpty($fullDelays);
        self::assertGreaterThanOrEqual(500, min($halfDelays));
        self::assertLessThanOrEqual(1_000, max($halfDelays));
        self::assertGreaterThanOrEqual(0, min($fullDelays));
        self::assertLessThanOrEqual(1_000, max($fullDelays));
        self::assertGreaterThan(1, count(array_unique($fullDelays)), 'the delays are random');
        self::assertLessThan(500, min($fullDelays), 'full jitter reaches the lower half');
    }

    #[Test]
    public function aZeroDelayStaysZero(): void
    {
        self::assertSame(0, new Backoff(baseDelayMs: 0, jitter: 1.0)->delayMilliseconds(3));
    }

    #[Test]
    public function defaults(): void
    {
        $backoff = new Backoff();

        self::assertSame(200, $backoff->baseDelayMs);
        self::assertSame(2.0, $backoff->multiplier);
        self::assertSame(10_000, $backoff->maxDelayMs);
        self::assertSame(0.5, $backoff->jitter);
    }

    /** @return iterable<string, array{int, float, int, float, string}> */
    public static function invalidSettings(): iterable
    {
        yield 'negative base delay' => [-1, 2.0, 100, 0.5, 'the base delay must not be negative'];
        yield 'multiplier below 1' => [100, 0.99, 1_000, 0.5, 'the multiplier must be finite and at least 1'];
        yield 'multiplier NaN' => [100, NAN, 1_000, 0.5, 'the multiplier must be finite and at least 1'];
        yield 'multiplier infinity' => [100, INF, 1_000, 0.5, 'the multiplier must be finite and at least 1'];
        yield 'multiplier negative infinity' => [100, -INF, 1_000, 0.5, 'the multiplier must be finite and at least 1'];
        yield 'cap below the base' => [100, 2.0, 99, 0.5, 'the maximum delay must not be below the base delay'];
        yield 'negative jitter' => [100, 2.0, 1_000, -0.01, 'the jitter must be finite and between 0 and 1'];
        yield 'jitter above 1' => [100, 2.0, 1_000, 1.01, 'the jitter must be finite and between 0 and 1'];
        yield 'jitter NaN' => [100, 2.0, 1_000, NAN, 'the jitter must be finite and between 0 and 1'];
        yield 'jitter infinity' => [100, 2.0, 1_000, INF, 'the jitter must be finite and between 0 and 1'];
        yield 'jitter negative infinity' => [100, 2.0, 1_000, -INF, 'the jitter must be finite and between 0 and 1'];
    }

    #[DataProvider('invalidSettings')]
    #[Test]
    #[Group('fail-closed')]
    public function rejectsSettingsOutOfRange(int $base, float $multiplier, int $max, float $jitter, string $reason): void
    {
        try {
            new Backoff(baseDelayMs: $base, multiplier: $multiplier, maxDelayMs: $max, jitter: $jitter);
            self::fail('the settings must be rejected');
        } catch (ConfigurationException $exception) {
            self::assertSame(6490, $exception->getCode());
            self::assertStringContainsString("Invalid Backoff configuration: {$reason}.", $exception->getMessage());
        }
    }

    #[Test]
    public function integerMaximumCapSaturatesWithoutFloatToIntegerOverflow(): void
    {
        $base = new Backoff(baseDelayMs: PHP_INT_MAX, multiplier: 1.0, maxDelayMs: PHP_INT_MAX, jitter: 0.0);
        self::assertSame(PHP_INT_MAX, $base->delayMilliseconds(1));
        self::assertSame(PHP_INT_MAX, $base->delayMilliseconds(10_000));
        $exact = new Backoff(baseDelayMs: 9_007_199_254_740_993, multiplier: 1.0, maxDelayMs: PHP_INT_MAX, jitter: 0.0);
        self::assertSame(9_007_199_254_740_993, $exact->delayMilliseconds(1));
        self::assertSame(9_007_199_254_740_993, $exact->delayMilliseconds(2));
        $growing = new Backoff(baseDelayMs: 100, maxDelayMs: PHP_INT_MAX, jitter: 0.0);
        self::assertSame(PHP_INT_MAX, $growing->delayMilliseconds(10_000));
    }

    #[Test]
    public function fullJitterAtTheIntegerMaximumStaysWithinTheCap(): void
    {
        $backoff = new Backoff(baseDelayMs: PHP_INT_MAX, maxDelayMs: PHP_INT_MAX, jitter: 1.0);
        $delay = $backoff->delayMilliseconds(2);
        self::assertGreaterThanOrEqual(0, $delay);
        self::assertLessThanOrEqual(PHP_INT_MAX, $delay);
    }

    #[Test]
    public function zeroBaseNeverProducesANonzeroDelayAfterExponentOverflow(): void
    {
        $backoff = new Backoff(baseDelayMs: 0, maxDelayMs: PHP_INT_MAX, jitter: 0.0);
        self::assertSame(0, $backoff->delayMilliseconds(10_000));
    }

    #[Test]
    public function theBoundariesAreAccepted(): void
    {
        $backoff = new Backoff(baseDelayMs: 0, multiplier: 1.0, maxDelayMs: 0, jitter: 1.0);

        self::assertSame(0, $backoff->delayMilliseconds(1));
        self::assertSame(100, new Backoff(baseDelayMs: 100, maxDelayMs: 100, jitter: 0.0)->delayMilliseconds(5));
    }
}
