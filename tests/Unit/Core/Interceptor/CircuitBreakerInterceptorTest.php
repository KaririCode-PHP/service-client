<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Interceptor;

use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\InvalidPathException;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\CircuitOpenException;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\Exception\ResponseException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Core\Interceptor\CircuitBreakerInterceptor;
use KaririCode\ServiceClient\Tests\Unit\Double\FakeClock;
use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CircuitBreakerInterceptorTest extends TestCase
{
    private FakeClock $clock;

    #[\Override]
    protected function setUp(): void
    {
        $this->clock = new FakeClock();
    }

    #[Test]
    #[Group('fail-closed')]
    public function opensAfterTheThresholdOfServerErrors(): void
    {
        $breaker = $this->breaker(threshold: 3);
        $failing = RecordingTransport::answering(503);

        for ($i = 0; $i < 3; ++$i) {
            self::assertSame(503, $breaker->intercept($this->request(), $failing->send(...))->statusCode);
        }

        try {
            $breaker->intercept($this->request(), $failing->send(...));
            self::fail('the circuit must be open');
        } catch (CircuitOpenException $exception) {
            self::assertSame(6440, $exception->getCode());
            self::assertSame(30, $exception->retryAfterSeconds);
            self::assertSame('payments', $exception->service);
            self::assertCount(3, $failing->requests, 'an open circuit does not send');
        }
    }

    #[Test]
    public function transportAndResponseFailuresCount(): void
    {
        $breaker = $this->breaker(threshold: 2);
        $failing = new RecordingTransport(ConnectionFailedException::streamNotOpened('payments', new \RuntimeException('refused')), ResponseException::bodyNotJson(new \RuntimeException('Syntax error')));

        foreach ([TransportException::class, ResponseException::class] as $expected) {
            try {
                $breaker->intercept($this->request(), $failing->send(...));
                self::fail('the failure must surface');
            } catch (\Throwable $exception) {
                self::assertInstanceOf($expected, $exception);
            }
        }

        $this->expectException(CircuitOpenException::class);

        $breaker->intercept($this->request(), RecordingTransport::answering(200)->send(...));
    }

    #[Test]
    public function exceptionsFromOutsideThePackageCount(): void
    {
        $breaker = $this->breaker(threshold: 1);

        try {
            $breaker->intercept($this->request(), new RecordingTransport(new \RuntimeException('socket'))->send(...));
        } catch (\RuntimeException) {
        }

        $this->expectException(CircuitOpenException::class);

        $breaker->intercept($this->request(), RecordingTransport::answering(200)->send(...));
    }

    #[Test]
    public function theCallersOwnMistakesDoNotCount(): void
    {
        $breaker = $this->breaker(threshold: 1);
        $invalid = new RecordingTransport(InvalidPathException::invalidPath());

        for ($i = 0; $i < 3; ++$i) {
            try {
                $breaker->intercept($this->request(), $invalid->send(...));
            } catch (RequestException) {
            }
        }

        self::assertSame(200, $breaker->intercept($this->request(), RecordingTransport::answering(200)->send(...))->statusCode);
    }

    #[Test]
    public function aSuccessResetsTheCount(): void
    {
        $breaker = $this->breaker(threshold: 2);

        $breaker->intercept($this->request(), RecordingTransport::answering(500)->send(...));
        $breaker->intercept($this->request(), RecordingTransport::answering(404)->send(...));
        $breaker->intercept($this->request(), RecordingTransport::answering(500)->send(...));

        self::assertSame(200, $breaker->intercept($this->request(), RecordingTransport::answering(200)->send(...))->statusCode, 'a 4xx is a success for the circuit');
    }

    #[Test]
    public function circuitsAreKeptPerService(): void
    {
        $breaker = $this->breaker(threshold: 1);
        $breaker->intercept($this->request('payments'), RecordingTransport::answering(500)->send(...));

        self::assertSame(200, $breaker->intercept($this->request('ledger'), RecordingTransport::answering(200)->send(...))->statusCode);

        $this->expectException(CircuitOpenException::class);

        $breaker->intercept($this->request('payments'), RecordingTransport::answering(200)->send(...));
    }

    #[Test]
    public function retryAfterCountsDownAndNeverReachesZero(): void
    {
        $breaker = $this->breaker(threshold: 1, openSeconds: 10.0);
        $breaker->intercept($this->request(), RecordingTransport::answering(500)->send(...));

        $this->clock->advance(7.6);
        self::assertSame(3, $this->rejection($breaker)->retryAfterSeconds, '2.4 s left round up');

        $this->clock->advance(2.3);
        self::assertSame(1, $this->rejection($breaker)->retryAfterSeconds, '0.1 s left is still a second');
    }

    #[Test]
    public function afterTheOpenDurationOneTrialClosesTheCircuit(): void
    {
        $breaker = $this->breaker(threshold: 2, openSeconds: 5.0);
        $breaker->intercept($this->request(), RecordingTransport::answering(500)->send(...));
        $breaker->intercept($this->request(), RecordingTransport::answering(500)->send(...));

        $this->clock->advance(5.0);
        self::assertSame(200, $breaker->intercept($this->request(), RecordingTransport::answering(200)->send(...))->statusCode);

        $breaker->intercept($this->request(), RecordingTransport::answering(500)->send(...));
        self::assertSame(200, $breaker->intercept($this->request(), RecordingTransport::answering(200)->send(...))->statusCode, 'closed again: one failure is below the threshold');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFailedTrialReopensTheCircuit(): void
    {
        $breaker = $this->breaker(threshold: 3, openSeconds: 5.0);

        for ($i = 0; $i < 3; ++$i) {
            $breaker->intercept($this->request(), RecordingTransport::answering(500)->send(...));
        }

        $this->clock->advance(5.0);
        $breaker->intercept($this->request(), RecordingTransport::answering(500)->send(...));

        self::assertSame(5, $this->rejection($breaker)->retryAfterSeconds);
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsAThresholdBelowOneOrADurationThatIsNotPositive(): void
    {
        foreach ([[0, 30.0], [5, 0.0], [1, NAN]] as [$threshold, $seconds]) {
            try {
                new CircuitBreakerInterceptor(failureThreshold: $threshold, openDurationSeconds: $seconds);
                self::fail('the settings must be rejected');
            } catch (ConfigurationException $exception) {
                self::assertStringContainsString('Invalid CircuitBreakerInterceptor configuration', $exception->getMessage());
            }
        }
    }

    #[Test]
    public function theDefaultThresholdIsFiveFailures(): void
    {
        $breaker = new CircuitBreakerInterceptor(clock: $this->clock->reader());

        for ($i = 0; $i < 4; ++$i) {
            $breaker->intercept($this->request(), RecordingTransport::answering(500)->send(...));
        }

        self::assertSame(200, $breaker->intercept($this->request(), RecordingTransport::answering(200)->send(...))->statusCode);

        for ($i = 0; $i < 5; ++$i) {
            $breaker->intercept($this->request(), RecordingTransport::answering(500)->send(...));
        }

        self::assertSame(30, $this->rejection($breaker)->retryAfterSeconds);
    }

    #[Test]
    public function theDefaultClockIsMonotonic(): void
    {
        $breaker = new CircuitBreakerInterceptor(failureThreshold: 1, openDurationSeconds: 60.0);
        $breaker->intercept($this->request(), RecordingTransport::answering(500)->send(...));

        self::assertSame(60, $this->rejection($breaker)->retryAfterSeconds);
    }

    private function breaker(int $threshold, float $openSeconds = 30.0): CircuitBreakerInterceptor
    {
        return new CircuitBreakerInterceptor(failureThreshold: $threshold, openDurationSeconds: $openSeconds, clock: $this->clock->reader());
    }

    private function request(string $service = 'payments'): ServiceRequest
    {
        return new ServiceRequest(service: $service, method: 'GET', protocol: Protocol::Http);
    }

    private function rejection(CircuitBreakerInterceptor $breaker): CircuitOpenException
    {
        try {
            $breaker->intercept($this->request(), static fn(): ServiceResponse => new ServiceResponse(statusCode: 200, body: null));
        } catch (CircuitOpenException $exception) {
            return $exception;
        }

        self::fail('the circuit must be open');
    }
}
