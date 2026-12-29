<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Interceptor;

use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\Exception\ExceptionCode;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\ScCode;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Core\Interceptor\LoggingInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\RateLimitInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\TimeoutInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\TracingInterceptor;
use KaririCode\ServiceClient\Tests\Unit\Double\FakeClock;
use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SmallInterceptorsTest extends TestCase
{
    // ── Timeout ──────────────────────────────────────────────────────────

    #[Test]
    public function timeoutGivesTheDefaultToARequestWithoutOne(): void
    {
        $transport = new RecordingTransport();
        $timeout = new TimeoutInterceptor(5.0);

        $timeout->intercept($this->request(), $transport->send(...));
        $timeout->intercept($this->request()->withTimeout(1.5), $transport->send(...));
        new TimeoutInterceptor()->intercept($this->request(), $transport->send(...));

        self::assertSame([5.0, 1.5, 30.0], array_map(static fn(ServiceRequest $sent): ?float => $sent->timeoutSeconds, $transport->requests));
    }

    #[Test]
    public function timeoutMustBePositive(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Invalid TimeoutInterceptor configuration: the default timeout must be finite and greater than zero.');

        new TimeoutInterceptor(0.0);
    }

    // ── Tracing ──────────────────────────────────────────────────────────

    #[Test]
    public function tracingSendsATraceparentAndReportsTheTraceId(): void
    {
        $transport = new RecordingTransport();

        $response = new TracingInterceptor(static fn(): string => '4bf92f3577b34da6a3ce929d0e0e4736')->intercept($this->request(), $transport->send(...));

        $sent = $transport->last();
        self::assertMatchesRegularExpression('/\A00-4bf92f3577b34da6a3ce929d0e0e4736-[0-9a-f]{16}-01\z/', $sent->header('traceparent') ?? '');
        self::assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $sent->metadata['_trace_id']);
        self::assertSame(substr($sent->header('traceparent') ?? '', 36, 16), $sent->metadata['_span_id']);
        self::assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $response->metadata['trace_id']);
    }

    #[Test]
    public function tracingStartsANewTraceWithoutAValidId(): void
    {
        $providers = [null, static fn(): ?string => null, static fn(): string => 'not-hex', static fn(): string => str_repeat('0', 32), static fn(): string => strtoupper('4bf92f3577b34da6a3ce929d0e0e4736'), static fn(): int => 7];
        $ids = [];

        foreach ($providers as $provider) {
            $transport = new RecordingTransport();
            new TracingInterceptor($provider)->intercept($this->request(), $transport->send(...));
            $id = $transport->last()->metadata['_trace_id'];
            self::assertIsString($id);
            self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $id);
            self::assertNotSame(str_repeat('0', 32), $id);
            $ids[] = $id;
        }

        self::assertCount(count($ids), array_unique($ids), 'each call without an id starts its own trace');
    }

    #[Test]
    public function eachCallGetsItsOwnSpan(): void
    {
        $transport = new RecordingTransport();
        $tracing = TracingInterceptor::w3c();

        $tracing->intercept($this->request(), $transport->send(...));
        $tracing->intercept($this->request(), $transport->send(...));

        self::assertNotSame($transport->requests[0]->metadata['_span_id'], $transport->requests[1]->metadata['_span_id']);
    }

    // ── Logging ──────────────────────────────────────────────────────────

    #[Test]
    public function loggingMeasuresTheCallInMilliseconds(): void
    {
        $entries = [];
        $logging = new LoggingInterceptor(static function (string $message, array $context) use (&$entries): void {
            $entries[] = $context;
        });

        $logging->intercept($this->request(), static function (): ServiceResponse {
            usleep(20_000);

            return new ServiceResponse(statusCode: 200, body: null);
        });

        $duration = $entries[0]['duration_ms'];
        self::assertIsFloat($duration);
        self::assertGreaterThanOrEqual(19.0, $duration);
        self::assertLessThan(1_000.0, $duration);
        self::assertSame(round($duration, 2), $duration);
    }

    #[Test]
    public function loggingRecordsACompletedCall(): void
    {
        $entries = [];
        $logging = new LoggingInterceptor(static function (string $message, array $context) use (&$entries): void {
            $entries[] = [$message, $context];
        });

        $logging->intercept($this->request(), RecordingTransport::answering(201)->send(...));

        self::assertCount(1, $entries);
        [$message, $context] = $entries[0];
        self::assertSame('ServiceClient call completed', $message);
        self::assertSame('payments', $context['service']);
        self::assertSame('POST', $context['method']);
        self::assertSame('Http', $context['protocol']);
        self::assertSame(201, $context['status']);
        self::assertIsFloat($context['duration_ms']);
        self::assertArrayNotHasKey('error', $context);
    }

    #[Test]
    public function loggingRecordsAFailedCallAndRethrows(): void
    {
        $entries = [];
        $failure = TimeoutException::timeout('payments', 1.0);
        $logging = new LoggingInterceptor(static function (string $message, array $context) use (&$entries): void {
            $entries[] = [$message, $context];
        });

        try {
            $logging->intercept($this->request(), new RecordingTransport($failure)->send(...));
            self::fail('the failure must surface');
        } catch (TransportException $exception) {
            self::assertSame($failure, $exception);
        }

        [$message, $context] = $entries[0];
        self::assertSame('ServiceClient call failed', $message);
        self::assertSame('SC_6411', $context['error']);
        self::assertSame('payments', $context['service']);
        self::assertArrayNotHasKey('status', $context);
        self::assertIsFloat($context['duration_ms']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function unaryFailureDiagnosticsNeverIncludeForeignExceptionText(): void
    {
        $this->assertFailureDiagnosticIsSafe(new \RuntimeException('synthetic private failure material', 6411), 'external_failure');
    }

    #[Test]
    #[Group('fail-closed')]
    public function unaryFailureDiagnosticsNeverIncludeComponentExceptionText(): void
    {
        $this->assertFailureDiagnosticIsSafe(TimeoutException::timeout('synthetic private failure material', 1.0), 'SC_6411');
    }

    #[Test]
    #[Group('fail-closed')]
    public function unaryDiagnosticsDoNotInventServiceCodesForOtherCodeBlocks(): void
    {
        $this->assertFailureDiagnosticIsSafe(new class (ExceptionCode::InvalidPrefix, 'synthetic private failure material') extends \KaririCode\Exception\RuntimeException implements TransportException {}, 'external_failure');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLoggerFailureCannotReplaceTheOriginalUnaryFailure(): void
    {
        $failure = TimeoutException::timeout('payments', 1.0);
        $logging = new LoggingInterceptor(static function (): void {
            throw new \RuntimeException('logger unavailable');
        });
        try {
            $logging->intercept($this->request(), new RecordingTransport($failure)->send(...));
            self::fail('the upstream failure must surface');
        } catch (\Throwable $caught) {
            self::assertSame($failure, $caught);
        }
    }

    #[Test]
    public function aLoggerFailureCannotTurnASuccessfulUnaryDispatchIntoAnError(): void
    {
        $logging = new LoggingInterceptor(static function (): void {
            throw new \RuntimeException('logger unavailable');
        });
        $response = new ServiceResponse(statusCode: 201, body: null);
        $transport = new RecordingTransport($response);

        self::assertSame($response, $logging->intercept($this->request(), $transport->send(...)));
        self::assertCount(1, $transport->requests);
    }

    private function assertFailureDiagnosticIsSafe(\Throwable $failure, string $expected): void
    {
        $entries = [];
        $logging = new LoggingInterceptor(static function (string $message, array $context) use (&$entries): void {
            $entries[] = [$message, $context];
        });
        try {
            $logging->intercept($this->request(), new RecordingTransport($failure)->send(...));
            self::fail('the upstream failure must surface');
        } catch (\Throwable $caught) {
            self::assertSame($failure, $caught);
        }
        self::assertCount(1, $entries);
        self::assertSame($expected, $entries[0][1]['error']);
        self::assertStringNotContainsString('synthetic private failure material', json_encode($entries, JSON_THROW_ON_ERROR));
    }

    // ── Rate limit ───────────────────────────────────────────────────────

    #[Test]
    public function theBucketAdmitsItsCapacityAtOnceThenWaits(): void
    {
        $clock = new FakeClock();
        $limit = new RateLimitInterceptor(maxTokens: 3.0, refillRate: 2.0, clock: $clock->reader(), sleep: $clock->sleeper());
        $transport = new RecordingTransport();

        for ($i = 0; $i < 3; ++$i) {
            $limit->intercept($this->request(), $transport->send(...));
        }

        self::assertSame([], $clock->sleeps);

        $limit->intercept($this->request(), $transport->send(...));
        self::assertSame([500_000], $clock->sleeps, 'a token is due after half a second');
        self::assertCount(4, $transport->requests);
    }

    #[Test]
    public function aFractionalWaitRoundsUp(): void
    {
        $clock = new FakeClock();
        $limit = new RateLimitInterceptor(maxTokens: 1.0, refillRate: 3.0, clock: $clock->reader(), sleep: $clock->sleeper());

        $limit->intercept($this->request(), new RecordingTransport()->send(...));
        $limit->intercept($this->request(), new RecordingTransport()->send(...));

        self::assertSame([333_334], $clock->sleeps);
    }

    #[Test]
    public function theDefaultClockCountsSeconds(): void
    {
        $sleeps = [];
        $limit = new RateLimitInterceptor(maxTokens: 1.0, refillRate: 1.0, sleep: static function (int $microseconds) use (&$sleeps): void {
            $sleeps[] = $microseconds;
        });

        $limit->intercept($this->request(), new RecordingTransport()->send(...));
        $limit->intercept($this->request(), new RecordingTransport()->send(...));

        self::assertCount(1, $sleeps);
        self::assertGreaterThan(900_000, $sleeps[0]);
        self::assertLessThanOrEqual(1_000_000, $sleeps[0]);
    }

    #[Test]
    public function theDefaultSleeperWaits(): void
    {
        $limit = new RateLimitInterceptor(maxTokens: 1.0, refillRate: 50.0);
        $start = hrtime(true);

        $limit->intercept($this->request(), new RecordingTransport()->send(...));
        $limit->intercept($this->request(), new RecordingTransport()->send(...));

        self::assertGreaterThanOrEqual(15.0, (hrtime(true) - $start) / 1_000_000);
    }

    #[Test]
    public function theBucketRefillsWithTime(): void
    {
        $clock = new FakeClock();
        $limit = new RateLimitInterceptor(maxTokens: 2.0, refillRate: 1.0, clock: $clock->reader(), sleep: $clock->sleeper());
        $transport = new RecordingTransport();
        $limit->intercept($this->request(), $transport->send(...));
        $limit->intercept($this->request(), $transport->send(...));

        $clock->advance(1.5);
        $limit->intercept($this->request(), $transport->send(...));
        self::assertSame([], $clock->sleeps);

        $limit->intercept($this->request(), $transport->send(...));
        self::assertSame([500_000], $clock->sleeps);
    }

    #[Test]
    public function theBucketNeverHoldsMoreThanItsCapacity(): void
    {
        $clock = new FakeClock();
        $limit = new RateLimitInterceptor(maxTokens: 1.0, refillRate: 1.0, clock: $clock->reader(), sleep: $clock->sleeper());
        $clock->advance(3600.0);

        $limit->intercept($this->request(), new RecordingTransport()->send(...));
        $limit->intercept($this->request(), new RecordingTransport()->send(...));

        self::assertSame([1_000_000], $clock->sleeps);
    }

    #[Test]
    public function theDefaultBucketDoesNotWaitForItsFirstCalls(): void
    {
        $limit = new RateLimitInterceptor(maxTokens: 2.0, refillRate: 1000.0);
        $start = hrtime(true);

        for ($i = 0; $i < 3; ++$i) {
            $limit->intercept($this->request(), new RecordingTransport()->send(...));
        }

        self::assertLessThan(500.0, (hrtime(true) - $start) / 1_000_000);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theBucketRejectsACapacityBelowOneOrARateThatIsNotPositive(): void
    {
        foreach ([[0.5, 1.0], [1.0, 0.0], [NAN, 1.0], [1.0, NAN]] as [$capacity, $rate]) {
            try {
                new RateLimitInterceptor(maxTokens: $capacity, refillRate: $rate);
                self::fail('the settings must be rejected');
            } catch (ConfigurationException $exception) {
                self::assertStringContainsString('Invalid RateLimitInterceptor configuration', $exception->getMessage());
            }
        }
    }

    private function request(): ServiceRequest
    {
        return new ServiceRequest(service: 'payments', method: 'POST', protocol: Protocol::Http);
    }
}
