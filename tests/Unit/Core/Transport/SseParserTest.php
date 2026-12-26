<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Transport;

use KaririCode\ServiceClient\Core\Transport\SseParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SseParserTest extends TestCase
{
    /** @return iterable<string, array{list<string>, list<array{string, string, string|null}>}> */
    public static function streams(): iterable
    {
        yield 'one message' => [["data: hello\n", "\n"], [['message', 'hello', null]]];
        yield 'data lines join with line feeds' => [['data: one', 'data: two', ''], [['message', "one\ntwo", null]]];
        yield 'event type' => [['event: price', 'data: 42', ''], [['price', '42', null]]];
        yield 'the type resets after each event' => [['event: price', 'data: 1', '', 'data: 2', ''], [['price', '1', null], ['message', '2', null]]];
        yield 'the last event id persists' => [['id: 7', 'data: a', '', 'data: b', ''], [['message', 'a', '7'], ['message', 'b', '7']]];
        yield 'an empty id resets it' => [['id: 7', 'data: a', '', 'id', 'data: b', ''], [['message', 'a', '7'], ['message', 'b', '']]];
        yield 'an id with NUL is ignored' => [['id: 7', 'data: a', '', "id: 8\0", 'data: b', ''], [['message', 'a', '7'], ['message', 'b', '7']]];
        yield 'a NUL id cannot establish an id and zero is valid' => [["id: bad\0", 'data: a', '', 'id: 0', 'data: b', ''], [['message', 'a', null], ['message', 'b', '0']]];
        yield 'no space after the colon' => [['data:compact', 'event:tick', ''], [['tick', 'compact', null]]];
        yield 'only one space is dropped' => [['data:  two spaces', ''], [['message', ' two spaces', null]]];
        yield 'a colon in the value' => [['data: a:b:c', ''], [['message', 'a:b:c', null]]];
        yield 'comments are ignored' => [[': heartbeat', 'data: x', ': more', ''], [['message', 'x', null]]];
        yield 'a field without a colon has an empty value' => [['data', ''], [['message', '', null]]];
        yield 'empty data lines keep their line feeds' => [['data:', 'data:', ''], [['message', "\n", null]]];
        yield 'an event without data is not dispatched' => [['event: ping', '', 'data: x', ''], [['message', 'x', null]]];
        yield 'retry and unknown fields are ignored' => [['retry: 3000', 'foo: bar', 'data: x', ''], [['message', 'x', null]]];
        yield 'CRLF line endings' => [["data: a\r\n", "\r\n", "data: b\r\n", "\r\n"], [['message', 'a', null], ['message', 'b', null]]];
        yield 'a byte order mark before the first line' => [["\u{FEFF}data: x", ''], [['message', 'x', null]]];
        yield 'a byte order mark later is data' => [['data: x', '', "data: \u{FEFF}y", ''], [['message', 'x', null], ['message', "\u{FEFF}y", null]]];
        yield 'an unfinished event at the end is dropped' => [['data: done', '', 'data: cut'], [['message', 'done', null]]];
        yield 'blank lines alone dispatch nothing' => [['', '', ''], []];
        yield 'an empty event type means message' => [['event:', 'data: x', ''], [['message', 'x', null]]];
    }

    /**
     * @param list<string>                                  $lines
     * @param list<array{string, string, string|null}> $expected
     */
    #[DataProvider('streams')]
    #[Test]
    public function interpretsTheStreamAsTheStandardDoes(array $lines, array $expected): void
    {
        self::assertSame($expected, iterator_to_array(new SseParser()->events($lines), false));
    }

    #[Test]
    public function aLargeEventRetainsEveryDataLineInOrder(): void
    {
        $lines = (static function (): \Generator {
            for ($i = 0; $i < 16_000; ++$i) {
                yield 'data: ' . str_repeat('x', 64) . "\n";
            }

            yield "\n";
        })();
        $events = iterator_to_array(new SseParser()->events($lines), false);
        self::assertSame([['message', str_repeat(str_repeat('x', 64) . "\n", 15_999) . str_repeat('x', 64), null]], $events);
    }

    #[Test]
    public function readsLinesLazily(): void
    {
        /** @var \ArrayObject<int, string> $read */
        $read = new \ArrayObject();
        $lines = (static function () use ($read): \Generator {
            foreach (['data: 1', '', 'data: 2', ''] as $line) {
                $read->append($line);

                yield $line;
            }
        })();

        $events = new SseParser()->events($lines);

        self::assertSame(['message', '1', null], $events->current());
        self::assertSame(['data: 1', ''], $read->getArrayCopy(), 'the second event is not read yet');
    }
}
