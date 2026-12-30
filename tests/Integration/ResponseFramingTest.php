<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Integration;

use KaririCode\ServiceClient\Core\Interceptor\RetryInterceptor;
use KaririCode\ServiceClient\Core\Transport\HttpTransport;
use KaririCode\ServiceClient\Core\Transport\SseTransport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ResponseTooLargeException;
use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\ValueObject\Backoff;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Answers that stop early, stall or have no readable end, byte by byte over a real socket. */
final class ResponseFramingTest extends TestCase
{
    private const string CHUNKED = "HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\n\r\n";

    private static ?RawServer $server = null;

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::$server = RawServer::start();
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        self::$server?->stop();
        self::$server = null;
    }

    /** @return iterable<string, array{string}> */
    public static function answersCutShort(): iterable
    {
        yield 'before its Content-Length' => ["HTTP/1.1 200 OK\r\nContent-Length: 100\r\n\r\n{\"a\":1"];
        yield 'before the first chunk' => [self::CHUNKED];
        yield 'inside a chunk size' => [self::CHUNKED . "5\r\nhello\r\n1"];
        yield 'inside a chunk' => [self::CHUNKED . "5\r\nhello\r\n10\r\nwor"];
        yield 'after the content of a chunk' => [self::CHUNKED . "5\r\nhello"];
        yield 'before the last chunk' => [self::CHUNKED . "5\r\nhello\r\n"];
    }

    #[Test]
    #[DataProvider('answersCutShort')]
    #[Group('fail-closed')]
    public function aBodyThatStopsBeforeItsEndIsNotAnAnswer(string $answer): void
    {
        $this->expectException(TransportErrorException::class);
        $this->expectExceptionMessage('the response body ended before its stated end');

        $this->send([$answer]);
    }

    /** @return iterable<string, array{string}> */
    public static function answersWithoutOneEnd(): iterable
    {
        yield 'two lengths' => ["HTTP/1.1 200 OK\r\nContent-Length: 2\r\nContent-Length: 5\r\n\r\nhello"];
        yield 'two lengths in different case' => ["HTTP/1.1 200 OK\r\nContent-Length: 2\r\ncontent-length: 5\r\n\r\nhello"];
        yield 'a length that is not a number' => ["HTTP/1.1 200 OK\r\nContent-Length: five\r\n\r\nhello"];
        yield 'a negative length' => ["HTTP/1.1 200 OK\r\nContent-Length: -5\r\n\r\nhello"];
        yield 'a length no integer holds' => ["HTTP/1.1 200 OK\r\nContent-Length: 99999999999999999999\r\n\r\nhello"];
        yield 'another coding under the chunks' => ["HTTP/1.1 200 OK\r\nTransfer-Encoding: gzip, chunked\r\n\r\n5\r\nhello\r\n0\r\n\r\n"];
        yield 'a chunk size that is not a number' => [self::CHUNKED . "hello\r\n0\r\n\r\n"];
        yield 'a chunk size no integer holds' => [self::CHUNKED . "FFFFFFFFFFFFFFFF\r\nhello\r\n0\r\n\r\n"];
        yield 'a chunk longer than its size' => [self::CHUNKED . "5\r\nhello!\r\n0\r\n\r\n"];
        yield 'a chunk size line without end' => [self::CHUNKED . '5;' . str_repeat('x', 5000)];
    }

    #[Test]
    #[DataProvider('answersWithoutOneEnd')]
    #[Group('fail-closed')]
    public function aBodyWithoutOneReadableEndIsRefused(string $answer): void
    {
        $this->expectException(TransportErrorException::class);
        $this->expectExceptionMessage('the header fields or chunks of the response do not say where its body ends');

        $this->send([$answer]);
    }

    /** @return iterable<string, array{string}> */
    public static function answersThatAreNotHttp(): iterable
    {
        yield 'another protocol' => ["SSH-2.0-OpenSSH_9\r\n\r\nhello"];
        yield 'a status line without a code' => ["HTTP/1.1 OK\r\n\r\nhello"];
        yield 'a code of zero' => ["HTTP/1.1 000 None\r\n\r\nhello"];
    }

    #[Test]
    #[DataProvider('answersThatAreNotHttp')]
    #[Group('fail-closed')]
    public function anAnswerWithoutAStatusIsRefused(string $answer): void
    {
        $this->expectException(TransportErrorException::class);
        $this->expectExceptionMessage('the response has no HTTP status code');

        $this->send([$answer]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function completeAnswers(): iterable
    {
        yield 'a length' => ["HTTP/1.1 200 OK\r\nContent-Length: 5\r\n\r\nhello", 'hello'];
        yield 'a repeated length' => ["HTTP/1.1 200 OK\r\nContent-Length: 5\r\nContent-Length: 5\r\n\r\nhello", 'hello'];
        yield 'a length with more bytes after it' => ["HTTP/1.1 200 OK\r\nContent-Length: 5\r\n\r\nhello world", 'hello'];
        yield 'an empty body' => ["HTTP/1.1 200 OK\r\nContent-Length: 0\r\n\r\n", ''];
        yield 'chunks' => [self::CHUNKED . "5\r\nhello\r\nA;name=value\r\n big world\r\n0\r\n\r\n", 'hello big world'];
        yield 'chunks named in another case' => ["HTTP/1.1 200 OK\r\ntransfer-encoding:Chunked\r\n\r\n5\r\nhello\r\n0\r\n\r\n", 'hello'];
        yield 'chunks with line feeds alone' => [self::CHUNKED . "5\nhello\n0\n\n", 'hello'];
        yield 'chunks over a length' => ["HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\nContent-Length: 2\r\n\r\n5\r\nhello\r\n0\r\n\r\n", 'hello'];
        yield 'an end that is the end of the connection' => ["HTTP/1.1 200 OK\r\n\r\nhello", 'hello'];
        yield 'a coding other than chunked' => ["HTTP/1.1 200 OK\r\nTransfer-Encoding: identity\r\n\r\nhello", 'hello'];
        yield 'a header whose name is a number' => ["HTTP/1.1 200 OK\r\n42: x\r\nContent-Length: 5\r\n\r\nhello", 'hello'];
    }

    #[Test]
    #[DataProvider('completeAnswers')]
    public function aCompleteBodyIsReturned(string $answer, string $body): void
    {
        self::assertSame($body, $this->send([$answer])->body);
    }

    #[Test]
    public function theChunksLeaveNoTraceInTheResponse(): void
    {
        $response = $this->send(["HTTP/1.1 200 OK\r\nX-Tenant: acme\r\nTransfer-Encoding: chunked\r\n\r\n5\r\nhello\r\n0\r\n\r\n"]);

        self::assertSame(['X-Tenant' => 'acme'], $response->headers);
    }

    #[Test]
    public function aCompleteBodyDoesNotWaitForTheConnectionToClose(): void
    {
        foreach (["HTTP/1.1 200 OK\r\nContent-Length: 5\r\n\r\nhello", self::CHUNKED . "5\r\nhello\r\n0\r\n\r\n"] as $answer) {
            self::assertSame('hello', $this->send(parts: [$answer], keepOpen: true)->body);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function answersWithoutContent(): iterable
    {
        yield 'to a HEAD' => ['HEAD', "HTTP/1.1 200 OK\r\nContent-Length: 100\r\n\r\n"];
        yield 'to a head in lower case' => ['head', "HTTP/1.1 200 OK\r\nContent-Length: 100\r\n\r\n"];
        yield '204' => ['DELETE', "HTTP/1.1 204 No Content\r\nContent-Length: 100\r\n\r\n"];
        yield '304' => ['GET', "HTTP/1.1 304 Not Modified\r\nContent-Length: 100\r\n\r\n"];
    }

    #[Test]
    #[DataProvider('answersWithoutContent')]
    public function anAnswerThatNeverHasContentIsComplete(string $method, string $answer): void
    {
        $response = $this->send(parts: [$answer], method: $method);

        self::assertSame('', $response->body);
        self::assertSame('100', $response->header('Content-Length'));
    }

    /** @return iterable<string, array{string}> */
    public static function answersOverFiveBytes(): iterable
    {
        yield 'stated' => ["HTTP/1.1 200 OK\r\nContent-Length: 6\r\n\r\nhello!"];
        yield 'in one chunk' => [self::CHUNKED . "6\r\nhello!\r\n0\r\n\r\n"];
        yield 'in two chunks' => [self::CHUNKED . "5\r\nhello\r\n1\r\n!\r\n0\r\n\r\n"];
        yield 'without a stated end' => ["HTTP/1.1 200 OK\r\n\r\nhello!"];
    }

    #[Test]
    #[DataProvider('answersOverFiveBytes')]
    #[Group('fail-closed')]
    public function everyFramingKeepsTheByteLimit(string $answer): void
    {
        $this->expectException(ResponseTooLargeException::class);

        $this->send(parts: [$answer], limit: 5);
    }

    #[Test]
    #[Group('fail-closed')]
    public function headersOverTheirLimitAreRefused(): void
    {
        $this->expectException(ResponseTooLargeException::class);
        $this->expectExceptionMessage('Headers of the response of service "svc" exceed 262144 bytes.');

        $this->send(parts: ["HTTP/1.1 200 OK\r\n" . str_repeat("X-A: 1\r\n", 40_000) . "Content-Length: 0\r\n\r\n"]);
    }

    #[Test]
    public function everyFramingReadsABodyOfExactlyTheLimit(): void
    {
        foreach (["HTTP/1.1 200 OK\r\nContent-Length: 5\r\n\r\nhello", self::CHUNKED . "2\r\nhe\r\n3\r\nllo\r\n0\r\n\r\n", "HTTP/1.1 200 OK\r\n\r\nhello"] as $answer) {
            self::assertSame('hello', $this->send(parts: [$answer], limit: 5)->body);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function answersThatStall(): iterable
    {
        yield 'before the stated length' => ["HTTP/1.1 200 OK\r\nContent-Length: 10\r\n\r\nhello"];
        yield 'inside a chunk size' => [self::CHUNKED . "5\r\nhello\r\n1"];
        yield 'inside a chunk' => [self::CHUNKED . "A\r\nhello"];
        yield 'without a stated end' => ["HTTP/1.1 200 OK\r\n\r\nhello"];
    }

    #[Test]
    #[DataProvider('answersThatStall')]
    #[Group('fail-closed')]
    public function aBodyThatStallsIsATimeout(string $answer): void
    {
        $this->expectException(TimeoutException::class);

        $this->send(parts: [$answer], keepOpen: true, timeout: 0.15);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPauseInsideALineOfAnEventStreamIsATimeoutNotAShorterValue(): void
    {
        $answer = RawServer::answer(parts: ["HTTP/1.1 200 OK\r\nContent-Type: text/event-stream\r\n\r\ndata: 100", "000\n\ndata: next\n\n"], pauseMs: 400);
        $events = new SseTransport()->stream($this->request($answer, protocol: Protocol::Sse)->withTimeout(0.25));

        $this->expectException(TimeoutException::class);

        self::assertFalse($events->valid(), 'the part of the line that arrived is not an event');
    }

    #[Test]
    public function anEventStreamLeavesItsChunksWhereverTheyCutALine(): void
    {
        $answer = RawServer::answer(parts: ["HTTP/1.1 200 OK\r\nContent-Type: text/event-stream\r\ntransfer-encoding:Chunked\r\n\r\n9\r\ndata: 100\r\n", "10\r\n000\n\ndata: next\n\r\n1\r\n\n\r\n0\r\n\r\n"], pauseMs: 100);

        $events = iterator_to_array(new SseTransport()->stream($this->request($answer, protocol: Protocol::Sse)->withTimeout(3.0)), false);

        self::assertSame(['100000', 'next'], array_map(static fn(ServiceResponse $event): mixed => $event->body, $events));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRetryAfterWithANulByteDoesNotReplaceTheResponse(): void
    {
        $answer = RawServer::answer(["HTTP/1.1 503 Busy\r\nRetry-After: Mon\0x\r\nContent-Length: 0\r\n\r\n"]);
        $retry = new RetryInterceptor(maxAttempts: 2, backoff: new Backoff(baseDelayMs: 1));

        $response = $retry->intercept($this->request($answer), new HttpTransport(defaultTimeoutSeconds: 5.0)->send(...));

        self::assertSame(503, $response->statusCode);
        self::assertSame(2, $response->metadata['attempts']);
    }

    /** @param list<string> $parts */
    private function send(array $parts, string $method = 'GET', int $limit = 1024, bool $keepOpen = false, float $timeout = 3.0): ServiceResponse
    {
        $answer = RawServer::answer(parts: $parts, keepOpen: $keepOpen);

        return new HttpTransport(defaultTimeoutSeconds: $timeout, maxResponseBytes: $limit)->send($this->request($answer, method: $method));
    }

    /** @param array<string, string> $answer the header RawServer::answer() gives */
    private function request(array $answer, string $method = 'GET', Protocol $protocol = Protocol::Http): ServiceRequest
    {
        self::assertNotNull(self::$server);

        return new ServiceRequest(service: 'svc', method: $method, protocol: $protocol, headers: $answer, metadata: ['_endpoint' => self::$server->uri]);
    }
}
