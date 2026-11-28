<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Exception\ServiceClientException;
use PHPUnit\Framework\TestCase;

final class ExceptionTest extends TestCase
{
    public function testServiceNotFound(): void
    {
        $e = ServiceClientException::serviceNotFound('payments');
        self::assertSame(6001, $e->getCode());
        self::assertStringContainsString('payments', $e->getMessage());
    }

    public function testTransportNotFound(): void
    {
        $e = ServiceClientException::transportNotFound('mqtt');
        self::assertSame(6002, $e->getCode());
    }

    public function testConnectionFailed(): void
    {
        $e = ServiceClientException::connectionFailed('svc', 'timeout');
        self::assertSame(6010, $e->getCode());
    }

    public function testTimeout(): void
    {
        $e = ServiceClientException::timeout('svc', 30.0);
        self::assertSame(6011, $e->getCode());
    }

    public function testCircuitOpen(): void
    {
        $e = ServiceClientException::circuitOpen('payments');
        self::assertSame(6040, $e->getCode());
    }

    public function testExhaustedRetries(): void
    {
        $e = ServiceClientException::exhaustedRetries('svc', 3);
        self::assertSame(6050, $e->getCode());
    }

    public function testChannelClosed(): void
    {
        $e = ServiceClientException::channelClosed('ws-svc');
        self::assertSame(6060, $e->getCode());
    }

    public function testInvalidConfiguration(): void
    {
        $e = ServiceClientException::invalidConfiguration('missing host');
        self::assertSame(6090, $e->getCode());
    }
}
