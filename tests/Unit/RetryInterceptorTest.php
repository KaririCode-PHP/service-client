<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Interceptor\RetryInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\TestCase;

final class RetryInterceptorTest extends TestCase
{
    public function testNoRetryOnSuccess(): void
    {
        $calls = 0;
        $interceptor = new RetryInterceptor(maxAttempts: 3, sleepFn: static fn () => null);

        $result = $interceptor->intercept(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static function () use (&$calls) {
                $calls++;
                return new ServiceResponse(200, 'ok');
            },
        );

        self::assertSame(1, $calls);
        self::assertSame(200, $result->statusCode);
    }

    public function testRetriesOn503(): void
    {
        $calls = 0;
        $interceptor = new RetryInterceptor(maxAttempts: 3, sleepFn: static fn () => null);

        $result = $interceptor->intercept(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static function () use (&$calls) {
                $calls++;
                return $calls < 3
                    ? new ServiceResponse(503, 'unavailable')
                    : new ServiceResponse(200, 'ok');
            },
        );

        self::assertSame(3, $calls);
        self::assertSame(200, $result->statusCode);
    }

    public function testNoRetryOnPostFor500(): void
    {
        $calls = 0;
        $interceptor = new RetryInterceptor(maxAttempts: 3, sleepFn: static fn () => null);

        $result = $interceptor->intercept(
            new ServiceRequest('svc', 'POST', Protocol::Http),
            static function () use (&$calls) {
                $calls++;
                return new ServiceResponse(500, 'error');
            },
        );

        // POST + 500 = not idempotent, no retry
        self::assertSame(1, $calls);
    }

    public function testRetriesOn429ForPostMethod(): void
    {
        $calls = 0;
        $interceptor = new RetryInterceptor(maxAttempts: 3, sleepFn: static fn () => null);

        $result = $interceptor->intercept(
            new ServiceRequest('svc', 'POST', Protocol::Http),
            static function () use (&$calls) {
                $calls++;
                return $calls < 2
                    ? new ServiceResponse(429, 'throttled')
                    : new ServiceResponse(200, 'ok');
            },
        );

        // 429 always retries regardless of method
        self::assertSame(2, $calls);
        self::assertSame(200, $result->statusCode);
    }
}
