<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Integration;

use KaririCode\ServiceClient\Core\MapServiceResolver;
use KaririCode\ServiceClient\Core\ServiceClientFactory;
use KaririCode\ServiceClient\Core\ServiceConfiguration;
use KaririCode\ServiceClient\Core\TransportRegistry;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Core\Interceptor\AuthInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\RetryInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\TimeoutInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\TracingInterceptor;
use KaririCode\ServiceClient\Core\Transport\HttpTransport;
use KaririCode\ServiceClient\Core\Transport\SseTransport;
use KaririCode\ServiceClient\ValueObject\Backoff;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A whole client — resolver, interceptors, transports — against PHP's built-in web server. */
final class ServiceClientTest extends TestCase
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
    public function aCallRetriesA503AndCarriesCredentialsAndTrace(): void
    {
        $key = bin2hex(random_bytes(6));
        $client = $this->client();

        $result = $client->call(ServiceRequest::http('payments', 'POST', "/flaky?key={$key}&fail=1"));
        $echo = $client->call(ServiceRequest::http('payments', 'GET', '/echo'))->response->json();

        self::assertSame(200, $result->response->statusCode);
        self::assertSame('2', $result->response->body);
        self::assertSame(2, $result->attemptCount);
        self::assertIsString($result->traceId);
        self::assertIsArray($echo['headers']);
        self::assertSame('Bearer integration-token', $echo['headers']['authorization']);
        self::assertIsString($echo['headers']['traceparent']);
        self::assertMatchesRegularExpression('/\A00-[0-9a-f]{32}-[0-9a-f]{16}-01\z/', $echo['headers']['traceparent']);

        @unlink(sys_get_temp_dir() . '/kariricode-sc-flaky-' . $key);
    }

    #[Test]
    public function aStreamThroughTheClient(): void
    {
        $bodies = array_map(static fn(ServiceResponse $event): mixed => $event->body, iterator_to_array($this->client()->stream(ServiceRequest::sse('events', '/sse')), false));

        self::assertSame(['1', "line one\nline two", 'last'], $bodies);
    }

    private function client(): \KaririCode\ServiceClient\Core\ServiceClient
    {
        $endpoint = new ServiceEndpoint(host: '127.0.0.1', port: self::$server->port, protocol: Protocol::Http, tls: false);
        $resolver = new MapServiceResolver();
        $resolver->register('events', new ServiceEndpoint(host: '127.0.0.1', port: self::$server->port, protocol: Protocol::Sse, tls: false));
        $transports = new TransportRegistry();
        $transports->registerTransport(new HttpTransport());
        $transports->registerStreamingTransport(new SseTransport());

        return ServiceClientFactory::create()
            ->withResolver($resolver)
            ->withTransports($transports)
            ->addGlobalInterceptor(new TracingInterceptor())
            ->addGlobalInterceptor(new TimeoutInterceptor(5.0))
            ->configureService('payments', new ServiceConfiguration(endpoint: $endpoint, interceptors: [
                AuthInterceptor::bearer('integration-token'),
                new RetryInterceptor(maxAttempts: 3, backoff: new Backoff(baseDelayMs: 10, jitter: 0.0)),
            ]))
            ->build();
    }
}
