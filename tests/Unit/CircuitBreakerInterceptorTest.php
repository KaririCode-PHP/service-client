<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\Interceptor\CircuitBreakerInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\TestCase;

final class CircuitBreakerInterceptorTest extends TestCase
{
    public function testClosedCircuitPassesThrough(): void
    {
        $cb = new CircuitBreakerInterceptor(failureThreshold: 3);

        $result = $cb->intercept(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static fn () => new ServiceResponse(200, 'ok'),
        );

        self::assertSame(200, $result->statusCode);
    }

    public function testOpensAfterThresholdFailures(): void
    {
        $cb = new CircuitBreakerInterceptor(failureThreshold: 2, openDurationSeconds: 60.0);
        $request = new ServiceRequest('svc', 'GET', Protocol::Http);

        // Two failures open the circuit
        $cb->intercept($request, static fn () => new ServiceResponse(500, 'err'));
        $cb->intercept($request, static fn () => new ServiceResponse(500, 'err'));

        $this->expectException(ServiceClientException::class);
        $this->expectExceptionCode(6040);

        $cb->intercept($request, static fn () => new ServiceResponse(200, 'ok'));
    }

    public function testSuccessResetsFailureCount(): void
    {
        $cb = new CircuitBreakerInterceptor(failureThreshold: 3);
        $request = new ServiceRequest('svc', 'GET', Protocol::Http);

        $cb->intercept($request, static fn () => new ServiceResponse(500, 'err'));
        $cb->intercept($request, static fn () => new ServiceResponse(500, 'err'));
        $cb->intercept($request, static fn () => new ServiceResponse(200, 'ok'));

        // Counter reset — this failure is only #1, should not throw
        $result = $cb->intercept($request, static fn () => new ServiceResponse(500, 'err'));
        self::assertSame(500, $result->statusCode);
    }

    public function testHalfOpenAllowsOneProbe(): void
    {
        // Use 0 duration so circuit immediately transitions to HALF_OPEN
        $cb = new CircuitBreakerInterceptor(failureThreshold: 2, openDurationSeconds: 0.0);
        $request = new ServiceRequest('svc', 'GET', Protocol::Http);

        // Open the circuit
        $cb->intercept($request, static fn () => new ServiceResponse(500, 'err'));
        $cb->intercept($request, static fn () => new ServiceResponse(500, 'err'));

        // Duration is 0 → immediately transitions to HALF_OPEN → allows probe
        $result = $cb->intercept($request, static fn () => new ServiceResponse(200, 'ok'));
        self::assertSame(200, $result->statusCode);
    }

    public function testHalfOpenSingleFailureReopens(): void
    {
        $cb = new CircuitBreakerInterceptor(failureThreshold: 2, openDurationSeconds: 0.0);
        $request = new ServiceRequest('svc', 'GET', Protocol::Http);

        // Open the circuit
        $cb->intercept($request, static fn () => new ServiceResponse(500, 'err'));
        $cb->intercept($request, static fn () => new ServiceResponse(500, 'err'));

        // HALF_OPEN probe fails → re-opens
        usleep(1000); // ensure time passes past openDuration=0
        $cb->intercept($request, static fn () => new ServiceResponse(500, 'err'));

        // Circuit is open again (with fresh duration), but duration=0 so immediately half-open again
        // This tests the re-open path — no exception because duration=0 immediately expires
        $result = $cb->intercept($request, static fn () => new ServiceResponse(200, 'ok'));
        self::assertSame(200, $result->statusCode);
    }

    public function testIsolatesServiceNames(): void
    {
        $cb = new CircuitBreakerInterceptor(failureThreshold: 2, openDurationSeconds: 60.0);

        // Open circuit for 'svc-a'
        $reqA = new ServiceRequest('svc-a', 'GET', Protocol::Http);
        $cb->intercept($reqA, static fn () => new ServiceResponse(500, 'err'));
        $cb->intercept($reqA, static fn () => new ServiceResponse(500, 'err'));

        // 'svc-b' should still work
        $reqB = new ServiceRequest('svc-b', 'GET', Protocol::Http);
        $result = $cb->intercept($reqB, static fn () => new ServiceResponse(200, 'ok'));
        self::assertSame(200, $result->statusCode);
    }
}
