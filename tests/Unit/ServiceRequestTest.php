<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use PHPUnit\Framework\TestCase;

final class ServiceRequestTest extends TestCase
{
    public function testHttpFactoryMethod(): void
    {
        $req = ServiceRequest::http('payments', 'POST', '/charge', ['amount' => 100]);

        self::assertSame('payments', $req->service);
        self::assertSame('POST', $req->method);
        self::assertSame(Protocol::Http, $req->protocol);
        self::assertSame('/charge', $req->metadata['path']);
        self::assertSame(['amount' => 100], $req->payload);
    }

    public function testGraphqlFactoryMethod(): void
    {
        $req = ServiceRequest::graphql('catalog', '{ products { id } }', ['limit' => 10]);

        self::assertSame(Protocol::GraphQL, $req->protocol);
        self::assertSame('{ products { id } }', $req->payload['query']);
        self::assertSame(['limit' => 10], $req->payload['variables']);
    }

    public function testRpcFactoryMethod(): void
    {
        $req = ServiceRequest::rpc('inventory', 'CheckStock', ['sku' => 'ABC']);

        self::assertSame(Protocol::Grpc, $req->protocol);
        self::assertSame('CheckStock', $req->method);
    }

    public function testWithHeadersIsImmutable(): void
    {
        $original = ServiceRequest::http('svc', 'GET', '/test');
        $modified = $original->withHeaders(['Authorization' => 'Bearer xyz']);

        self::assertEmpty($original->headers);
        self::assertSame('Bearer xyz', $modified->headers['Authorization']);
    }

    public function testWithHeadersMerges(): void
    {
        $req = ServiceRequest::http('svc', 'GET', '/test')
            ->withHeaders(['X-First' => '1'])
            ->withHeaders(['X-Second' => '2']);

        self::assertSame('1', $req->headers['X-First']);
        self::assertSame('2', $req->headers['X-Second']);
    }

    public function testWithTimeout(): void
    {
        $req = ServiceRequest::http('svc', 'GET', '/test')->withTimeout(5.0);

        self::assertSame(5.0, $req->timeoutSeconds);
    }
}
