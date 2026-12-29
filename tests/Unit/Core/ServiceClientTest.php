<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core;

use Closure;
use KaririCode\ServiceClient\Contract\BidirectionalTransport;
use KaririCode\ServiceClient\Contract\Channel;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\StreamingTransport;
use KaririCode\ServiceClient\Contract\StreamInterceptor;
use KaririCode\ServiceClient\Core\InterceptorPipeline;
use KaririCode\ServiceClient\Core\MapServiceResolver;
use KaririCode\ServiceClient\Core\ServiceClient;
use KaririCode\ServiceClient\Core\ServiceClientFactory;
use KaririCode\ServiceClient\Core\ServiceConfiguration;
use KaririCode\ServiceClient\Core\TransportRegistry;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Core\Interceptor\RetryInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\TracingInterceptor;
use KaririCode\ServiceClient\Tests\Unit\Double\FakeChannel;
use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
use KaririCode\ServiceClient\ValueObject\Backoff;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ServiceClientTest extends TestCase
{
    /** @var list<string> */
    private array $order = [];

    #[Test]
    public function aCallResolvesTheEndpointAndAddsItsMetadata(): void
    {
        $transport = RecordingTransport::answering(200, '{"ok":true}');
        $client = $this->client($transport, new ServiceEndpoint(host: 'api.example.com', port: 8443, protocol: Protocol::Http));

        $result = $client->call(ServiceRequest::http('payments', 'POST', '/charges', ['amount' => 100]));

        self::assertSame(200, $result->response->statusCode);
        self::assertSame(1, $result->attemptCount);
        self::assertNull($result->traceId);
        self::assertGreaterThan(0.0, $result->totalDurationMs);
        $sent = $transport->last();
        self::assertSame('https://api.example.com:8443', $sent->metadata['_endpoint']);
        self::assertSame('api.example.com', $sent->metadata['_host']);
        self::assertSame(8443, $sent->metadata['_port']);
        self::assertTrue($sent->metadata['_tls']);
        self::assertSame('/charges', $sent->metadata['path']);
        self::assertNull($sent->timeoutSeconds);
    }

    #[Test]
    #[Group('fail-closed')]
    public function hostEndpointOverridesCallerSuppliedTransportMetadata(): void
    {
        $transport = RecordingTransport::answering(200, 'ok');
        $endpoint = new ServiceEndpoint(host: 'trusted.internal', port: 8443, protocol: Protocol::Http);
        $request = ServiceRequest::http('payments', 'GET', '/charges')->withMetadata([
            '_endpoint' => 'http://untrusted.invalid',
            '_host' => 'untrusted.invalid',
            '_port' => 80,
            '_tls' => false,
        ]);

        $this->client($transport, $endpoint)->call($request);

        $sent = $transport->last()->metadata;
        self::assertSame('https://trusted.internal:8443', $sent['_endpoint']);
        self::assertSame('trusted.internal', $sent['_host']);
        self::assertSame(8443, $sent['_port']);
        self::assertTrue($sent['_tls']);
    }

    #[Test]
    public function aConfigurationTakesPrecedenceOverTheResolver(): void
    {
        $transport = new RecordingTransport();
        $configured = new ServiceEndpoint(host: 'configured.internal', port: 443, protocol: Protocol::Http);
        $client = new ServiceClient(
            resolver: $this->resolver(new ServiceEndpoint(host: 'resolved.internal', port: 443, protocol: Protocol::Http)),
            transports: $this->registry($transport),
            globalPipeline: new InterceptorPipeline(),
            configurations: ['payments' => new ServiceConfiguration(endpoint: $configured)],
        );

        $client->call(ServiceRequest::http('payments', 'GET', '/'));

        self::assertSame('https://configured.internal', $transport->last()->metadata['_endpoint']);
    }

    #[Test]
    public function theServiceDefaultTimeoutAppliesOnlyToRequestsWithoutOne(): void
    {
        $transport = new RecordingTransport();
        $client = new ServiceClient(
            resolver: new MapServiceResolver(),
            transports: $this->registry($transport),
            globalPipeline: new InterceptorPipeline(),
            configurations: ['payments' => new ServiceConfiguration(endpoint: new ServiceEndpoint(host: 'p.internal', port: 443, protocol: Protocol::Http), defaultTimeoutSeconds: 2.0)],
        );

        $client->call(ServiceRequest::http('payments', 'GET', '/'));
        $client->call(ServiceRequest::http('payments', 'GET', '/')->withTimeout(9.0));

        self::assertSame(2.0, $transport->requests[0]->timeoutSeconds);
        self::assertSame(9.0, $transport->requests[1]->timeoutSeconds);
    }

    #[Test]
    public function theTransportGetsTheWholeRequestWithItsEndpointAndDefaultTimeout(): void
    {
        $transport = new RecordingTransport();
        $client = new ServiceClient(
            resolver: new MapServiceResolver(),
            transports: $this->registry($transport),
            globalPipeline: new InterceptorPipeline(),
            configurations: ['payments' => new ServiceConfiguration(endpoint: new ServiceEndpoint(host: 'p.internal', port: 443, protocol: Protocol::Http), defaultTimeoutSeconds: 2.0)],
        );
        $request = new ServiceRequest(service: 'payments', method: 'PATCH', protocol: Protocol::GraphQL, payload: ['amount' => 100], headers: ['X-Order' => '7'], metadata: ['path' => '/charges/1', 'tenant' => 'acme']);

        $client->call($request);

        $endpoint = ['_endpoint' => 'https://p.internal', '_host' => 'p.internal', '_port' => 443, '_tls' => true];
        self::assertEquals($request->withMetadata($endpoint)->withTimeout(2.0), $transport->last());
    }

    #[Test]
    public function globalInterceptorsRunBeforeTheServiceInterceptors(): void
    {
        $client = new ServiceClient(
            resolver: new MapServiceResolver(),
            transports: $this->registry(new RecordingTransport()),
            globalPipeline: new InterceptorPipeline()->addInterceptor($this->recording('global')),
            configurations: ['svc' => new ServiceConfiguration(endpoint: new ServiceEndpoint(host: 's.internal', port: 443, protocol: Protocol::Http), interceptors: [$this->recording('service 1'), $this->recording('service 2')])],
        );

        $client->call(ServiceRequest::http('svc', 'GET', '/'));
        $client->call(ServiceRequest::http('svc', 'GET', '/'));

        self::assertSame(['global', 'service 1', 'service 2', 'global', 'service 1', 'service 2'], $this->order);
    }

    #[Test]
    public function theEndpointProtocolPicksTheTransport(): void
    {
        $http = RecordingTransport::answering(200, 'http');
        $graphql = new readonly class implements \KaririCode\ServiceClient\Contract\Transport {
            #[\Override]
            public function send(ServiceRequest $request): ServiceResponse
            {
                return new ServiceResponse(statusCode: 200, body: 'graphql');
            }

            #[\Override]
            public function supports(Protocol $protocol): bool
            {
                return $protocol === Protocol::GraphQL;
            }
        };
        $transports = new TransportRegistry();
        $transports->registerTransport($graphql);
        $transports->registerTransport($http);
        $client = new ServiceClient(resolver: $this->resolver(new ServiceEndpoint(host: 'g.internal', port: 443, protocol: Protocol::GraphQL)), transports: $transports, globalPipeline: new InterceptorPipeline());

        self::assertSame('graphql', $client->call(ServiceRequest::http('payments', 'POST', '/graphql'))->response->body);
    }

    #[Test]
    public function callResultReportsAttemptsAndTheTraceId(): void
    {
        $transport = new RecordingTransport(new ServiceResponse(statusCode: 503, body: null), new ServiceResponse(statusCode: 200, body: 'ok'));
        $client = ServiceClientFactory::create()
            ->withResolver($this->resolver(new ServiceEndpoint(host: 'p.internal', port: 443, protocol: Protocol::Http)))
            ->withTransports($this->registry($transport))
            ->addGlobalInterceptor(new TracingInterceptor(static fn(): string => '4bf92f3577b34da6a3ce929d0e0e4736'))
            ->addGlobalInterceptor(new RetryInterceptor(maxAttempts: 3, backoff: new Backoff(baseDelayMs: 0), sleep: static function (int $milliseconds): void {}))
            ->build();

        $result = $client->call(ServiceRequest::http('payments', 'GET', '/'));

        self::assertSame(2, $result->attemptCount);
        self::assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $result->traceId);
        self::assertCount(2, $transport->requests);
    }

    #[Test]
    public function metadataOfTheWrongTypeIsIgnored(): void
    {
        $client = $this->client(new RecordingTransport(new ServiceResponse(statusCode: 200, body: null, metadata: ['attempts' => '2', 'trace_id' => 42])), new ServiceEndpoint(host: 'p.internal', port: 443, protocol: Protocol::Http));

        $result = $client->call(ServiceRequest::http('payments', 'GET', '/'));

        self::assertSame(1, $result->attemptCount);
        self::assertNull($result->traceId);
    }

    #[Test]
    public function anUnknownServiceFailsBeforeAnyTransport(): void
    {
        $transport = new RecordingTransport();
        $client = new ServiceClient(resolver: new MapServiceResolver(), transports: $this->registry($transport), globalPipeline: new InterceptorPipeline());

        try {
            $client->call(ServiceRequest::http('ghost', 'GET', '/'));
            self::fail('the service is unknown');
        } catch (ConfigurationException $exception) {
            self::assertSame(6401, $exception->getCode());
            self::assertSame([], $transport->requests);
        }
    }

    #[Test]
    public function aStreamRunsTheStreamInterceptorsAroundTheStreamingTransport(): void
    {
        $streaming = new class implements StreamingTransport {
            public ?ServiceRequest $request = null;

            #[\Override]
            public function stream(ServiceRequest $request): \Generator
            {
                $this->request = $request;

                yield new ServiceResponse(statusCode: 200, body: 'tick');
                yield new ServiceResponse(statusCode: 200, body: 'tock');
            }

            #[\Override]
            public function supports(Protocol $protocol): bool
            {
                return $protocol === Protocol::Sse;
            }
        };
        $transports = new TransportRegistry();
        $transports->registerStreamingTransport($streaming);
        $client = ServiceClientFactory::create()
            ->withResolver($this->resolver(new ServiceEndpoint(host: 'events.internal', port: 443, protocol: Protocol::Sse)))
            ->withTransports($transports)
            ->addGlobalStreamInterceptor(new readonly class implements StreamInterceptor {
                #[\Override]
                public function interceptStream(ServiceRequest $request, callable $next): \Generator
                {
                    foreach ($next($request) as $event) {
                        yield new ServiceResponse(statusCode: $event->statusCode, body: strtoupper(is_string($event->body) ? $event->body : ''));
                    }
                }
            })
            ->build();

        $bodies = array_map(static fn(ServiceResponse $event): mixed => $event->body, iterator_to_array($client->stream(ServiceRequest::sse('events', '/stream')), false));

        self::assertSame(['TICK', 'TOCK'], $bodies);
        self::assertSame('https://events.internal', $streaming->request?->metadata['_endpoint']);
    }

    #[Test]
    public function serviceStreamInterceptorsRunAfterTheGlobalOnes(): void
    {
        $streaming = new readonly class implements StreamingTransport {
            #[\Override]
            public function stream(ServiceRequest $request): \Generator
            {
                yield new ServiceResponse(statusCode: 200, body: 'x');
            }

            #[\Override]
            public function supports(Protocol $protocol): bool
            {
                return true;
            }
        };
        $transports = new TransportRegistry();
        $transports->registerStreamingTransport($streaming);
        $wrap = static fn(string $tag): StreamInterceptor => new readonly class ($tag) implements StreamInterceptor {
            public function __construct(private string $tag) {}

            #[\Override]
            public function interceptStream(ServiceRequest $request, callable $next): \Generator
            {
                foreach ($next($request) as $event) {
                    yield new ServiceResponse(statusCode: 200, body: $this->tag . '(' . (is_string($event->body) ? $event->body : '') . ')');
                }
            }
        };
        $client = new ServiceClient(
            resolver: new MapServiceResolver(),
            transports: $transports,
            globalPipeline: new InterceptorPipeline()->addStreamInterceptor($wrap('global')),
            configurations: ['events' => new ServiceConfiguration(endpoint: new ServiceEndpoint(host: 'e.internal', port: 443, protocol: Protocol::Sse), streamInterceptors: [$wrap('service 1'), $wrap('service 2')])],
        );

        self::assertSame('global(service 1(service 2(x)))', $client->stream(ServiceRequest::sse('events', '/'))->current()->body);
    }

    #[Test]
    public function connectReturnsTheChannelAndTheInterceptorsSeeTheOpening(): void
    {
        $channel = new FakeChannel();
        /** @var \ArrayObject<int, int> $seen */
        $seen = new \ArrayObject();
        $client = $this->connectingClient($this->opening($channel), new readonly class ($seen) implements Interceptor {
            /** @param \ArrayObject<int, int> $seen */
            public function __construct(private \ArrayObject $seen) {}

            #[\Override]
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                $response = $next($request->withHeaders(['Authorization' => 'Bearer t']));
                $this->seen->append($response->statusCode);
                $this->seen->append($response->metadata === ['channel_open' => true] ? 1 : 0);

                return $response;
            }
        });

        self::assertSame($channel, $client->connect(ServiceRequest::websocket('chat', '/ws')));
        self::assertSame([101, 1], $seen->getArrayCopy(), 'a 101 with channel_open metadata');
    }

    #[Test]
    public function anInterceptorThatAnswersWithoutOpeningFailsTheConnection(): void
    {
        $client = $this->connectingClient($this->opening(new FakeChannel()), new readonly class implements Interceptor {
            #[\Override]
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                return new ServiceResponse(statusCode: 403, body: null);
            }
        });

        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6410);
        $this->expectExceptionMessage('an interceptor answered without opening the channel');

        $client->connect(ServiceRequest::websocket('chat', '/ws'));
    }

    #[Test]
    public function openingAgainClosesTheEarlierChannel(): void
    {
        $first = new FakeChannel();
        $second = new FakeChannel();
        $channels = [$first, $second];
        $transport = new class ($channels) implements BidirectionalTransport {
            /** @param list<Channel> $channels */
            public function __construct(private array $channels) {}

            #[\Override]
            public function connect(ServiceRequest $request): Channel
            {
                return array_shift($this->channels) ?? throw new \LogicException('no channel left');
            }

            #[\Override]
            public function supports(Protocol $protocol): bool
            {
                return true;
            }
        };
        $twice = new readonly class implements Interceptor {
            #[\Override]
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                $next($request);

                return $next($request);
            }
        };

        $channel = $this->connectingClient($transport, $twice)->connect(ServiceRequest::websocket('chat', '/ws'));

        self::assertSame($second, $channel);
        self::assertTrue($first->closed);
        self::assertFalse($second->closed);
    }

    #[Test]
    public function theFactoryBuildsAClientWithEmptyDefaults(): void
    {
        $client = ServiceClientFactory::create()->build();

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(6401);

        $client->call(ServiceRequest::http('any', 'GET', '/'));
    }

    #[Test]
    public function theFactoryKeepsTheServiceConfigurations(): void
    {
        $transport = new RecordingTransport();
        $client = ServiceClientFactory::create()
            ->withTransports($this->registry($transport))
            ->configureService('svc', new ServiceConfiguration(endpoint: new ServiceEndpoint(host: 'svc.internal', port: 8080, protocol: Protocol::Http, tls: false), interceptors: [$this->recording('service')]))
            ->build();

        $client->call(ServiceRequest::http('svc', 'GET', '/'));

        self::assertSame('http://svc.internal:8080', $transport->last()->metadata['_endpoint']);
        self::assertSame(['service'], $this->order);
    }

    private function record(string $name): void
    {
        $this->order[] = $name;
    }

    private function client(RecordingTransport $transport, ServiceEndpoint $endpoint): ServiceClient
    {
        return new ServiceClient(resolver: $this->resolver($endpoint), transports: $this->registry($transport), globalPipeline: new InterceptorPipeline());
    }

    private function resolver(ServiceEndpoint $endpoint): MapServiceResolver
    {
        $resolver = new MapServiceResolver();

        foreach (['payments', 'events', 'chat'] as $service) {
            $resolver->register($service, $endpoint);
        }

        return $resolver;
    }

    private function registry(RecordingTransport $transport): TransportRegistry
    {
        $registry = new TransportRegistry();
        $registry->registerTransport($transport);

        return $registry;
    }

    private function recording(string $name): Interceptor
    {
        return new readonly class ($name, $this->record(...)) implements Interceptor {
            /** @param Closure(string): void $record */
            public function __construct(private string $name, private Closure $record) {}

            #[\Override]
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                ($this->record)($this->name);

                return $next($request);
            }
        };
    }

    private function opening(Channel $channel): BidirectionalTransport
    {
        return new readonly class ($channel) implements BidirectionalTransport {
            public function __construct(private Channel $channel) {}

            #[\Override]
            public function connect(ServiceRequest $request): Channel
            {
                return $this->channel;
            }

            #[\Override]
            public function supports(Protocol $protocol): bool
            {
                return $protocol === Protocol::WebSocket;
            }
        };
    }

    private function connectingClient(BidirectionalTransport $transport, Interceptor $interceptor): ServiceClient
    {
        $transports = new TransportRegistry();
        $transports->registerBidirectionalTransport($transport);

        return new ServiceClient(
            resolver: $this->resolver(new ServiceEndpoint(host: 'chat.internal', port: 443, protocol: Protocol::WebSocket)),
            transports: $transports,
            globalPipeline: new InterceptorPipeline()->addInterceptor($interceptor),
        );
    }
}
