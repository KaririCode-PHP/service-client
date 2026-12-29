<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\ValueObject;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ServiceRequestTest extends TestCase
{
    #[Test]
    public function http(): void
    {
        $request = ServiceRequest::http('payments', 'POST', '/charges', ['amount' => 100]);

        self::assertSame('payments', $request->service);
        self::assertSame('POST', $request->method);
        self::assertSame(Protocol::Http, $request->protocol);
        self::assertSame(['amount' => 100], $request->payload);
        self::assertSame(['path' => '/charges'], $request->metadata);
        self::assertSame([], $request->headers);
        self::assertNull($request->timeoutSeconds);
    }

    #[Test]
    public function rpc(): void
    {
        $request = ServiceRequest::rpc('users', '/users.UserService/Get', ['id' => 7]);

        self::assertSame('/users.UserService/Get', $request->method);
        self::assertSame(Protocol::Grpc, $request->protocol);
        self::assertSame(['id' => 7], $request->payload);
        self::assertSame([], $request->metadata);
    }

    #[Test]
    public function graphql(): void
    {
        $request = ServiceRequest::graphql('catalog', 'query { products { id } }', ['first' => 10]);

        self::assertSame('POST', $request->method);
        self::assertSame(Protocol::GraphQL, $request->protocol);
        self::assertSame(['query' => 'query { products { id } }', 'variables' => ['first' => 10]], $request->payload);
        self::assertSame(['query' => '{ a }', 'variables' => null], ServiceRequest::graphql('catalog', '{ a }')->payload);
    }

    #[Test]
    public function sse(): void
    {
        $request = ServiceRequest::sse('events', '/stream');

        self::assertSame('GET', $request->method);
        self::assertSame(Protocol::Sse, $request->protocol);
        self::assertSame(['path' => '/stream'], $request->metadata);
        self::assertNull($request->payload);
    }

    #[Test]
    public function webSocketOpensWithAGet(): void
    {
        $request = ServiceRequest::websocket('chat', '/ws');

        self::assertSame('GET', $request->method);
        self::assertSame(Protocol::WebSocket, $request->protocol);
        self::assertSame(['path' => '/ws'], $request->metadata);
    }

    #[Test]
    public function withHeadersMergesAndLeavesTheOriginalUntouched(): void
    {
        $original = new ServiceRequest(service: 'svc', method: 'GET', protocol: Protocol::Http, headers: ['Accept' => 'application/json']);
        $derived = $original->withHeaders(['X-Request-Id' => 'abc']);

        self::assertSame(['Accept' => 'application/json'], $original->headers);
        self::assertSame(['Accept' => 'application/json', 'X-Request-Id' => 'abc'], $derived->headers);
    }

    #[Test]
    public function withHeadersReplacesANameInAnyCase(): void
    {
        $request = new ServiceRequest(service: 'svc', method: 'GET', protocol: Protocol::Http, headers: ['authorization' => 'Bearer old', 'Accept' => '*/*'])
            ->withHeaders(['Authorization' => 'Bearer new']);

        self::assertSame(['Accept' => '*/*', 'Authorization' => 'Bearer new'], $request->headers);
    }

    #[Test]
    public function replacingAllCaseVariantsPreservesUnrelatedHeaderOrder(): void
    {
        $original = new ServiceRequest(
            service: 'svc',
            method: 'GET',
            protocol: Protocol::Http,
            headers: ['Auth' => 'old', 'Accept' => '*/*', 'AUTH' => 'older', 'X-Trace' => 'keep'],
        );
        $derived = $original->withHeaders(['auth' => 'first', 'AuTh' => 'last', 'X-New' => 'new']);

        self::assertSame(['Auth' => 'old', 'Accept' => '*/*', 'AUTH' => 'older', 'X-Trace' => 'keep'], $original->headers);
        self::assertSame(['Accept' => '*/*', 'X-Trace' => 'keep', 'AuTh' => 'last', 'X-New' => 'new'], $derived->headers);
    }

    #[Test]
    public function headerIsMatchedWithoutRegardToCase(): void
    {
        $request = new ServiceRequest(service: 'svc', method: 'GET', protocol: Protocol::Http, headers: ['Idempotency-Key' => 'k1']);

        self::assertSame('k1', $request->header('idempotency-key'));
        self::assertSame('k1', $request->header('IDEMPOTENCY-KEY'));
        self::assertNull($request->header('Authorization'));
    }

    #[Test]
    public function withTimeoutAndWithMetadataKeepTheRest(): void
    {
        $request = ServiceRequest::http('svc', 'PUT', '/a', 'body')->withHeaders(['X-A' => '1']);
        $timed = $request->withTimeout(2.5);
        $tagged = $timed->withMetadata(['_trace_id' => 't', 'path' => '/b']);

        self::assertNull($request->timeoutSeconds);
        self::assertSame(2.5, $timed->timeoutSeconds);
        self::assertSame(['path' => '/b', '_trace_id' => 't'], $tagged->metadata);
        self::assertSame(2.5, $tagged->timeoutSeconds);
        self::assertSame(['X-A' => '1'], $tagged->headers);
        self::assertSame('body', $tagged->payload);
        self::assertSame('PUT', $tagged->method);
        self::assertSame('svc', $tagged->service);
        self::assertSame(Protocol::Http, $tagged->protocol);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function invalidHeaders(): iterable
    {
        yield 'line feed in a value' => [['X-Tenant' => "acme\r\nX-Admin: true"]];
        yield 'carriage return in a value' => [['X-Tenant' => "acme\rx"]];
        yield 'NUL in a value' => [['X-Tenant' => "acme\0"]];
        yield 'DEL in a value' => [['X-Tenant' => "acme\x7F"]];
        yield 'escape in a value' => [['X-Tenant' => "acme\x1B[31m"]];
        yield 'space in a name' => [['X Tenant' => 'acme']];
        yield 'colon in a name' => [['X-Tenant:' => 'acme']];
        yield 'empty name' => [['' => 'acme']];
        yield 'line feed in a name' => [["X-Tenant\nX-Admin" => 'true']];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('invalidHeaders')]
    #[Test]
    #[Group('fail-closed')]
    public function rejectsHeadersThatCouldInjectALine(array $headers): void
    {
        try {
            new ServiceRequest(service: 'svc', method: 'GET', protocol: Protocol::Http, headers: $headers);
            self::fail('the header must be rejected');
        } catch (RequestException $exception) {
            self::assertSame(6470, $exception->getCode());
            self::assertStringNotContainsString('acme', $exception->getMessage());
            self::assertStringNotContainsString("\n", $exception->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function withHeadersValidatesToo(): void
    {
        $this->expectException(RequestException::class);
        $this->expectExceptionCode(6470);

        ServiceRequest::http('svc', 'GET', '/')->withHeaders(['X-Tenant' => "a\nb"]);
    }

    #[Test]
    public function aTabAndNonAsciiTextAreValidValues(): void
    {
        $request = new ServiceRequest(service: 'svc', method: 'GET', protocol: Protocol::Http, headers: ['X-Note' => "a\tb", 'X-Name' => 'São Paulo']);

        self::assertSame("a\tb", $request->header('X-Note'));
        self::assertSame('São Paulo', $request->header('x-name'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTimeoutMustBePositive(): void
    {
        foreach ([0.0, -1.0] as $timeout) {
            try {
                new ServiceRequest(service: 'svc', method: 'GET', protocol: Protocol::Http, timeoutSeconds: $timeout);
                self::fail('the timeout must be rejected');
            } catch (ConfigurationException $exception) {
                self::assertSame(6490, $exception->getCode());
                self::assertStringContainsString('ServiceRequest', $exception->getMessage());
            }
        }

        self::assertSame(0.001, new ServiceRequest(service: 'svc', method: 'GET', protocol: Protocol::Http, timeoutSeconds: 0.001)->timeoutSeconds);
    }
}
