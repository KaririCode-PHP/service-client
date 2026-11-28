<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\Interceptor\LoggingInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\TestCase;

final class LoggingInterceptorTest extends TestCase
{
    public function testLogsSuccessfulCall(): void
    {
        $logged = [];
        $logger = new LoggingInterceptor(static function (string $msg, array $ctx) use (&$logged) {
            $logged[] = ['msg' => $msg, 'ctx' => $ctx];
        });

        $logger->intercept(
            new ServiceRequest('payments', 'POST', Protocol::Http),
            static fn () => new ServiceResponse(200, 'ok'),
        );

        self::assertCount(1, $logged);
        self::assertSame('ServiceClient call completed', $logged[0]['msg']);
        self::assertSame('payments', $logged[0]['ctx']['service']);
        self::assertSame(200, $logged[0]['ctx']['status']);
        self::assertArrayHasKey('duration_ms', $logged[0]['ctx']);
    }

    public function testLogsFailedCall(): void
    {
        $logged = [];
        $logger = new LoggingInterceptor(static function (string $msg, array $ctx) use (&$logged) {
            $logged[] = ['msg' => $msg, 'ctx' => $ctx];
        });

        try {
            $logger->intercept(
                new ServiceRequest('payments', 'POST', Protocol::Http),
                static function () {
                    throw ServiceClientException::connectionFailed('payments', 'refused');
                },
            );
        } catch (ServiceClientException) {
            // expected
        }

        self::assertCount(1, $logged);
        self::assertSame('ServiceClient call failed', $logged[0]['msg']);
        self::assertArrayHasKey('error', $logged[0]['ctx']);
    }
}
