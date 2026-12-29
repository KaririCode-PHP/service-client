<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Transport;

use KaririCode\ServiceClient\Core\Transport\HttpResponseHead;
use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\ResponseTooLargeException;
use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Exception\TransportErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The header section, line by line; tests/Conformance/InterruptedAnswerTest.php cuts and stalls it over real sockets. */
final class HttpResponseHeadTest extends TestCase
{
    /** @return iterable<string, array{string, int, list<string>}> answer, status and header lines */
    public static function wholeSections(): iterable
    {
        yield 'no header' => ["HTTP/1.1 200 OK\r\n\r\nbody", 200, []];
        yield 'headers' => ["HTTP/1.1 404 Not Found\r\nX-A: 1 \t\r\nx-b:2\r\n\r\nbody", 404, ['X-A: 1', 'x-b:2']];
        yield 'line feeds alone' => ["HTTP/1.1 200 OK\nX-A: 1\n\nbody", 200, ['X-A: 1']];
        yield 'no reason phrase' => ["HTTP/1.0 200\r\n\r\nbody", 200, []];
        yield 'an empty value' => ["HTTP/1.1 200 OK\r\nX-A:\r\n\r\nbody", 200, ['X-A:']];
        yield 'folded lines' => ["HTTP/1.1 200 OK\r\nX-A: 1\r\n \t2: 3\r\n\t4\r\nX-B: 5\r\n\r\nbody", 200, ['X-A: 1 2: 3 4', 'X-B: 5']];
        yield 'a line of spaces' => ["HTTP/1.1 200 OK\r\nX-A: 1\r\n  \r\nX-B: 2\r\n\r\nbody", 200, ['X-A: 1', 'X-B: 2']];
        yield 'a line longer than a read' => ["HTTP/1.1 200 OK\r\nX-A: " . str_repeat('a', 20_000) . "\r\n\r\nbody", 200, ['X-A: ' . str_repeat('a', 20_000)]];
        yield 'an interim answer' => ["HTTP/1.1 100 Continue\r\n\r\nHTTP/1.1 201 Created\r\nX-A: 1\r\n\r\nbody", 201, ['X-A: 1']];
        yield 'two interim answers' => ["HTTP/1.1 100 Continue\r\n\r\nHTTP/1.1 103 Early Hints\r\nLink: </a>\r\n\r\nHTTP/1.1 199 X\r\n\r\nHTTP/1.1 200 OK\r\n\r\nbody", 200, []];
        yield 'an interim answer without its blank line' => ["HTTP/1.1 100 Continue\r\nHTTP/1.1 200 OK\r\n\r\nbody", 200, []];
        yield 'a change of protocol' => ["HTTP/1.1 101 Switching Protocols\r\nUpgrade: x\r\n\r\nbody", 101, ['Upgrade: x']];
    }

