<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Integration;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Core\Transport\SseTransport;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** SseTransport against PHP's built-in web server. */
final class SseTransportTest extends TestCase
{
    private static LocalServer $server;

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::$server = LocalServer::start();
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    #[Test]
    public function streamsTheEventsOfTheResponse(): void
    {
        $events = iterator_to_array(new SseTransport()->stream($this->request('/sse')), false);

        self::assertSame(
            [['price', '1', null], ['message', "line one\nline two", '2'], ['message', 'last', '2']],
            array_map(static fn(ServiceResponse $event): array => [$event->metadata['event_type'], $event->body, $event->metadata['last_event_id']], $events),
        );
        self::assertSame([200, 200, 200], array_map(static fn(ServiceResponse $event): int => $event->statusCode, $events));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aStatusOutside2xxFailsTheStream(): void
    {
        try {
            iterator_to_array(new SseTransport()->stream($this->request('/status/404')));
            self::fail('the stream must be refused');
        } catch (TransportException $exception) {
            self::assertSame(6421, $exception->getCode());
            self::assertSame('[SC_6421] Service "events" answered the stream request with status 404.', $exception->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aResponseThatIsNotAnEventStreamFails(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6420);
        $this->expectExceptionMessage('the response is not a text/event-stream');

        iterator_to_array(new SseTransport()->stream($this->request('/sse-html')));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aResponseWithoutAContentTypeFails(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('the response is not a text/event-stream');

        iterator_to_array(new SseTransport()->stream($this->request('/sse-untyped')));
    }

    #[Test]
    #[Group('fail-closed')]
    public function silenceLongerThanTheTimeoutFails(): void
    {
        $received = [];

        try {
            foreach (new SseTransport()->stream($this->request('/sse-slow')->withTimeout(0.5)) as $event) {
                $received[] = $event->body;
            }

            self::fail('the stream must time out');
        } catch (TransportException $exception) {
            self::assertSame(6411, $exception->getCode());
        }

        self::assertNotContains('second', $received);
    }

    private function request(string $path): ServiceRequest
    {
        return new ServiceRequest(service: 'events', method: 'GET', protocol: Protocol::Sse, metadata: ['_endpoint' => 'http://127.0.0.1:' . self::$server->port, 'path' => $path]);
    }
}
