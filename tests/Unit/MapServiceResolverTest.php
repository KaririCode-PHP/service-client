<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Core\MapServiceResolver;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use PHPUnit\Framework\TestCase;

final class MapServiceResolverTest extends TestCase
{
    public function testResolvesRegisteredService(): void
    {
        $resolver = new MapServiceResolver();
        $endpoint = new ServiceEndpoint('api.example.com', 443, Protocol::Http);

        $resolver->register('payments', $endpoint);

        self::assertSame($endpoint, $resolver->resolve('payments'));
    }

    public function testHasReturnsFalseForMissing(): void
    {
        $resolver = new MapServiceResolver();

        self::assertFalse($resolver->has('nonexistent'));
    }

    public function testThrowsOnMissingService(): void
    {
        $resolver = new MapServiceResolver();

        $this->expectException(ServiceClientException::class);
        $this->expectExceptionCode(6001);

        $resolver->resolve('nonexistent');
    }
}
