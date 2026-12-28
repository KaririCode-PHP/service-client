<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\ValueObject;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ServiceEndpointTest extends TestCase
{
    /** @return iterable<string, array{ServiceEndpoint, string}> */
    public static function uris(): iterable
    {
        yield 'https on 443' => [new ServiceEndpoint(host: 'api.example.com', port: 443, protocol: Protocol::Http), 'https://api.example.com'];
        yield 'https on another port' => [new ServiceEndpoint(host: 'api.example.com', port: 8443, protocol: Protocol::Http), 'https://api.example.com:8443'];
        yield 'http on 80' => [new ServiceEndpoint(host: 'localhost', port: 80, protocol: Protocol::Http, tls: false), 'http://localhost'];
        yield 'http on 443 keeps the port' => [new ServiceEndpoint(host: 'localhost', port: 443, protocol: Protocol::Http, tls: false), 'http://localhost:443'];
        yield 'https on 80 keeps the port' => [new ServiceEndpoint(host: 'localhost', port: 80, protocol: Protocol::Http), 'https://localhost:80'];
        yield 'GraphQL over TLS' => [new ServiceEndpoint(host: 'gql.internal', port: 443, protocol: Protocol::GraphQL), 'https://gql.internal'];
        yield 'gRPC without TLS' => [new ServiceEndpoint(host: 'grpc.internal', port: 50051, protocol: Protocol::Grpc, tls: false), 'http://grpc.internal:50051'];
        yield 'SSE' => [new ServiceEndpoint(host: 'events.internal', port: 443, protocol: Protocol::Sse), 'https://events.internal'];
        yield 'wss' => [new ServiceEndpoint(host: 'ws.example.com', port: 443, protocol: Protocol::WebSocket), 'wss://ws.example.com'];
        yield 'ws' => [new ServiceEndpoint(host: 'ws.example.com', port: 8080, protocol: Protocol::WebSocket, tls: false), 'ws://ws.example.com:8080'];
        yield 'IPv4' => [new ServiceEndpoint(host: '10.0.0.7', port: 8080, protocol: Protocol::Http, tls: false), 'http://10.0.0.7:8080'];
        yield 'IPv6 in brackets' => [new ServiceEndpoint(host: '::1', port: 8080, protocol: Protocol::Http, tls: false), 'http://[::1]:8080'];
        yield 'base path' => [new ServiceEndpoint(host: 'api.example.com', port: 443, protocol: Protocol::Http, basePath: '/v2'), 'https://api.example.com/v2'];
    }

    #[DataProvider('uris')]
    #[Test]
    public function baseUri(ServiceEndpoint $endpoint, string $expected): void
    {
        self::assertSame($expected, $endpoint->baseUri());
    }

    #[Test]
    public function keepsWhatItWasGiven(): void
    {
        $endpoint = new ServiceEndpoint(host: 'api.example.com', port: 443, protocol: Protocol::Http, metadata: ['region' => 'sa-east-1']);

        self::assertSame('api.example.com', $endpoint->host);
        self::assertSame(443, $endpoint->port);
        self::assertSame(Protocol::Http, $endpoint->protocol);
        self::assertTrue($endpoint->tls);
        self::assertSame('', $endpoint->basePath);
        self::assertSame(['region' => 'sa-east-1'], $endpoint->metadata);
    }

    /** @return iterable<string, array{string, int, string, string}> */
    public static function invalidEndpoints(): iterable
    {
        yield 'empty host' => ['', 443, '', 'the host is not a host name or an IP address'];
        yield 'host with a path' => ['evil.example/path', 443, '', 'the host is not a host name'];
        yield 'host with credentials' => ['user@evil.example', 443, '', 'the host is not a host name'];
        yield 'host with a space' => ['api example', 443, '', 'the host is not a host name'];
        yield 'port 0' => ['api.example.com', 0, '', 'the port is outside 1-65535'];
        yield 'port 65536' => ['api.example.com', 65536, '', 'the port is outside 1-65535'];
        yield 'base path without a slash' => ['api.example.com', 443, 'v2', 'the base path must start with "/"'];
        yield 'base path with a query' => ['api.example.com', 443, '/v2?x=1', 'the base path must start with "/"'];
        yield 'base path with a fragment' => ['api.example.com', 443, '/v2#top', 'the base path must start with "/"'];
        yield 'base path with a space' => ['api.example.com', 443, '/v 2', 'the base path must start with "/"'];
        yield 'base path with a line feed' => ['api.example.com', 443, "/v2\nHost: evil", 'the base path must start with "/"'];
    }

    #[DataProvider('invalidEndpoints')]
    #[Test]
    #[Group('fail-closed')]
    public function rejectsWhatCannotFormAUrl(string $host, int $port, string $basePath, string $reason): void
    {
        try {
            new ServiceEndpoint(host: $host, port: $port, protocol: Protocol::Http, basePath: $basePath);
            self::fail('the endpoint must be rejected');
        } catch (ConfigurationException $exception) {
            self::assertSame(6491, $exception->getCode());
            self::assertStringContainsString($reason, $exception->getMessage());
        }
    }

    #[Test]
    public function thePortRangeIsInclusive(): void
    {
        self::assertSame('http://localhost:1', new ServiceEndpoint(host: 'localhost', port: 1, protocol: Protocol::Http, tls: false)->baseUri());
        self::assertSame('http://localhost:65535', new ServiceEndpoint(host: 'localhost', port: 65535, protocol: Protocol::Http, tls: false)->baseUri());
    }
}
