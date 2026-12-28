<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Interceptor;

use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Exception\InvalidPathException;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Core\Interceptor\RetryInterceptor;
use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
use KaririCode\ServiceClient\ValueObject\Backoff;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RetryInterceptorTest extends TestCase
{
    /** @var list<int> */
    private array $waits = [];

    /** @return iterable<string, array{string, int, bool}> */
    public static function statuses(): iterable
    {
        yield '503 of a POST' => ['POST', 503, true];
        yield '429 of a POST' => ['POST', 429, true];
        yield '500 of a POST' => ['POST', 500, false];
        yield '502 of a POST' => ['POST', 502, false];
        yield '504 of a POST' => ['POST', 504, false];
        yield '500 of a GET' => ['GET', 500, true];
        yield '502 of a PUT' => ['PUT', 502, true];
        yield '504 of a DELETE' => ['DELETE', 504, true];
        yield '500 of a HEAD' => ['HEAD', 500, true];
        yield '500 of an OPTIONS' => ['OPTIONS', 500, true];
        yield '500 of a TRACE' => ['TRACE', 500, true];
        yield '500 of a QUERY' => ['QUERY', 500, true];
        yield '500 of a lower-case get' => ['get', 500, true];
        yield '501 of a GET' => ['GET', 501, false];
        yield '507 of a GET' => ['GET', 507, false];
        yield '404 of a GET' => ['GET', 404, false];
        yield '409 of a GET: a Conflict is retried at a higher level' => ['GET', 409, false];
        yield '422 of a PUT' => ['PUT', 422, false];
        yield '200 of a GET' => ['GET', 200, false];
        yield '500 of a PATCH' => ['PATCH', 500, false];
    }

    #[DataProvider('statuses')]
    #[Test]
    public function repeatsOnlyWhatIsSafeToRepeat(string $method, int $status, bool $repeated): void
    {
        $transport = new RecordingTransport(new ServiceResponse(statusCode: $status, body: null), new ServiceResponse(statusCode: 200, body: 'ok'));

        $response = $this->retry()->intercept(ServiceRequest::http('svc', $method, '/'), $transport->send(...));

        self::assertCount($repeated ? 2 : 1, $transport->requests);
        self::assertSame($repeated ? 200 : $status, $response->statusCode);
        self::assertSame($repeated ? 2 : 1, $response->metadata['attempts']);
    }

    #[Test]
    public function anIdempotencyKeyMakesAPostRepeatable(): void
    {
        $transport = new RecordingTransport(new ServiceResponse(statusCode: 502, body: null), new ServiceResponse(statusCode: 201, body: 'created'));
        $request = ServiceRequest::http('payments', 'POST', '/charges')->withHeaders(['idempotency-key' => 'ch-77']);

        $response = $this->retry()->intercept($request, $transport->send(...));

        self::assertSame(201, $response->statusCode);
        self::assertCount(2, $transport->requests);
    }

    #[Test]
    public function theLastResponseReturnsWhenTheAttemptsRunOut(): void
    {
        $transport = RecordingTransport::answering(503, 'busy');

        $response = $this->retry(maxAttempts: 3)->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));

        self::assertSame(503, $response->statusCode);
        self::assertSame(3, $response->metadata['attempts']);
        self::assertCount(3, $transport->requests);
        self::assertCount(2, $this->waits, 'no wait after the last attempt');
    }

    #[Test]
    public function theInjectedWaitReceivesTheExactIntegerDelayCap(): void
    {
        $transport = new RecordingTransport(new ServiceResponse(503, null), new ServiceResponse(200, 'ok'));
        $retry = new RetryInterceptor(
            maxAttempts: 2,
            backoff: new Backoff(baseDelayMs: PHP_INT_MAX, maxDelayMs: PHP_INT_MAX, jitter: 0.0),
            sleep: function (int $delay): void {
                $this->waits[] = $delay;
            },
        );

        $response = $retry->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));

        self::assertSame(200, $response->statusCode);
        self::assertSame([PHP_INT_MAX], $this->waits);
        self::assertCount(2, $transport->requests);
    }

    #[Test]
    public function oneAttemptMeansNoRetry(): void
    {
        $transport = RecordingTransport::answering(503);

        $response = $this->retry(maxAttempts: 1)->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));

        self::assertSame(1, $response->metadata['attempts']);
        self::assertCount(1, $transport->requests);
        self::assertSame([], $this->waits);
    }

    #[Test]
    public function connectionFailuresAndTimeoutsOfARepeatableRequestAreRepeated(): void
    {
        $transport = new RecordingTransport(
            ConnectionFailedException::streamNotOpened('svc', new \RuntimeException('Connection refused')),
            TimeoutException::timeout('svc', 1.0),
            new ServiceResponse(statusCode: 200, body: 'ok'),
        );

        $response = $this->retry(maxAttempts: 3)->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));

        self::assertSame(200, $response->statusCode);
        self::assertSame(3, $response->metadata['attempts']);
        self::assertSame([100, 200], $this->waits);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTimeoutOfAPostIsNotRepeated(): void
    {
        $failure = TimeoutException::timeout('payments', 2.0);
        $transport = new RecordingTransport($failure, new ServiceResponse(statusCode: 200, body: 'ok'));

        try {
            $this->retry()->intercept(ServiceRequest::http('payments', 'POST', '/charges'), $transport->send(...));
            self::fail('the timeout must surface');
        } catch (TransportException $exception) {
            self::assertSame($failure, $exception);
            self::assertCount(1, $transport->requests);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function otherTransportFailuresAreNotRepeated(): void
    {
        $failure = TransportErrorException::grpcInvokerMissing('svc');
        $transport = new RecordingTransport($failure, new ServiceResponse(statusCode: 200, body: 'ok'));

        try {
            $this->retry()->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));
            self::fail('the failure must surface');
        } catch (TransportException $exception) {
            self::assertSame($failure, $exception);
            self::assertCount(1, $transport->requests);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aForeignFailureCannotClaimARetryableCode(): void
    {
        $failure = new class (\KaririCode\ServiceClient\Exception\ScCode::ConnectionFailed, 'foreign failure') extends \KaririCode\Exception\RuntimeException implements TransportException {};
        $transport = new RecordingTransport($failure, new ServiceResponse(statusCode: 200, body: 'ok'));

        try {
            $this->retry()->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));
            self::fail('the foreign failure must surface');
        } catch (TransportException $exception) {
            self::assertSame($failure, $exception);
            self::assertCount(1, $transport->requests);
            self::assertSame([], $this->waits);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function otherExceptionsPassThroughAtOnce(): void
    {
        $failure = InvalidPathException::invalidPath();
        $transport = new RecordingTransport($failure, new ServiceResponse(statusCode: 200, body: 'ok'));

        try {
            $this->retry()->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));
            self::fail('the failure must surface');
        } catch (RequestException $exception) {
            self::assertSame($failure, $exception);
            self::assertCount(1, $transport->requests);
        }
    }

    #[Test]
    public function theLastFailureSurfacesWhenTheAttemptsRunOut(): void
    {
        $last = ConnectionFailedException::streamNotOpened('svc', new \RuntimeException('third'));
        $transport = new RecordingTransport(ConnectionFailedException::streamNotOpened('svc', new \RuntimeException('first')), ConnectionFailedException::streamNotOpened('svc', new \RuntimeException('second')), $last);

        try {
            $this->retry(maxAttempts: 3)->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));
            self::fail('the failure must surface');
        } catch (TransportException $exception) {
            self::assertSame($last, $exception);
            self::assertCount(3, $transport->requests);
            self::assertCount(2, $this->waits);
        }
    }

    #[Test]
    public function theWaitsFollowTheBackoff(): void
    {
        $transport = RecordingTransport::answering(503);

        $this->retry(maxAttempts: 4)->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));

        self::assertSame([100, 200, 400], $this->waits);
    }

    #[Test]
    public function retryAfterSecondsReplaceTheBackoffUpToItsCap(): void
    {
        $transport = new RecordingTransport(
            new ServiceResponse(statusCode: 429, body: null, headers: ['Retry-After' => '1']),
            new ServiceResponse(statusCode: 503, body: null, headers: ['retry-after' => '120']),
            new ServiceResponse(statusCode: 200, body: 'ok'),
        );

        $this->retry(maxAttempts: 3)->intercept(ServiceRequest::http('svc', 'POST', '/'), $transport->send(...));

        self::assertSame([1_000, 5_000], $this->waits);
    }

    #[Test]
    public function retryAfterAsAnHttpDate(): void
    {
        $date = gmdate('D, d M Y H:i:s \G\M\T', time() + 3);
        $transport = new RecordingTransport(new ServiceResponse(statusCode: 503, body: null, headers: ['Retry-After' => $date]), new ServiceResponse(statusCode: 200, body: 'ok'));

        $this->retry()->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));

        self::assertCount(1, $this->waits);
        self::assertGreaterThanOrEqual(1_000, $this->waits[0]);
        self::assertLessThanOrEqual(3_000, $this->waits[0]);
    }

    #[Test]
    public function aPastHttpDateMeansRetryNow(): void
    {
        $transport = new RecordingTransport(new ServiceResponse(statusCode: 503, body: null, headers: ['Retry-After' => 'Sun, 06 Nov 1994 08:49:37 GMT']), new ServiceResponse(statusCode: 200, body: 'ok'));

        $response = $this->retry()->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));

        self::assertSame(200, $response->statusCode);
        self::assertSame([], $this->waits, 'a zero wait does not sleep');
    }

    #[Test]
    #[TestWith(['soon'])]
    #[TestWith(["Mon\0x"])]
    public function anInvalidRetryAfterFallsBackToTheBackoff(string $retryAfter): void
    {
        $transport = new RecordingTransport(new ServiceResponse(statusCode: 503, body: null, headers: ['Retry-After' => $retryAfter]), new ServiceResponse(statusCode: 200, body: 'ok'));

        $this->retry()->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));

        self::assertSame([100], $this->waits);
    }

    #[Test]
    public function atLeastOneAttempt(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Invalid RetryInterceptor configuration: the number of attempts must be at least 1.');

        new RetryInterceptor(maxAttempts: 0);
    }

    #[Test]
    public function withoutASleepClosureItSleepsForReal(): void
    {
        $transport = new RecordingTransport(new ServiceResponse(statusCode: 503, body: null), new ServiceResponse(statusCode: 200, body: 'ok'));
        $retry = new RetryInterceptor(maxAttempts: 2, backoff: new Backoff(baseDelayMs: 20, jitter: 0.0));
        $start = hrtime(true);

        $retry->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...));

        self::assertGreaterThanOrEqual(19.0, (hrtime(true) - $start) / 1_000_000);
    }

    #[Test]
    public function theNamedConstructorsAttemptCounts(): void
    {
        foreach ([[3, RetryInterceptor::conservative()], [5, RetryInterceptor::aggressive()], [3, new RetryInterceptor()]] as [$attempts, $retry]) {
            $transport = new RecordingTransport(new ServiceResponse(statusCode: 503, body: null, headers: ['Retry-After' => '0']));

            self::assertSame($attempts, $retry->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...))->metadata['attempts']);
            self::assertCount($attempts, $transport->requests);
        }
    }

    #[Test]
    public function theNamedConstructorsRetry(): void
    {
        foreach ([RetryInterceptor::conservative(), RetryInterceptor::aggressive(), new RetryInterceptor()] as $retry) {
            $transport = new RecordingTransport(new ServiceResponse(statusCode: 429, body: null, headers: ['Retry-After' => '0']), new ServiceResponse(statusCode: 200, body: 'ok'));

            self::assertSame(200, $retry->intercept(ServiceRequest::http('svc', 'GET', '/'), $transport->send(...))->statusCode);
        }
    }

    private function retry(int $maxAttempts = 2): RetryInterceptor
    {
        return new RetryInterceptor(
            maxAttempts: $maxAttempts,
            backoff: new Backoff(baseDelayMs: 100, multiplier: 2.0, maxDelayMs: 5_000, jitter: 0.0),
            sleep: function (int $milliseconds): void {
                $this->waits[] = $milliseconds;
            },
        );
    }
}
