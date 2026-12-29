<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Transport;

use KaririCode\ServiceClient\Core\Transport\HttpResponseBody;
use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Tests\Unit\Double\BrokenConnectionFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What a socket cannot show on demand; tests/Integration/ResponseFramingTest.php reads real answers. */
final class HttpResponseBodyTest extends TestCase
{
    #[Test]
    #[Group('fail-closed')]
    public function aConnectionThatPhpReportsAsBrokenIsNotAnAnswerWithoutAStatedEnd(): void
    {
        $stream = $this->streamOf('half of the bo');
        stream_filter_register('kariricode.broken-connection', BrokenConnectionFilter::class);
        self::assertNotFalse(stream_filter_append($stream, 'kariricode.broken-connection', STREAM_FILTER_READ));

        try {
            $this->expectException(TransportErrorException::class);
            $this->expectExceptionMessage('the response body ended before its stated end');

            $this->body($stream)->read(method: 'GET', status: 200, headers: []);
        } finally {
            fclose($stream);
        }
    }

    #[Test]
    public function anInterimStatusHasNoBody(): void
    {
        $stream = $this->streamOf('not a body');

        try {
            self::assertSame('', $this->body($stream)->read(method: 'GET', status: 199, headers: []));
            self::assertSame('not a body', $this->body($stream)->read(method: 'GET', status: 200, headers: []));
        } finally {
            fclose($stream);
        }
    }

    /** @return iterable<string, array{array<string, string>, string, list<string>}> headers, body and its lines */
    public static function bodiesInLines(): iterable
    {
        $long = str_repeat('x', 20_000);

        yield 'without a stated end' => [[], "a\n\nb", ["a\n", "\n", 'b']];
        yield 'with a length' => [['Content-Length' => '4'], "a\nb\nc\n", ["a\n", "b\n"]];
        yield 'with a length of nothing' => [['Content-Length' => '0'], 'rest', []];
        yield 'with a length beside identity' => [['Transfer-Encoding' => 'Identity', 'Content-Length' => '2'], "a\nb", ["a\n"]];
        yield 'in chunks that cut a line' => [['Transfer-Encoding' => 'chunked'], "2\r\nab\r\n3\r\nc\nd\r\n0\r\n\r\nrest", ["abc\n", 'd']];
        yield 'a line longer than one read' => [[], $long . "\nend\n", [$long . "\n", "end\n"]];
        yield 'a line of exactly one read' => [[], str_repeat('x', 8192) . "\n", [str_repeat('x', 8192) . "\n"]];
    }

    /**
     * @param array<string, string> $headers
     * @param list<string>          $lines
     */
    #[Test]
    #[DataProvider('bodiesInLines')]
    public function theLinesOfABodyAreWhole(array $headers, string $content, array $lines): void
    {
        $stream = $this->streamOf($content);

        try {
            self::assertSame($lines, iterator_to_array($this->body($stream, 30_000)->lines(status: 200, headers: $headers), false));
        } finally {
            fclose($stream);
        }
    }

    #[Test]
    public function anAnswerWithoutContentHasNoLines(): void
    {
        $stream = $this->streamOf("data: x\n\n");

        try {
            self::assertSame([], iterator_to_array($this->body($stream)->lines(status: 204, headers: []), false));
        } finally {
            fclose($stream);
        }
    }

    /** @return iterable<string, array{array<string, string>, string}> headers and body */
    public static function bodiesThatDoNotEnd(): iterable
    {
        yield 'before its length' => [['Content-Length' => '9'], "a\nb\n"];
        yield 'before the last chunk' => [['Transfer-Encoding' => 'chunked'], "4\r\na\nb\n\r\n"];
        yield 'inside a chunk' => [['Transfer-Encoding' => 'chunked'], "9\r\na\nb\n"];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('bodiesThatDoNotEnd')]
    #[Group('fail-closed')]
    public function theLinesBeforeACutAreGivenAndThenTheFailure(array $headers, string $content): void
    {
        $stream = $this->streamOf($content);
        $lines = $this->body($stream)->lines(status: 200, headers: $headers);

        try {
            self::assertSame("a\n", $lines->current());
            $lines->next();
            self::assertSame("b\n", $lines->current());

            $this->expectException(TransportErrorException::class);
            $this->expectExceptionMessage('the response body ended before its stated end.');
            $lines->next();
        } finally {
            fclose($stream);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function ambiguousCodings(): iterable
    {
        yield 'repeated' => ['chunked, chunked'];
        yield 'with a parameter' => ['chunked;q=1'];
        yield 'over another coding' => ['gzip, chunked'];
        yield 'under another coding' => ['Chunked, gzip'];
    }

    #[Test]
    #[DataProvider('ambiguousCodings')]
    #[Group('fail-closed')]
    public function chunksWithoutOneReadingAreRefusedInBothForms(string $coding): void
    {
        foreach ([static fn(HttpResponseBody $body): string => $body->read(method: 'GET', status: 200, headers: ['Transfer-Encoding' => $coding]), static fn(HttpResponseBody $body): array => iterator_to_array($body->lines(status: 200, headers: ['Transfer-Encoding' => $coding]))] as $read) {
            $stream = $this->streamOf("1\r\na\r\n0\r\n\r\n");

            try {
                $read($this->body($stream));
                self::fail('the coding must be refused');
            } catch (TransportErrorException $failure) {
                self::assertStringEndsWith('do not say where its body ends.', $failure->getMessage());
            } finally {
                fclose($stream);
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBrokenConnectionEndsTheLinesWithAFailure(): void
    {
        $stream = $this->streamOf("a\n");
        stream_filter_register('kariricode.broken-connection', BrokenConnectionFilter::class);
        self::assertNotFalse(stream_filter_append($stream, 'kariricode.broken-connection', STREAM_FILTER_READ));

        try {
            $this->expectException(TransportErrorException::class);
            iterator_to_array($this->body($stream)->lines(status: 200, headers: []));
        } finally {
            fclose($stream);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBodyWithoutAStatedEndNeedsTheEndOfTheConnection(): void
    {
        [$stream, $peer] = $this->silentPeer("a\nb");
        $body = $this->body($stream);
        $lines = $body->lines(status: 200, headers: []);

        try {
            self::assertSame("a\n", $lines->current());

            try {
                $lines->next();
                self::fail('the connection is still open');
            } catch (TransportErrorException $failure) {
                self::assertStringEndsWith('the response body could not be read.', $failure->getMessage());
            }

            $this->expectException(TransportErrorException::class);
            $this->expectExceptionMessage('the response body could not be read');
            fwrite($peer, 'c');
            $body->read(method: 'GET', status: 200, headers: []);
        } finally {
            fclose($stream);
            fclose($peer);
        }
    }

    /**
     * A connection that has no more to give now, and is open.
     *
     * @return array{resource, resource}
     */
    private function silentPeer(string $content): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        self::assertIsArray($pair);
        [$stream, $peer] = $pair;
        stream_set_blocking($stream, false);
        fwrite($peer, $content);

        return [$stream, $peer];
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
    private function body($stream, int $limit = 1024): HttpResponseBody
    {
        return new HttpResponseBody(stream: $stream, service: 'svc', timeout: 1.0, limit: $limit);
    }
}