    /** @param list<string> $lines */
    #[Test]
    #[DataProvider('wholeSections')]
    public function readsTheSectionAndNothingOfTheBody(string $answer, int $status, array $lines): void
    {
        $stream = $this->streamOf($answer);

        try {
            self::assertSame([$status, $lines], $this->head($stream)->read());
            self::assertSame('body', stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }

    /** @return iterable<string, array{string, string}> answer and what the failure says */
    public static function malformedSections(): iterable
    {
        yield 'another protocol' => ["SSH-2.0-OpenSSH_9\r\n\r\n", 'the response has no HTTP status code'];
        yield 'a status of zero' => ["HTTP/1.1 000 None\r\n\r\n", 'the response has no HTTP status code'];
        yield 'a line without a colon' => ["HTTP/1.1 200 OK\r\nX-A: 1\r\nhello\r\n\r\n", 'the response has a line in its headers that is not a header'];
        yield 'a space in a name' => ["HTTP/1.1 200 OK\r\nX A: 1\r\n\r\n", 'the response has a line in its headers that is not a header'];
        yield 'a tab before the colon' => ["HTTP/1.1 200 OK\r\nX-A\t: 1\r\n\r\n", 'the response has a line in its headers that is not a header'];
        yield 'a fold without a header' => ["HTTP/1.1 200 OK\r\n X-A: 1\r\n\r\n", 'the response has a line in its headers that is not a header'];
        yield 'spaces without a header' => ["HTTP/1.1 200 OK\r\n  \r\n\r\n", 'the response has a line in its headers that is not a header'];
        yield 'a carriage return at the start' => ["HTTP/1.1 200 OK\r\nX-A: 1\r\n\rX-B: 1\r\n\r\n", 'the response has a line in its headers that is not a header'];
        yield 'two carriage returns' => ["HTTP/1.1 200 OK\r\nX-A: 1\r\n\r\r\n\r\n", 'the response has a line in its headers that is not a header'];
        yield 'the end inside the status line' => ['HTTP/1.1 200 OK', 'the response ended inside its headers'];
        yield 'the end after the status line' => ["HTTP/1.1 200 OK\r\n", 'the response ended inside its headers'];
        yield 'the end inside the blank line' => ["HTTP/1.1 200 OK\r\nX-A: 1\r\n\r", 'the response ended inside its headers'];
        yield 'the end after an interim answer' => ["HTTP/1.1 103 Early Hints\r\nLink: </a>\r\n\r\n", 'the response ended inside its headers'];
    }

    #[Test]
    #[DataProvider('malformedSections')]
    #[Group('fail-closed')]
    public function aSectionThatIsNotWholeIsRefused(string $answer, string $message): void
    {
        $stream = $this->streamOf($answer);

        try {
            $this->expectException(TransportErrorException::class);
            $this->expectExceptionMessage($message);
            $this->head($stream)->read();
        } finally {
            fclose($stream);
        }
    }

    #[Test]
    public function aSectionOfExactlyTheLimitIsRead(): void
    {
        $stream = $this->streamOf($this->section(HttpResponseHead::LIMIT) . 'body');

        try {
            self::assertSame(200, $this->head($stream)->read()[0]);
            self::assertSame('body', stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }

    /** @return iterable<string, array{string}> what a service sends without an end */
    public static function endlessSections(): iterable
    {
        yield 'a status line' => [str_repeat('HTTP/1.1 200 OK ', HttpResponseHead::LIMIT)];
        yield 'a header line' => ["HTTP/1.1 200 OK\r\nX-A: " . str_repeat('a', 2 * HttpResponseHead::LIMIT)];
        yield 'headers' => ["HTTP/1.1 200 OK\r\n" . str_repeat("X-A: 1\r\n", HttpResponseHead::LIMIT)];
        yield 'folded lines' => ["HTTP/1.1 200 OK\r\nX-A: 1\r\n" . str_repeat(" 2\r\n", HttpResponseHead::LIMIT)];
        yield 'interim answers' => [str_repeat("HTTP/1.1 103 Early Hints\r\nLink: </a>\r\n\r\n", HttpResponseHead::LIMIT)];
    }

    #[Test]
    #[DataProvider('endlessSections')]
    #[Group('fail-closed')]
    public function aSectionWithoutAnEndIsRefusedAtTheLimit(string $answer): void
    {
        $this->assertRefusedAtTheLimit($answer);
    }

    #[Test]
    #[Group('fail-closed')]
    public function oneByteOverTheLimitIsRefused(): void
    {
        $this->assertRefusedAtTheLimit($this->section(HttpResponseHead::LIMIT + 1));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aConnectionThatClosesBeforeTheFirstByteGaveNoAnswer(): void
    {
        $stream = $this->streamOf('');

        try {
            $this->head($stream)->read();
            self::fail('there is no answer');
        } catch (ConnectionFailedException $failure) {
            self::assertSame('svc', $failure->service);
            self::assertSame('the connection was closed without an answer', $failure->getPrevious()?->getMessage());
        } finally {
            fclose($stream);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function partsBeforeAStall(): iterable
    {
        yield 'nothing' => [''];
        yield 'a part of the status line' => ['HTTP/1.1 200'];
        yield 'the status line' => ["HTTP/1.1 200 OK\r\n"];
        yield 'a part of a header' => ["HTTP/1.1 200 OK\r\nX-Time: 10"];
        yield 'all but the blank line' => ["HTTP/1.1 200 OK\r\nContent-Length: 0\r\n"];
        yield 'an interim answer' => ["HTTP/1.1 100 Continue\r\n\r\n"];
    }

    #[Test]
    #[DataProvider('partsBeforeAStall')]
    #[Group('fail-closed')]
    public function aSectionThatStallsIsATimeout(string $part): void
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        self::assertIsArray($pair);
        [$stream, $peer] = $pair;
        stream_set_timeout(stream: $stream, seconds: 0, microseconds: 10_000);
        fwrite($peer, $part);

        try {
            $this->head($stream)->read();
            self::fail('the rest never came');
        } catch (TimeoutException $failure) {
            self::assertSame(0.01, $failure->seconds);
        } finally {
            fclose($stream);
            fclose($peer);
        }
    }

    /** The failure names the service and the limit, and the rest of the answer stays unread. */
    private function assertRefusedAtTheLimit(string $answer): void
    {
        $stream = $this->streamOf($answer);

        try {
            $this->head($stream)->read();
            self::fail('The section is over the limit.');
        } catch (ResponseTooLargeException $refused) {
            self::assertSame(['svc', HttpResponseHead::LIMIT], [$refused->service, $refused->limit]);
            self::assertLessThan(HttpResponseHead::LIMIT + 10_000, ftell($stream));
        } finally {
            fclose($stream);
        }
    }

    /** A whole section of a status line and one header, $bytes long. */
    private function section(int $bytes): string
    {
        $start = "HTTP/1.1 200 OK\r\nX-A: ";

        return $start . str_repeat('a', $bytes - strlen($start) - 4) . "\r\n\r\n";
    }

    /** @return resource */
    private function streamOf(string $content)
    {
        $stream = tmpfile();
        self::assertIsResource($stream);
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }

    /** @param resource $stream */
    private function head($stream): HttpResponseHead
    {
        return new HttpResponseHead(stream: $stream, service: 'svc', timeout: 0.01);
    }
}
