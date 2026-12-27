<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Core\Interceptor\AuthInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\LoggingInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\TimeoutInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\TracingInterceptor;
use KaririCode\ServiceClient\Core\InterceptorPipeline;
use KaririCode\ServiceClient\Exception\CircuitOpenException;
use KaririCode\ServiceClient\Exception\ScCode;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Integration\RateLimiterBridge;
use KaririCode\ServiceClient\Integration\StreamCircuitBreakerBridge;
use KaririCode\ServiceClient\Tests\Unit\Double\FakeCircuitBreaker;
use KaririCode\ServiceClient\Tests\Unit\Double\FakeRateLimiter;
use KaririCode\ServiceClient\Tests\Unit\Double\Rejection;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StreamPoliciesTest extends TestCase
{
    private const string TRACE = '1234567890abcdef1234567890abcdef';

    /** @var list<array<string, mixed>> */
    private array $log = [];

    /** @param array<string, mixed> $context */
    private function record(string $message, array $context): void
    {
        $this->log[] = $context;
    }

    #[Test]
    public function admissionIsLazyAndChargedOncePerStream(): void
    {
        $limiter = new FakeRateLimiter(1);
        $breaker = new FakeCircuitBreaker();
        $pipeline = new InterceptorPipeline(streamInterceptors: [
            new LoggingInterceptor($this->record(...)),
            new RateLimiterBridge($limiter),
            AuthInterceptor::bearer('fixture'),
            new TimeoutInterceptor(2.5),
            new TracingInterceptor(static fn(): string => self::TRACE),
            new StreamCircuitBreakerBridge($breaker),
        ]);
        $request = ServiceRequest::sse('fixture', '/events');
        $events = $pipeline->executeStream($request, self::events(...));
        self::assertSame([], $limiter->attempts);
        self::assertSame([], $breaker->acquiredPermits);
        $events->rewind();
        self::assertCount(1, $breaker->acquiredPermits);
        self::assertSame([], $breaker->settledPermits);
        $responses = iterator_to_array($events);
        self::assertSame([3, 4], array_keys($responses));
        self::assertSame('completed', $this->log[0]['outcome']);
        self::assertSame(self::TRACE, $responses[3]->metadata['trace_id']);
        self::assertSame(self::TRACE, $responses[4]->metadata['trace_id']);
        self::assertSame(['service-client:fixture' => 1], $limiter->attempts);
        self::assertSame(1, $breaker->successes);
        self::assertSame([], $breaker->failures);
        self::assertOnePermitSettled($breaker);
        $denied = iterator_to_array($pipeline->executeStream($request, self::events(...)));
        self::assertCount(1, $denied);
        self::assertSame(429, $denied[0]->statusCode);
        self::assertSame('7', $denied[0]->headers['Retry-After']);
        self::assertSame(1, $breaker->successes);
        self::assertSame([], $breaker->failures);
        self::assertOnePermitSettled($breaker);
    }

    private static function assertOnePermitSettled(FakeCircuitBreaker $breaker): void
    {
        self::assertCount(1, $breaker->acquiredPermits);
        self::assertSame($breaker->acquiredPermits, $breaker->settledPermits);
    }

    /** @return \Generator<int, ServiceResponse> */
    private static function events(ServiceRequest $request): \Generator
    {
        self::assertSame('Bearer fixture', $request->header('Authorization'));
        self::assertSame(2.5, $request->timeoutSeconds);
        self::assertStringStartsWith('00-' . self::TRACE . '-', (string) $request->header('traceparent'));
        yield 3 => new ServiceResponse(200, 'one');
        yield 4 => new ServiceResponse(200, 'two');
    }

    #[Test]
    public function droppingTheLastReferenceClosesTheTrial(): void
    {
        $breaker = new FakeCircuitBreaker();
        $pipeline = new InterceptorPipeline(streamInterceptors: [
            new LoggingInterceptor($this->record(...)),
            new StreamCircuitBreakerBridge($breaker),
        ]);
        $events = $pipeline->executeStream(ServiceRequest::sse('fixture', '/events'), static function (): \Generator {
            yield new ServiceResponse(200, 'private');
        });
        $events->rewind();
        self::assertSame(0, $breaker->successes);
        self::assertCount(1, $breaker->acquiredPermits);
        self::assertSame([], $breaker->settledPermits);
        unset($events);
        self::assertCount(1, $breaker->failures);
        self::assertSame(0, $breaker->successes);
        self::assertOnePermitSettled($breaker);
        $error = $breaker->failures[0];
        self::assertInstanceOf(TransportException::class, $error);
        self::assertSame(ScCode::ChannelClosed, $error->errorCode);
        self::assertSame('cancelled', $this->log[0]['outcome']);
        self::assertSame(['service', 'outcome', 'duration_ms'], array_keys($this->log[0]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLateFailureIsNotReplayedOrMaskedByLogging(): void
    {
        $breaker = new FakeCircuitBreaker();
        $failure = TimeoutException::timeout('fixture', 1.0);
        $pipeline = new InterceptorPipeline(streamInterceptors: [
            new LoggingInterceptor(static function (): void {
                throw new \RuntimeException('logger failed');
            }),
            new TimeoutInterceptor(4.0),
            new StreamCircuitBreakerBridge($breaker),
        ]);
        $request = ServiceRequest::sse('fixture', '/events')->withTimeout(1.0);
        $events = $pipeline->executeStream($request, static function (ServiceRequest $current) use ($failure): \Generator {
            self::assertSame(1.0, $current->timeoutSeconds);
            yield new ServiceResponse(200, 'first');
            throw $failure;
        });

        try {
            iterator_to_array($events);
            self::fail('Timeout was lost.');
        } catch (TransportException $caught) {
            self::assertSame($failure, $caught);
        }

        self::assertSame([$failure], $breaker->failures);
        self::assertSame(0, $breaker->successes);
        self::assertOnePermitSettled($breaker);
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectionNeverOpensTheTransport(): void
    {
        $bridge = new StreamCircuitBreakerBridge(new FakeCircuitBreaker(new Rejection(7)));
        $this->expectException(CircuitOpenException::class);
        iterator_to_array($bridge->interceptStream(ServiceRequest::sse('fixture', '/events'), self::events(...)));
    }
}
