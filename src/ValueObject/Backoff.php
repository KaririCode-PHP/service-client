<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\ValueObject;

use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Exception\ConfigurationException;

// ── Value Object: Backoff ────────────────────────────────────────────
// Exponential delays with jitter, capped, for retries.
// ─────────────────────────────────────────────────────────────────────

/**
 * The waits between the attempts of RetryInterceptor: after the n-th
 * failed attempt the delay is `baseDelayMs × multiplier^(n−1)`, capped at
 * `maxDelayMs`, less a random share of up to `jitter` of it. A jitter of 1
 * is the "full jitter" of the AWS Architecture Blog (uniform in [0,
 * delay]); 0 waits the exact delay; the default 0.5 waits between half the
 * delay and all of it. The cap is never exceeded.
 *
 * Preconditions: baseDelayMs ≥ 0, finite multiplier ≥ 1, maxDelayMs ≥
 * baseDelayMs, finite 0 ≤ jitter ≤ 1; the constructor rejects anything else.
 *
 * Thread-safety: immutable; delayMilliseconds() draws from random_int().
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\ValueObject\Backoff;
 *
 * $backoff = new Backoff(baseDelayMs: 100, multiplier: 2.0, maxDelayMs: 500, jitter: 0.0);
 * assert($backoff->delayMilliseconds(1) === 100);
 * assert($backoff->delayMilliseconds(2) === 200);
 * assert($backoff->delayMilliseconds(4) === 500);
 * ```
 *
 * References: ADR-009; Brooker, "Exponential Backoff And Jitter", AWS
 * Architecture Blog (2015).
 *
 * @see https://aws.amazon.com/blogs/architecture/exponential-backoff-and-jitter/
 *
 * @api
 */
final readonly class Backoff
{
    /** @throws ConfigurationException When a setting is out of range */
    public function __construct(
        public int $baseDelayMs = 200,
        public float $multiplier = 2.0,
        public int $maxDelayMs = 10_000,
        public float $jitter = 0.5,
    ) {
        match (true) {
            $baseDelayMs < 0 => throw InvalidConfigurationException::backoffBaseDelayNegative(),
            !is_finite($multiplier) || $multiplier < 1.0 => throw InvalidConfigurationException::backoffMultiplierBelowOne(),
            $maxDelayMs < $baseDelayMs => throw InvalidConfigurationException::backoffMaximumBelowBase(),
            !is_finite($jitter) || $jitter < 0.0 || $jitter > 1.0 => throw InvalidConfigurationException::backoffJitterOutOfRange(),
            default => null,
        };
    }

    /** Milliseconds to wait after $failedAttempts failed attempts (1 after the first). */
    public function delayMilliseconds(int $failedAttempts): int
    {
        $delay = $this->baseDelayMs === 0 || $failedAttempts <= 1 || $this->multiplier === 1.0
            ? $this->baseDelayMs
            : self::clampToCap((float) $this->baseDelayMs * $this->multiplier ** (float) ($failedAttempts - 1), $this->maxDelayMs);
        $spread = self::clampToCap(floor((float) $delay * $this->jitter), $delay);

        return $spread === 0 ? $delay : $delay - random_int(0, $spread);
    }

    /** Saturate before integer conversion, including an overflowing float and PHP_INT_MAX. */
    private static function clampToCap(float $value, int $cap): int
    {
        return $value >= (float) $cap ? $cap : (int) $value;
    }
}
