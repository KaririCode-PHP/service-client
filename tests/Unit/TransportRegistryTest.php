<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Core\TransportRegistry;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\TestCase;

final class TransportRegistryTest extends TestCase
{
    public function testFindsRegisteredTransport(): void
    {
        $registry = new TransportRegistry();
        $transport = new class implements Transport {
            public function send(ServiceRequest $request): ServiceResponse
            {
                return new ServiceResponse(200, 'ok');
            }
            public function supports(string $protocol): bool
            {
                return $protocol === 'Http';
            }
        };

        $registry->registerTransport($transport);

        self::assertSame($transport, $registry->transport('Http'));
    }

    public function testThrowsOnMissingTransport(): void
    {
        $registry = new TransportRegistry();

        $this->expectException(ServiceClientException::class);
        $this->expectExceptionCode(6002);

        $registry->transport('Mqtt');
    }
}
