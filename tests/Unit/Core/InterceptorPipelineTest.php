<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core;

use Closure;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\Core\InterceptorPipeline;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InterceptorPipelineTest extends TestCase
{
    /** @var list<string> */
    private array $trace = [];

    #[Test]
    public function anEmptyPipelineCallsTheTransport(): void
    {
        $response = new InterceptorPipeline()->execute(ServiceRequest::http('svc', 'GET', '/'), static fn(): ServiceResponse => new ServiceResponse(statusCode: 204, body: null));

        self::assertSame(204, $response->statusCode);
    }

    #[Test]
    public function interceptorsRunInTheOrderTheyWereAdded(): void
    {
        $pipeline = new InterceptorPipeline()->addInterceptor($this->tracing('a'))->addInterceptor($this->tracing('b'))->addInterceptor($this->tracing('c'));

        $response = $pipeline->execute(ServiceRequest::http('svc', 'GET', '/'), function (ServiceRequest $request): ServiceResponse {
            $this->trace[] = 'transport:' . ($request->header('X-Path') ?? '');

            return new ServiceResponse(statusCode: 200, body: null);
        });

        self::assertSame(['a:in', 'b:in', 'c:in', 'transport:abc', 'c:out', 'b:out', 'a:out'], $this->trace);
        self::assertSame('cba', $response->header('X-Back'));
    }

    #[Test]
    public function anInterceptorCanShortCircuit(): void
    {
        $pipeline = new InterceptorPipeline()->addInterceptor(new class implements Interceptor {
            #[\Override]
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                return new ServiceResponse(statusCode: 418, body: 'short');
            }
        });

        $response = $pipeline->execute(ServiceRequest::http('svc', 'GET', '/'), static fn(): ServiceResponse => throw new \LogicException('the transport must not run'));

        self::assertSame(418, $response->statusCode);
    }

    #[Test]
    public function addingReturnsANewPipeline(): void
    {
        $empty = new InterceptorPipeline();
        $one = $empty->addInterceptor($this->tracing('a'));
        $streaming = $empty->addStreamInterceptor($this->streamTracing('s'));

        $empty->execute(ServiceRequest::http('svc', 'GET', '/'), static fn(): ServiceResponse => new ServiceResponse(statusCode: 200, body: null));
        self::assertSame([], $this->trace);

        $one->execute(ServiceRequest::http('svc', 'GET', '/'), static fn(): ServiceResponse => new ServiceResponse(statusCode: 200, body: null));
        self::assertSame(['a:in', 'a:out'], $this->trace);

        $this->trace = [];
        $streaming->execute(ServiceRequest::http('svc', 'GET', '/'), static fn(): ServiceResponse => new ServiceResponse(statusCode: 200, body: null));
        self::assertSame([], $this->trace, 'stream interceptors do not wrap unary calls');
    }

    #[Test]
    public function streamInterceptorsWrapTheStreamInOrder(): void
    {
        $pipeline = new InterceptorPipeline()
            ->addInterceptor($this->tracing('unary'))
            ->addStreamInterceptor($this->streamTracing('a'))
            ->addStreamInterceptor($this->streamTracing('b'));

        $stream = $pipeline->executeStream(ServiceRequest::sse('svc', '/'), static function (ServiceRequest $request): \Generator {
            yield new ServiceResponse(statusCode: 200, body: 'one:' . ($request->header('X-Path') ?? ''));
            yield new ServiceResponse(statusCode: 200, body: 'two');
        });

        $bodies = array_map(static fn(ServiceResponse $event): mixed => $event->body, iterator_to_array($stream, false));

        self::assertSame(['a(b(one:ab))', 'a(b(two))'], $bodies, 'the first interceptor added wraps the others');
        self::assertNotContains('unary:in', $this->trace);
    }

    #[Test]
    public function aStreamWithoutInterceptorsIsTheTransportsStream(): void
    {
        $stream = new InterceptorPipeline()->executeStream(ServiceRequest::sse('svc', '/'), static function (): \Generator {
            yield new ServiceResponse(statusCode: 200, body: 'only');
        });

        self::assertSame('only', $stream->current()->body);
    }

    private function tracing(string $name): Interceptor
    {
        return new readonly class ($name, $this->record(...)) implements Interceptor {
            /** @param Closure(string): void $record */
            public function __construct(private string $name, private Closure $record) {}

            #[\Override]
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                ($this->record)($this->name . ':in');
                $response = $next($request->withHeaders(['X-Path' => ($request->header('X-Path') ?? '') . $this->name]));
                ($this->record)($this->name . ':out');

                return new ServiceResponse(statusCode: $response->statusCode, body: $response->body, headers: ['X-Back' => ($response->header('X-Back') ?? '') . $this->name]);
            }
        };
    }

    private function streamTracing(string $name): StreamInterceptor
    {
        return new readonly class ($name) implements StreamInterceptor {
            public function __construct(private string $name) {}

            #[\Override]
            public function interceptStream(ServiceRequest $request, callable $next): \Generator
            {
                foreach ($next($request->withHeaders(['X-Path' => ($request->header('X-Path') ?? '') . $this->name])) as $event) {
                    yield new ServiceResponse(statusCode: $event->statusCode, body: $this->name . '(' . (is_string($event->body) ? $event->body : '') . ')');
                }
            }
        };
    }

    private function record(string $step): void
    {
        $this->trace[] = $step;
    }
}
