<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Conformance;

use KaririCode\ServiceClient\Core\Transport\HttpTransport;
use KaririCode\ServiceClient\Core\Transport\SseTransport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Tests\Integration\RawServer;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * RFC 9112 §8, incomplete messages: every way in which an answer can stop or
 * stall between the first byte of its status line and the last byte of its
 * body, for a unary call and an event stream, over plain TCP and TLS. The
 * caller gets the whole answer or a failure, never a part that looks like an
 * answer. The class waits for many timeouts, too many to repeat for each
 * mutant: the unit tests of the same rules are the ones mutation runs.
 */
final class InterruptedAnswerTest extends TestCase
{
    /** The header section of every answer; the ":" inside the values makes the rest of a cut line look like a header. */
    private const string HEAD = "HTTP/1.1 200 OK\r\nDate: Mon, 28 Dec 2026 10:00:00 GMT\r\n";

    private const string EVENTS = "data: 100000\n\ndata: next\n\n";

    /** @var array<string, RawServer> */
    private static array $servers = [];

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::$servers = ['tcp' => RawServer::start(), 'tls' => RawServer::startTls()->trust()];
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        foreach (self::$servers as $server) {
            $server->stop();
        }

        self::$servers = [];
    }

    /** @return iterable<string, array{string, Protocol, string}> network, protocol and the whole answer */
    public static function answersWithAStatedEnd(): iterable
    {
        $answers = [
            'a body with a length' => [Protocol::Http, self::HEAD . "Content-Length: 11\r\n\r\nhello world"],
            'a body in chunks' => [Protocol::Http, self::HEAD . "Transfer-Encoding: chunked\r\n\r\n5;a=b\r\nhello\r\n6\r\n world\r\n0\r\n\r\n"],
            'events with a length' => [Protocol::Sse, self::HEAD . "Content-Type: text/event-stream\r\nContent-Length: 26\r\n\r\n" . self::EVENTS],
            'events in chunks' => [Protocol::Sse, self::HEAD . "Content-Type: text/event-stream\r\nTransfer-Encoding: chunked\r\n\r\n9\r\ndata: 100\r\n5\r\n000\n\n\r\nC\r\ndata: next\n\n\r\n0\r\n\r\n"],
        ];

        foreach (['tcp', 'tls'] as $network) {
            foreach ($answers as $name => [$protocol, $answer]) {
                yield "{$name}, over {$network}" => [$network, $protocol, $answer];
            }
        }
    }

    #[Test]
    #[DataProvider('answersWithAStatedEnd')]
    #[Group('fail-closed')]
    public function anAnswerCutAfterAnyByteIsAFailure(string $network, Protocol $protocol, string $answer): void
    {
        // The trailer section after the last chunk is not part of the body.
        $end = str_ends_with($answer, "0\r\n\r\n") ? strlen($answer) - 2 : strlen($answer);

        // A TLS handshake takes longer than the rest of the exchange.
        $step = $network === 'tls' ? 3 : 1;

        for ($length = 1; $length < $end; $length += $step) {
            $outcome = $this->outcome($network, $protocol, RawServer::answer(parts: [substr($answer, 0, $length)], abrupt: $length % 2 === 0));

            self::assertSame(TransportErrorException::class, $outcome, 'cut after ' . json_encode(substr($answer, 0, $length)));
        }

        self::assertSame($this->whole($protocol), $this->outcome($network, $protocol, RawServer::answer([$answer])));
    }

    /** @return iterable<string, array{string, Protocol, list<string>}> network, protocol and the answer around its pause */
    public static function answersWithAPause(): iterable
    {
        foreach (['tcp', 'tls'] as $network) {
            foreach ([Protocol::Http, Protocol::Sse] as $protocol) {
                $head = self::HEAD . ($protocol === Protocol::Sse ? "Content-Type: text/event-stream\r\n" : '');
                [$first, $second, $length] = $protocol === Protocol::Sse ? ["data: 100", "000\n\ndata: next\n\n", 26] : ['hello', ' world', 11];
                $lengthLine = "Content-Length: {$length}\r\n";
                $chunks = [dechex(strlen($first)) . "\r\n{$first}\r\n", dechex(strlen($second)) . "\r\n{$second}\r\n0\r\n\r\n"];

                $answers = [
                    'inside the protocol' => ['HT', substr($head, 2) . $lengthLine . "\r\n" . $first . $second],
                    'inside the status' => ['HTTP/1.1 20', substr($head, 11) . $lengthLine . "\r\n" . $first . $second],
                    'after the status' => ['HTTP/1.1 200', substr($head, 12) . $lengthLine . "\r\n" . $first . $second],
                    'after the status line' => ["HTTP/1.1 200 OK\r\n", substr($head, 17) . $lengthLine . "\r\n" . $first . $second],
                    'after an interim status line' => ["HTTP/1.1 103 Early Hints\r\n", "Link: </a>\r\n\r\n" . $head . $lengthLine . "\r\n" . $first . $second],
                    'after an interim answer' => ["HTTP/1.1 103 Early Hints\r\nLink: </a>\r\n\r\nHT", substr($head, 2) . $lengthLine . "\r\n" . $first . $second],
                    'inside a header name' => [$head . 'X-Part', "ial: yes\r\n" . $lengthLine . "\r\n" . $first . $second],
                    'inside a header value, before a colon' => [$head . 'X-Time: 10', ":00:00\r\n" . $lengthLine . "\r\n" . $first . $second],
                    'inside the length' => [$head . substr($lengthLine, 0, -3), substr($lengthLine, -3) . "\r\n" . $first . $second],
                    'before the end of a header line' => [$head . rtrim($lengthLine), "\r\nX-Late: 1\r\n\r\n" . $first . $second],
                    'inside the end of a header line' => [$head . rtrim($lengthLine) . "\r", "\nX-Late: 1\r\n\r\n" . $first . $second],
                    'between two headers' => [$head . $lengthLine, "X-Late: 1\r\n\r\n" . $first . $second],
                    'before the blank line' => [$head . $lengthLine, "\r\n" . $first . $second],
                    'inside the blank line' => [$head . $lengthLine . "\r", "\n" . $first . $second],
                    'before a body with a length' => [$head . $lengthLine . "\r\n", $first . $second],
                    'inside a body with a length' => [$head . $lengthLine . "\r\n" . $first, $second],
                    'before the first chunk' => [$head . "Transfer-Encoding: chunked\r\n\r\n", $chunks[0] . $chunks[1]],
                    'inside a chunk size line' => [$head . "Transfer-Encoding: chunked\r\n\r\n" . substr($chunks[0], 0, 2), substr($chunks[0], 2) . $chunks[1]],
                    'inside a chunk' => [$head . "Transfer-Encoding: chunked\r\n\r\n" . substr($chunks[0], 0, 5), substr($chunks[0], 5) . $chunks[1]],
                    'between two chunks' => [$head . "Transfer-Encoding: chunked\r\n\r\n" . $chunks[0], $chunks[1]],
                    'before the last chunk' => [$head . "Transfer-Encoding: chunked\r\n\r\n" . $chunks[0] . substr($chunks[1], 0, -5), "0\r\n\r\n"],
                    'inside a body without a stated end' => [$head . "\r\n" . $first, $second],
                ];

                foreach ($answers as $name => $parts) {
                    yield "{$name}, {$protocol->name} over {$network}" => [$network, $protocol, $parts];
                }
            }
        }
    }

    /**
     * The rest arrives after one timeout and before a second one: a reader that goes on after a read
     * that timed out takes the two parts for two lines, or the late headers for the body.
     *
     * @param list<string> $parts
     */
    #[Test]
    #[DataProvider('answersWithAPause')]
    #[Group('fail-closed')]
    public function anAnswerThatStallsAndGoesOnIsATimeoutOrWhole(string $network, Protocol $protocol, array $parts): void
    {
        $outcome = $this->outcome($network, $protocol, RawServer::answer(parts: $parts, pauseMs: 100), timeout: 0.06);

        self::assertContains($outcome, [TimeoutException::class, $this->whole($protocol)]);
    }

    /** @param list<string> $parts */
    #[Test]
    #[DataProvider('answersWithAPause')]
    #[Group('fail-closed')]
    public function anAnswerThatNeverGoesOnIsATimeout(string $network, Protocol $protocol, array $parts): void
    {
        self::assertSame(TimeoutException::class, $this->outcome($network, $protocol, RawServer::answer(parts: [$parts[0]], keepOpen: true), timeout: 0.03));
    }

    #[Test]
    #[DataProvider('answersWithAStatedEnd')]
    public function pausesShorterThanTheTimeoutAreNotAFailureEvenWhenTheirSumIsLonger(string $network, Protocol $protocol, string $answer): void
    {
        $parts = str_split($answer, intdiv(strlen($answer), 8) + 1);

        self::assertSame($this->whole($protocol), $this->outcome($network, $protocol, RawServer::answer(parts: $parts, pauseMs: 45), timeout: 0.25));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aConnectionClosedWithoutAByteFailedToConnect(): void
    {
        foreach (['tcp', 'tls'] as $network) {
            self::assertSame(ConnectionFailedException::class, $this->outcome($network, Protocol::Http, RawServer::answer(parts: [])));
        }
    }

    /** What the whole answer gives: its body, or the data of its events. */
    private function whole(Protocol $protocol): string
    {
        return $protocol === Protocol::Sse ? '100000|next' : 'hello world';
    }

    /**
     * The body, the data of the events or the class of the failure. Events that arrive before a failure must be whole.
     *
     * @param array<string, string> $answer the header RawServer::answer() gives
     */
    private function outcome(string $network, Protocol $protocol, array $answer, float $timeout = 5.0): string
    {
        $request = new ServiceRequest(service: 'svc', method: 'GET', protocol: $protocol, headers: $answer, metadata: ['_endpoint' => self::$servers[$network]->uri])->withTimeout($timeout);
        $events = [];

        try {
            if ($protocol === Protocol::Http) {
                $body = new HttpTransport()->send($request)->body;
                self::assertIsString($body);

                return $body;
            }

            foreach (new SseTransport()->stream($request) as $event) {
                self::assertIsString($event->body);
                $events[] = $event->body;
                self::assertStringStartsWith(implode('|', $events) . '|', $this->whole($protocol) . '|');
            }
        } catch (TransportException $failure) {
            return $failure::class;
        }

        return implode('|', $events);
    }
}
