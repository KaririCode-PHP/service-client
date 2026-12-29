<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Integration;

use KaririCode\ServiceClient\Core\Interceptor\AuthInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\RetryInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\TracingInterceptor;
use KaririCode\ServiceClient\Core\MapServiceResolver;
use KaririCode\ServiceClient\Core\ServiceClient;
use KaririCode\ServiceClient\Core\ServiceClientFactory;
use KaririCode\ServiceClient\Core\Transport\SseTransport;
use KaririCode\ServiceClient\Core\TransportRegistry;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\Exception\StreamRejectedException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Actual HTTP, not a mocked stream wrapper. Acceptance controls for ADR-013. */
final class PostEventStreamTest extends TestCase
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
    public function sendsJsonPostUsingTheExistingHttpBoundary(): void
    {
        $events = iterator_to_array($this->client()->stream(ServiceRequest::ssePost('provider', '/sse-inspect', ['prompt' => 'synthetic'])), false);
        self::assertCount(1, $events);
        self::assertSame(['method' => 'POST', 'body' => '{"prompt":"synthetic"}', 'content_type' => 'application/json'], $events[0]->json());
    }

    #[Test]
    public function preservesExplicitContentTypeAndRawBody(): void
    {
        $request = ServiceRequest::ssePost('provider', '/sse-inspect', 'raw')->withHeaders(['Content-Type' => 'text/plain']);
        $events = iterator_to_array($this->client()->stream($request), false);
        self::assertCount(1, $events);
        self::assertSame(['method' => 'POST', 'body' => 'raw', 'content_type' => 'text/plain'], $events[0]->json());
    }

    #[Test]
    public function aNullPostPayloadSendsNoBodyOrInventedContentType(): void
    {
        $events = iterator_to_array($this->client()->stream(ServiceRequest::ssePost('provider', '/sse-inspect', null)), false);
        self::assertCount(1, $events);
        self::assertSame(['method' => 'POST', 'body' => '', 'content_type' => null], $events[0]->json());
    }

    #[Test]
    #[Group('fail-closed')]
    public function disabledPostCannotSilentlyReachTheServerAsGet(): void
    {
        $this->expectException(RequestException::class);
        $this->expectExceptionCode(6471);
        iterator_to_array($this->client(null)->stream(ServiceRequest::ssePost('provider', '/sse-inspect', [])));
    }

    #[Test]
    #[Group('fail-closed')]
    public function malformedJsonCannotBeSent(): void
    {
        $this->expectException(RequestException::class);
        $this->expectExceptionCode(6431);
        iterator_to_array($this->client()->stream(ServiceRequest::ssePost('provider', '/sse-inspect', ['number' => INF])));
    }

    #[Test]
    #[Group('fail-closed')]
    public function unsupportedMethodCannotBeDowngradedToGet(): void
    {
        $request = new ServiceRequest(service: 'provider', method: 'DELETE', protocol: Protocol::Sse, metadata: ['path' => '/sse-inspect']);
        $this->expectException(RequestException::class);
        $this->expectExceptionCode(6471);
        iterator_to_array($this->client()->stream($request));
    }

    /** @return iterable<array{int}> */
    public static function invalidLimits(): iterable
    {
        yield [0];
        yield [-1];
        yield [PHP_INT_MAX - 1];
        yield [PHP_INT_MAX];
    }

    #[Test]
    #[DataProvider('invalidLimits')]
    #[Group('fail-closed')]
    public function rejectsInvalidByteBudgets(int $limit): void
    {
        $this->expectException(ConfigurationException::class);
        new SseTransport(maxPostResponseBytes: $limit);
    }

    #[Test]
    public function exactRawByteBudgetIncludesCommentsAndFraming(): void
    {
        $size = strlen(": ignored\n\ndata: x\n\n");
        $events = iterator_to_array($this->client($size)->stream(ServiceRequest::ssePost('provider', '/sse-byte-boundary', [])), false);
        self::assertCount(1, $events);
        self::assertSame('x', $events[0]->body);
    }

    #[Test]
    public function aLargeConfiguredCeilingDoesNotPreallocateTheResponse(): void
    {
        $events = iterator_to_array($this->client(PHP_INT_MAX - 2)->stream(ServiceRequest::ssePost('provider', '/sse-byte-boundary', [])), false);
        self::assertCount(1, $events);
        self::assertSame('x', $events[0]->body);
    }

    #[Test]
    public function anEventMayCrossMultipleReadChunksWithinTheCeiling(): void
    {
        $size = strlen('data: ') + 1_048_576 + strlen("\n\n");
        $events = iterator_to_array($this->client($size)->stream(ServiceRequest::ssePost('provider', '/sse-many-bytes', [])), false);
        self::assertCount(1, $events);
        self::assertSame(str_repeat('x', 1_048_576), $events[0]->body);
    }

    /** @return iterable<array{string, int}> */
    public static function oversizedResponses(): iterable
    {
        yield ['/sse-byte-boundary', strlen(": ignored\n\ndata: x\n\n") - 1];
        yield ['/sse-many-bytes', 64];
    }

    #[Test]
    #[DataProvider('oversizedResponses')]
    #[Group('fail-closed')]
    public function rejectsOversizedStreamBeforeAnIncompleteEventCanEscape(string $path, int $limit): void
    {
        $events = $this->client($limit)->stream(ServiceRequest::ssePost('provider', $path, []));
        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6422);
        self::assertFalse($events->valid());
    }

    /** @return iterable<array{string}> */
    public static function invalidMediaTypes(): iterable
    {
        yield ['/sse-pseudo-media'];
        yield ['/sse-ambiguous-media'];
        yield ['/sse-split-quoted-media'];
        yield ['/sse-split-quoted-media-case'];
        yield ['/sse-malformed-media'];
        yield ['/sse-untyped'];
    }

    #[Test]
    #[DataProvider('invalidMediaTypes')]
    #[Group('fail-closed')]
    public function rejectsPseudoOrAmbiguousMediaType(string $path): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6420);
        iterator_to_array($this->client()->stream(ServiceRequest::ssePost('provider', $path, [])));
    }

    /** @return iterable<array{string}> */
    public static function validQuotedMediaTypes(): iterable
    {
        yield ['/sse-quoted-media'];
        yield ['/sse-escaped-media'];
    }

    #[Test]
    #[DataProvider('validQuotedMediaTypes')]
    public function aQuotedParameterMayContainAComma(string $path): void
    {
        $events = iterator_to_array($this->client()->stream(ServiceRequest::ssePost('provider', $path, [])), false);
        self::assertCount(1, $events);
        self::assertSame('valid', $events[0]->body);
    }

    #[Test]
    #[Group('fail-closed')]
    public function completedEventsRemainDistinctFromAnOverLimitFollowingEvent(): void
    {
        $limit = strlen("event: price\ndata: 1\n\n");
        $stream = $this->client($limit)->stream(ServiceRequest::ssePost('provider', '/sse', []));
        self::assertTrue($stream->valid());
        self::assertSame('1', $stream->current()->body);
        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6422);
        $stream->next();
    }

    #[Test]
    #[Group('fail-closed')]
    public function postStreamIdleTimeoutDoesNotAdmitASecondEvent(): void
    {
        $received = [];
        try {
            foreach ($this->client()->stream(ServiceRequest::ssePost('provider', '/sse-slow', [])->withTimeout(0.5)) as $event) {
                $received[] = $event->body;
            }
            self::fail('A silent peer must be refused.');
        } catch (TransportException $exception) {
            self::assertSame(6411, $exception->getCode());
        }
        self::assertNotContains('second', $received);
    }

    #[Test]
    #[Group('fail-closed')]
    public function redirectDoesNotFollow(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6421);
        $this->expectExceptionMessage('status 302');
        iterator_to_array($this->client()->stream(ServiceRequest::ssePost('provider', '/redirect', [])));
    }

    #[Test]
    public function doesNotDispatchUntilIteratedAndDoesNotReplayAnInterruptedStream(): void
    {
        $key = bin2hex(random_bytes(8));
        $file = sys_get_temp_dir() . '/kariricode-sc-stream-' . $key;

        try {
            $stream = $this->client()->stream(ServiceRequest::ssePost('provider', '/sse-post-once?key=' . $key, []));
            self::assertFileDoesNotExist($file);
            $events = iterator_to_array($stream, false);
            self::assertSame(['whole'], array_map(static fn(ServiceResponse $event): mixed => $event->body, $events));
            self::assertSame('1', file_get_contents($file));
        } finally {
            @unlink($file);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function serviceUnavailableDoesNotEnterUnaryRetry(): void
    {
        $key = bin2hex(random_bytes(8));
        $file = sys_get_temp_dir() . '/kariricode-sc-stream-' . $key;

        try {
            iterator_to_array($this->client()->stream(ServiceRequest::ssePost('provider', '/sse-post-once?status=503&key=' . $key, [])));
            self::fail('A non-successful opening must be refused.');
        } catch (StreamRejectedException $exception) {
            self::assertSame(503, $exception->status);
            self::assertSame('1', file_get_contents($file));
        } finally {
            @unlink($file);
        }
    }

    #[Test]
    public function streamHeadersReachThePostTransport(): void
    {
        $request = ServiceRequest::ssePost('provider', '/sse-policy', []);
        $events = iterator_to_array($this->client()->stream($request), false);
        self::assertCount(1, $events);
        self::assertSame('accepted', $events[0]->body);
        self::assertArrayHasKey('trace_id', $events[0]->metadata);
    }

    private function client(?int $limit = 1024): ServiceClient
    {
        $resolver = new MapServiceResolver();
        $resolver->register('provider', new ServiceEndpoint(host: '127.0.0.1', port: self::$server->port, protocol: Protocol::Sse, tls: false));
        $transports = new TransportRegistry();
        $transports->registerStreamingTransport(new SseTransport(maxPostResponseBytes: $limit));

        return ServiceClientFactory::create()->withResolver($resolver)->withTransports($transports)
            ->addGlobalStreamInterceptor(AuthInterceptor::apiKey('present', 'X-Stream-Probe'))
            ->addGlobalStreamInterceptor(TracingInterceptor::w3c())
            ->addGlobalInterceptor(new RetryInterceptor(maxAttempts: 3))->build();
    }
}
