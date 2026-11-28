<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Core\InterceptorPipeline;
use KaririCode\ServiceClient\Core\MapServiceResolver;
use KaririCode\ServiceClient\Core\ServiceClient;
use KaririCode\ServiceClient\Core\ServiceConfiguration;
use KaririCode\ServiceClient\Core\TransportRegistry;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\TestCase;

final class ServiceClientTest extends TestCase
{
    public function testCallResolvesEndpointAndSendsViaTransport(): void
    {
        $resolver = new MapServiceResolver();
        $resolver->register('payments', new ServiceEndpoint('api.stripe.com', 443, Protocol::Http));

        $capturedRequest = null;
        $mockTransport = new class ($capturedRequest) implements Transport {
            public function __construct(private ?ServiceRequest &$captured) {}
            public function send(ServiceRequest $request): ServiceResponse
            {
                $this->captured = $request;
                return new ServiceResponse(200, '{"ok":true}');
            }
            public function supports(string $protocol): bool
            {
                return $protocol === 'Http';
            }
        };

        $transports = new TransportRegistry();
        $transports->registerTransport($mockTransport);

        $client = new ServiceClient($resolver, $transports, new InterceptorPipeline());

        $result = $client->call(ServiceRequest::http('payments', 'POST', '/charge', ['amount' => 100]));

        self::assertSame(200, $result->response->statusCode);
        self::assertNotNull($capturedRequest);
        self::assertSame('https://api.stripe.com', $capturedRequest->metadata['_endpoint']);
        self::assertGreaterThan(0.0, $result->totalDurationMs);
    }

    public function testGlobalInterceptorApplies(): void
    {
        $resolver = new MapServiceResolver();
        $resolver->register('svc', new ServiceEndpoint('localhost', 80, Protocol::Http, tls: false));

        $mockTransport = new class implements Transport {
            public function send(ServiceRequest $request): ServiceResponse
            {
                return new ServiceResponse(200, $request->headers['X-Custom'] ?? 'missing');
            }
            public function supports(string $protocol): bool { return true; }
        };

        $transports = new TransportRegistry();
        $transports->registerTransport($mockTransport);

        $headerInjector = new class implements Interceptor {
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                return $next($request->withHeaders(['X-Custom' => 'injected']));
            }
        };

        $pipeline = (new InterceptorPipeline())->addInterceptor($headerInjector);

        $client = new ServiceClient($resolver, $transports, $pipeline);
        $result = $client->call(ServiceRequest::http('svc', 'GET', '/test'));

        self::assertSame('injected', $result->response->body);
    }

    public function testPerServiceInterceptorAppendsAfterGlobal(): void
    {
        $order = [];
        $resolver = new MapServiceResolver();
        $resolver->register('svc', new ServiceEndpoint('localhost', 80, Protocol::Http, tls: false));

        $mockTransport = new class implements Transport {
            public function send(ServiceRequest $request): ServiceResponse
            {
                return new ServiceResponse(200, 'ok');
            }
            public function supports(string $protocol): bool { return true; }
        };

        $transports = new TransportRegistry();
        $transports->registerTransport($mockTransport);

        $global = new class ($order) implements Interceptor {
            public function __construct(private array &$order) {}
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                $this->order[] = 'global';
                return $next($request);
            }
        };

        $perService = new class ($order) implements Interceptor {
            public function __construct(private array &$order) {}
            public function intercept(ServiceRequest $request, callable $next): ServiceResponse
            {
                $this->order[] = 'per-service';
                return $next($request);
            }
        };

        $pipeline = (new InterceptorPipeline())->addInterceptor($global);
        $client = new ServiceClient($resolver, $transports, $pipeline);

        $endpoint = new ServiceEndpoint('localhost', 80, Protocol::Http, tls: false);
        $client->configure('svc', new ServiceConfiguration($endpoint, [$perService]));

        $client->call(ServiceRequest::http('svc', 'GET', '/test'));

        self::assertSame(['global', 'per-service'], $order);
    }

    public function testDefaultTimeoutFromServiceConfiguration(): void
    {
        $capturedTimeout = null;
        $resolver = new MapServiceResolver();
        $resolver->register('svc', new ServiceEndpoint('localhost', 80, Protocol::Http, tls: false));

        $mockTransport = new class ($capturedTimeout) implements Transport {
            public function __construct(private ?float &$captured) {}
            public function send(ServiceRequest $request): ServiceResponse
            {
                $this->captured = $request->timeoutSeconds;
                return new ServiceResponse(200, 'ok');
            }
            public function supports(string $protocol): bool { return true; }
        };

        $transports = new TransportRegistry();
        $transports->registerTransport($mockTransport);

        $client = new ServiceClient($resolver, $transports, new InterceptorPipeline());
        $endpoint = new ServiceEndpoint('localhost', 80, Protocol::Http, tls: false);
        $client->configure('svc', new ServiceConfiguration($endpoint, defaultTimeoutSeconds: 5.0));

        $client->call(ServiceRequest::http('svc', 'GET', '/test'));

        self::assertSame(5.0, $capturedTimeout);
    }
}
