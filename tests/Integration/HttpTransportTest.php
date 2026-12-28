<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Integration;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Core\Transport\GraphqlTransport;
use KaririCode\ServiceClient\Core\Transport\HttpTransport;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** HttpTransport against PHP's built-in web server. */
final class HttpTransportTest extends TestCase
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
    public function aGetReachesTheServerWithItsPathQueryAndHeaders(): void
    {
        $response = $this->send($this->request(method: 'get', path: '/echo?page=2&q=a%20b')->withHeaders(['X-Tenant' => 'acme', 'Accept' => 'application/json']));

        self::assertSame(200, $response->statusCode);
        self::assertSame('application/json', $response->header('content-type'));
        $echo = $response->json();
        self::assertSame('GET', $echo['method']);
        self::assertSame('/echo', $echo['path']);
        self::assertSame(['page' => '2', 'q' => 'a b'], $echo['query']);
        self::assertIsArray($echo['headers']);
        self::assertSame('acme', $echo['headers']['x-tenant']);
        self::assertSame('', $echo['body']);
        self::assertGreaterThan(0.0, $response->durationMs);
    }

    #[Test]
    public function anArrayPayloadIsSentAsJson(): void
    {
        $echo = $this->send($this->request(method: 'POST', path: '/echo', payload: ['amount' => 1999, 'currency' => 'BRL']))->json();

        self::assertSame('POST', $echo['method']);
        self::assertSame('{"amount":1999,"currency":"BRL"}', $echo['body']);
        self::assertIsArray($echo['headers']);
        self::assertSame('application/json', $echo['headers']['content-type']);
        self::assertSame('32', $echo['headers']['content-length']);
    }

    #[Test]
    public function aStringPayloadIsSentAsItIs(): void
    {
        $echo = $this->send($this->request(method: 'PUT', path: '/echo', payload: '<note>raw</note>'))->json();

        self::assertSame('<note>raw</note>', $echo['body']);
        self::assertIsArray($echo['headers']);
        self::assertSame('application/octet-stream', $echo['headers']['content-type']);
    }

    #[Test]
    public function theRequestsContentTypeWins(): void
    {
        $echo = $this->send($this->request(method: 'POST', path: '/echo', payload: '<note/>')->withHeaders(['content-type' => 'application/xml']))->json();

        self::assertIsArray($echo['headers']);
        self::assertSame('application/xml', $echo['headers']['content-type']);
    }

    #[Test]
    public function errorStatusesAreResponses(): void
    {
        foreach ([404, 500, 503] as $status) {
            $response = $this->send($this->request(path: "/status/{$status}"));

            self::assertSame($status, $response->statusCode);
            self::assertSame("status {$status}", $response->body);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRedirectIsReturnedNotFollowed(): void
    {
        $response = $this->send($this->request(path: '/redirect')->withHeaders(['Authorization' => 'Bearer secret']));

        self::assertSame(302, $response->statusCode);
        self::assertSame('/echo', $response->header('Location'));
    }

    #[Test]
    public function repeatedHeadersAreJoined(): void
    {
        $response = $this->send($this->request(path: '/headers'));
        self::assertSame('a, b', $response->header('X-Multi'));
        self::assertSame('retained', $response->header('X-Adjacent'));
    }

    #[Test]
    public function aBodyUpToTheLimitIsRead(): void
    {
        $response = new HttpTransport(maxResponseBytes: 1024)->send($this->request(path: '/large/1024'));

        self::assertSame(str_repeat('x', 1024), $response->body);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBodyOverTheLimitIsRefused(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6422);
        $this->expectExceptionMessage('exceeds 1024 bytes');

        new HttpTransport(maxResponseBytes: 1024)->send($this->request(path: '/large/1025'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSlowAnswerTimesOut(): void
    {
        $start = hrtime(true);

        try {
            $this->send($this->request(path: '/slow/3000')->withTimeout(0.5));
            self::fail('the answer is too slow');
        } catch (TransportException $exception) {
            self::assertSame(6411, $exception->getCode());
            self::assertSame('[SC_6411] Service "svc" did not answer within 0.5 s.', $exception->getMessage());
        }

        self::assertLessThan(2_500.0, (hrtime(true) - $start) / 1_000_000);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBodyThatStallsTimesOut(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6411);

        $this->send($this->request(path: '/stall')->withTimeout(0.5));
    }

    #[Test]
    public function theDefaultTimeoutAppliesToARequestWithoutOne(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6411);

        new HttpTransport(defaultTimeoutSeconds: 0.5)->send($this->request(path: '/slow/3000'));
    }

    #[Test]
    public function graphqlOverRealHttp(): void
    {
        $response = new GraphqlTransport(new HttpTransport())->send(
            ServiceRequest::graphql('catalog', '{ ping }')->withMetadata(['_endpoint' => $this->base(), 'path' => '/echo']),
        );

        self::assertSame(200, $response->statusCode);
        self::assertIsArray($response->body);
        self::assertSame('POST', $response->body['method']);
        self::assertSame('{"query":"{ ping }","variables":null}', $response->body['body']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsAnUntrustedTlsPeer(): void
    {
        $server = proc_open(
            command: [PHP_BINARY, dirname(__DIR__) . '/Fixture/tls-untrusted.php'],
            descriptor_spec: [0 => ['null'], 1 => ['pipe', 'w'], 2 => ['null']],
            pipes: $pipes,
        );
        self::assertIsResource($server);
        try {
            self::assertIsResource($pipes[1]);
            stream_set_timeout($pipes[1], 5);
            $address = fgets($pipes[1]);
            self::assertIsString($address);
            self::assertMatchesRegularExpression('/\A127\.0\.0\.1:[1-9][0-9]*\s*\z/', $address);
            $request = ServiceRequest::http('svc', 'GET', '/')->withMetadata(['_endpoint' => 'https://' . trim($address)]);
            $this->expectException(TransportException::class);
            $this->expectExceptionCode(6410);
            new HttpTransport(defaultTimeoutSeconds: 3.0)->send($request);
        } finally {
            fclose($pipes[1]);
            self::assertSame(0, proc_close($server));
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsATrustedPeerWithAnotherName(): void
    {
        $server = RawServer::startTls()->trust();
        $request = static fn(string $endpoint): ServiceRequest => new ServiceRequest(
            service: 'svc',
            method: 'GET',
            protocol: Protocol::Http,
            headers: RawServer::answer(["HTTP/1.1 200 OK\r\nContent-Length: 2\r\n\r\nok"]),
            metadata: ['_endpoint' => $endpoint],
        );

        try {
            self::assertSame('ok', $this->send($request($server->uri))->body);

            $this->expectException(TransportException::class);
            $this->expectExceptionCode(6410);
            $this->send($request(str_replace('localhost', '127.0.0.1', $server->uri)));
        } finally {
            $server->stop();
        }
    }

    private function send(ServiceRequest $request): ServiceResponse
    {
        return new HttpTransport(defaultTimeoutSeconds: 5.0)->send($request);
    }

    private function request(string $method = 'GET', string $path = '/', mixed $payload = null): ServiceRequest
    {
        return new ServiceRequest(service: 'svc', method: $method, protocol: Protocol::Http, payload: $payload, metadata: ['_endpoint' => $this->base(), 'path' => $path]);
    }

    private function base(): string
    {
        return 'http://127.0.0.1:' . self::$server->port;
    }
}
