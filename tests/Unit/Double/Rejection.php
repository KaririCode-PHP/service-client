<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Double;

use KaririCode\Contract\Resilience\CallNotPermittedException;

/** The rejection a circuit breaker of another package throws. */
final class Rejection extends \RuntimeException implements CallNotPermittedException
{
    public function __construct(public readonly ?int $retryAfterSeconds)
    {
        parent::__construct('circuit open');
    }
}
