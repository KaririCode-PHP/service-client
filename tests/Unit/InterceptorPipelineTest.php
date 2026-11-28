<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Core\InterceptorPipeline;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\TestCase;

final class InterceptorPipelineTest extends TestCase
{
    public function testEmptyPipelineCallsTransportDirectly(): void
    {
        $pipeline = new InterceptorPipeline();
        $request = new ServiceRequest('svc', 'GET', Protocol::Http);
        $expected = new ServiceResponse(200, 'ok');

        $result = $pipeline->execute($request, static fn () => $expected);

        self::assertSame(200, $result->statusCode);
    }

    public function testInterceptorsExecuteLeftToRight(): void
    {
        $order = [];

        $first = new class ($order) implements Interceptor {
            public function __construct(private array &$order) {}
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                $this->order[] = 'first-before';
                $response = $next($request);
                $this->order[] = 'first-after';
                return $response;
            }
        };

        $second = new class ($order) implements Interceptor {
            public function __construct(private array &$order) {}
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                $this->order[] = 'second-before';
                $response = $next($request);
                $this->order[] = 'second-after';
                return $response;
            }
        };

        $pipeline = (new InterceptorPipeline())
            ->addInterceptor($first)
            ->addInterceptor($second);

        $pipeline->execute(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static fn () => new ServiceResponse(200, 'ok'),
        );

        self::assertSame(
            ['first-before', 'second-before', 'second-after', 'first-after'],
            $order,
        );
    }

    public function testInterceptorCanShortCircuit(): void
    {
        $blocker = new class implements Interceptor {
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                return new ServiceResponse(403, 'blocked');
            }
        };

        $pipeline = (new InterceptorPipeline())->addInterceptor($blocker);
        $transportCalled = false;

        $result = $pipeline->execute(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static function () use (&$transportCalled) {
                $transportCalled = true;
                return new ServiceResponse(200, 'ok');
            },
        );

        self::assertSame(403, $result->statusCode);
        self::assertFalse($transportCalled);
    }

    public function testPipelineIsImmutable(): void
    {
        $original = new InterceptorPipeline();
        $interceptor = new class implements Interceptor {
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                return new ServiceResponse(999, 'intercepted');
            }
        };

        $modified = $original->addInterceptor($interceptor);

        // Original should pass through
        $result = $original->execute(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static fn () => new ServiceResponse(200, 'ok'),
        );
        self::assertSame(200, $result->statusCode);

        // Modified should intercept
        $result = $modified->execute(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static fn () => new ServiceResponse(200, 'ok'),
        );
        self::assertSame(999, $result->statusCode);
    }
}
