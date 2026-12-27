<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Core\Interceptor\TimeoutInterceptor;
use KaririCode\ServiceClient\Core\ServiceConfiguration;
use KaririCode\ServiceClient\Core\Transport\HttpTransport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
final class FiniteIdleTimeoutTest extends TestCase
{
    /** @return iterable<array{float}> */
    public static function nonFiniteValues(): iterable
    {
        yield [NAN];
        yield [INF];
        yield [-INF];
    }

    #[Test]
    #[DataProvider('nonFiniteValues')]
    public function rejectsNonFiniteRequestIdleTimeout(float $value): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(6490);
        ServiceRequest::ssePost('provider', '/', [])->withTimeout($value);
    }

    #[Test]
    #[DataProvider('nonFiniteValues')]
    public function rejectsNonFiniteServiceIdleTimeout(float $value): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(6490);
        new ServiceConfiguration(endpoint: new ServiceEndpoint(host: 'svc.internal', port: 443, protocol: Protocol::Http), defaultTimeoutSeconds: $value);
    }

    #[Test]
    #[DataProvider('nonFiniteValues')]
    public function rejectsNonFiniteInterceptorIdleTimeout(float $value): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(6490);
        new TimeoutInterceptor($value);
    }

    #[Test]
    #[DataProvider('nonFiniteValues')]
    public function rejectsNonFiniteTransportIdleTimeout(float $value): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(6490);
        new HttpTransport(defaultTimeoutSeconds: $value);
    }
}
