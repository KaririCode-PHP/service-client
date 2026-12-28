<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Integration;

use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\CircuitOpenException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Exception\UpstreamErrorException;
use KaririCode\ServiceClient\Integration\CircuitBreakerBridge;
use KaririCode\ServiceClient\Integration\ObservabilityBridge;
use KaririCode\ServiceClient\Integration\RateLimiterBridge;
use KaririCode\ServiceClient\Tests\Unit\Double\FakeCircuitBreaker;
use KaririCode\ServiceClient\Tests\Unit\Double\FakeRateLimiter;
use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
use KaririCode\ServiceClient\Tests\Unit\Double\Rejection;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BridgesTest extends TestCase
{
    // ── Circuit breaker ──────────────────────────────────────────────────

    #[Test]
    public function aSuccessfulCallRunsInsideTheBreaker(): void
    {
        $breaker = new FakeCircuitBreaker();

        $response = new CircuitBreakerBridge($breaker)->intercept($this->request(), RecordingTransport::answering(200, 'ok')->send(...));

        self::assertSame('ok', $response->body);
        self::assertSame(1, $breaker->successes);
        self::assertSame([], $breaker->failures);
    }

    #[Test]
    public function aServerErrorCountsAsAFailureAndStillReturns(): void
    {
        $breaker = new FakeCircuitBreaker();

        $response = new CircuitBreakerBridge($breaker)->intercept($this->request(), RecordingTransport::answering(503, 'down')->send(...));

        self::assertSame(503, $response->statusCode);
        self::assertSame('down', $response->body);
        self::assertCount(1, $breaker->failures);
        self::assertInstanceOf(UpstreamErrorException::class, $breaker->failures[0]);
        self::assertSame(0, $breaker->successes);
    }

    #[Test]
    public function aClientErrorIsASuccessForTheBreaker(): void
    {
        $breaker = new FakeCircuitBreaker();

        new CircuitBreakerBridge($breaker)->intercept($this->request(), RecordingTransport::answering(404)->send(...));

        self::assertSame(1, $breaker->successes);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRejectionBecomesCircuitOpenForTheService(): void
    {
        $rejection = new Rejection(retryAfterSeconds: 17);
        $transport = new RecordingTransport();

        try {
            new CircuitBreakerBridge(new FakeCircuitBreaker($rejection))->intercept($this->request(), $transport->send(...));
            self::fail('the call must be rejected');
        } catch (CircuitOpenException $exception) {
            self::assertSame('payments', $exception->service);
            self::assertSame(17, $exception->retryAfterSeconds);
            self::assertSame($rejection, $exception->getPrevious());
            self::assertSame([], $transport->requests);
        }
    }

    #[Test]
    public function anInnerCircuitOpenPassesUnchanged(): void
    {
        $inner = CircuitOpenException::circuitOpen('payments', 3);

        try {
            new CircuitBreakerBridge(new FakeCircuitBreaker())->intercept($this->request(), new RecordingTransport($inner)->send(...));
            self::fail('the rejection must surface');
        } catch (CircuitOpenException $exception) {
            self::assertSame($inner, $exception);
        }
    }

    #[Test]
    public function otherFailuresPassUnchanged(): void
    {
        $failure = ConnectionFailedException::streamNotOpened('payments', new \RuntimeException('refused'));
        $breaker = new FakeCircuitBreaker();

        try {
            new CircuitBreakerBridge($breaker)->intercept($this->request(), new RecordingTransport($failure)->send(...));
            self::fail('the failure must surface');
        } catch (TransportException $exception) {
            self::assertSame($failure, $exception);
            self::assertSame([$failure], $breaker->failures);
        }
    }

    // ── Rate limiter ─────────────────────────────────────────────────────

    #[Test]
    public function anAdmittedCallIsSent(): void
    {
        $limiter = new FakeRateLimiter(limit: 2);
        $transport = new RecordingTransport();
        $bridge = new RateLimiterBridge($limiter);

        $bridge->intercept($this->request(), $transport->send(...));
        $bridge->intercept($this->request(), $transport->send(...));

        self::assertCount(2, $transport->requests);
        self::assertSame(['service-client:payments' => 2], $limiter->attempts);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDeniedCallIsAnsweredLocallyWith429(): void
    {
        $transport = new RecordingTransport();
        $bridge = new RateLimiterBridge(new FakeRateLimiter(limit: 1, retryAfter: 7));
        $bridge->intercept($this->request(), $transport->send(...));

        $response = $bridge->intercept($this->request(), $transport->send(...));

        self::assertCount(1, $transport->requests);
        self::assertSame(429, $response->statusCode);
        self::assertSame('7', $response->header('Retry-After'));
        self::assertTrue($response->metadata['rate_limited']);
        self::assertSame(['error' => 'Rate limit exceeded for service payments'], $response->body);
    }

    #[Test]
    public function theKeyPrefixIsConfigurable(): void
    {
        $limiter = new FakeRateLimiter(limit: 5);

        new RateLimiterBridge($limiter, 'outbound:')->intercept($this->request(), new RecordingTransport()->send(...));

        self::assertSame(['outbound:payments' => 1], $limiter->attempts);
    }

    // ── Observability ────────────────────────────────────────────────────

    #[Test]
    public function aSuccessfulCallReportsASpanAndItsDuration(): void
    {
        $spans = [];
        $metrics = [];
        $bridge = $this->observability($spans, $metrics);

        $bridge->intercept($this->request(), RecordingTransport::answering(201)->send(...));

        self::assertCount(1, $spans);
        self::assertSame('service_client.payments.POST', $spans[0][0]);
        self::assertSame('payments', $spans[0][1]['service']);
        self::assertSame('POST', $spans[0][1]['method']);
        self::assertSame('Http', $spans[0][1]['protocol']);
        self::assertSame(201, $spans[0][1]['status']);
        self::assertIsFloat($spans[0][1]['duration_ms']);
        self::assertSame('service_client_duration_ms', $metrics[0][0]);
        self::assertSame($spans[0][1]['duration_ms'], $metrics[0][1]);
        self::assertSame(['service' => 'payments', 'status' => '201'], $metrics[0][2]);
    }

    #[Test]
    public function aFailedCallReportsTheErrorAndRethrows(): void
    {
        $spans = [];
        $metrics = [];
        $failure = TimeoutException::timeout('payments', 2.0);

        try {
            $this->observability($spans, $metrics)->intercept($this->request(), new RecordingTransport($failure)->send(...));
            self::fail('the failure must surface');
        } catch (TransportException $exception) {
            self::assertSame($failure, $exception);
        }

        self::assertSame('SC_6411', $spans[0][1]['error']);
        self::assertSame('payments', $spans[0][1]['service']);
        self::assertIsFloat($spans[0][1]['duration_ms']);
        self::assertArrayNotHasKey('status', $spans[0][1]);
        self::assertSame(['service_client_errors_total', 1.0, ['service' => 'payments']], $metrics[0]);
    }

    #[Test]
    public function foreignFailureDiagnosticsAreRedactedWithoutReplacingTheFailure(): void
    {
        $spans = [];
        $metrics = [];
        $failure = new \RuntimeException('Private application diagnostic', 6411);

        try {
            $this->observability($spans, $metrics)->intercept($this->request(), new RecordingTransport($failure)->send(...));
            self::fail('the original failure must surface');
        } catch (\RuntimeException $caught) {
            self::assertSame($failure, $caught);
        }

        self::assertCount(1, $spans);
        self::assertSame('external_failure', $spans[0][1]['error']);
        self::assertStringNotContainsString($failure->getMessage(), json_encode($spans, JSON_THROW_ON_ERROR));
        self::assertSame([['service_client_errors_total', 1.0, ['service' => 'payments']]], $metrics);
    }

    #[Test]
    public function theDurationIsInMilliseconds(): void
    {
        $spans = [];
        $metrics = [];

        $this->observability($spans, $metrics)->intercept($this->request(), static function (): ServiceResponse {
            usleep(20_000);

            return new ServiceResponse(statusCode: 200, body: null);
        });

        self::assertIsFloat($spans[0][1]['duration_ms']);
        self::assertGreaterThanOrEqual(19.0, $spans[0][1]['duration_ms']);
        self::assertLessThan(1_000.0, $spans[0][1]['duration_ms']);
    }

    #[Test]
    public function missingCallbacksAreSkipped(): void
    {
        $response = new ObservabilityBridge()->intercept($this->request(), RecordingTransport::answering(200)->send(...));

        self::assertSame(200, $response->statusCode);

        $this->expectException(TransportException::class);

        new ObservabilityBridge()->intercept($this->request(), new RecordingTransport(TimeoutException::timeout('payments', 1.0))->send(...));
    }

    private function request(): ServiceRequest
    {
        return new ServiceRequest(service: 'payments', method: 'POST', protocol: Protocol::Http);
    }

    /**
     * @param list<array{string, array<string, mixed>}>              $spans
     * @param list<array{string, float, array<string, string>}> $metrics
     */
    private function observability(array &$spans, array &$metrics): ObservabilityBridge
    {
        return new ObservabilityBridge(
            spanFactory: static function (string $name, array $attributes) use (&$spans): void {
                $spans[] = [$name, $attributes];
            },
            metricRecorder: static function (string $name, float $value, array $labels) use (&$metrics): void {
                $metrics[] = [$name, $value, $labels];
            },
        );
    }

    #[Test]
    public function theBridgesDoNotTouchTheResponseOfAnAdmittedCall(): void
    {
        $original = new ServiceResponse(statusCode: 200, body: 'same', headers: ['X-A' => '1']);
        $transport = new RecordingTransport($original);

        self::assertSame($original, new CircuitBreakerBridge(new FakeCircuitBreaker())->intercept($this->request(), $transport->send(...)));
        self::assertSame($original, new RateLimiterBridge(new FakeRateLimiter(limit: 1))->intercept($this->request(), $transport->send(...)));
        self::assertSame($original, new ObservabilityBridge()->intercept($this->request(), $transport->send(...)));
    }
}
