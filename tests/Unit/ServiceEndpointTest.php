<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use PHPUnit\Framework\TestCase;

final class ServiceEndpointTest extends TestCase
{
    public function testHttpsBaseUri(): void
    {
        $ep = new ServiceEndpoint('api.example.com', 443, Protocol::Http);

        self::assertSame('https://api.example.com', $ep->baseUri());
    }

    public function testHttpWithCustomPort(): void
    {
        $ep = new ServiceEndpoint('localhost', 8080, Protocol::Http, tls: false);

        self::assertSame('http://localhost:8080', $ep->baseUri());
    }

    public function testWebSocketSecure(): void
    {
        $ep = new ServiceEndpoint('ws.example.com', 443, Protocol::WebSocket);

        self::assertSame('wss://ws.example.com', $ep->baseUri());
    }

    public function testGrpcWithBasePath(): void
    {
        $ep = new ServiceEndpoint('grpc.internal', 50051, Protocol::Grpc, tls: false, basePath: '/v1');

        self::assertSame('http://grpc.internal:50051/v1', $ep->baseUri());
    }
}
