<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Interceptor\TimeoutInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\TestCase;

final class TimeoutInterceptorTest extends TestCase
{
    public function testInjectsDefaultTimeoutWhenMissing(): void
    {
        $timeout = new TimeoutInterceptor(defaultTimeoutSeconds: 15.0);
        $capturedTimeout = null;

        $timeout->intercept(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static function (ServiceRequest $req) use (&$capturedTimeout) {
                $capturedTimeout = $req->timeoutSeconds;
                return new ServiceResponse(200, 'ok');
            },
        );

        self::assertSame(15.0, $capturedTimeout);
    }

    public function testPreservesExistingTimeout(): void
    {
        $timeout = new TimeoutInterceptor(defaultTimeoutSeconds: 15.0);
        $capturedTimeout = null;

        $request = (new ServiceRequest('svc', 'GET', Protocol::Http))->withTimeout(5.0);

        $timeout->intercept(
            $request,
            static function (ServiceRequest $req) use (&$capturedTimeout) {
                $capturedTimeout = $req->timeoutSeconds;
                return new ServiceResponse(200, 'ok');
            },
        );

        self::assertSame(5.0, $capturedTimeout);
    }
}
