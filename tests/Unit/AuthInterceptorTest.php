<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Interceptor\AuthInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\TestCase;

final class AuthInterceptorTest extends TestCase
{
    public function testBearerTokenInjection(): void
    {
        $auth = AuthInterceptor::bearer('my-token');
        $capturedHeaders = [];

        $auth->intercept(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static function (ServiceRequest $req) use (&$capturedHeaders) {
                $capturedHeaders = $req->headers;
                return new ServiceResponse(200, 'ok');
            },
        );

        self::assertSame('Bearer my-token', $capturedHeaders['Authorization']);
    }

    public function testApiKeyInjection(): void
    {
        $auth = AuthInterceptor::apiKey('secret-key', 'X-Custom-Key');
        $capturedHeaders = [];

        $auth->intercept(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static function (ServiceRequest $req) use (&$capturedHeaders) {
                $capturedHeaders = $req->headers;
                return new ServiceResponse(200, 'ok');
            },
        );

        self::assertSame('secret-key', $capturedHeaders['X-Custom-Key']);
    }

    public function testBasicAuthInjection(): void
    {
        $auth = AuthInterceptor::basic('user', 'pass');
        $capturedHeaders = [];

        $auth->intercept(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static function (ServiceRequest $req) use (&$capturedHeaders) {
                $capturedHeaders = $req->headers;
                return new ServiceResponse(200, 'ok');
            },
        );

        self::assertSame('Basic ' . base64_encode('user:pass'), $capturedHeaders['Authorization']);
    }

    public function testDynamicBearerToken(): void
    {
        $callCount = 0;
        $auth = AuthInterceptor::bearer(static function () use (&$callCount) {
            $callCount++;
            return 'token-' . $callCount;
        });

        $getToken = static function (ServiceRequest $req) {
            return new ServiceResponse(200, $req->headers['Authorization'] ?? '');
        };

        $r1 = $auth->intercept(new ServiceRequest('svc', 'GET', Protocol::Http), $getToken);
        $r2 = $auth->intercept(new ServiceRequest('svc', 'GET', Protocol::Http), $getToken);

        self::assertSame('Bearer token-1', $r1->body);
        self::assertSame('Bearer token-2', $r2->body);
    }
}
