<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Transport;

use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ResponseException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Tests\Unit\Double\FakeChannel;
use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
use KaririCode\ServiceClient\Core\Transport\GraphqlTransport;
use KaririCode\ServiceClient\Core\Transport\GrpcTransport;
use KaririCode\ServiceClient\Core\Transport\WebSocketTransport;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DelegatingTransportsTest extends TestCase
{
    // ── GraphQL ──────────────────────────────────────────────────────────

    #[Test]
    public function graphqlPostsTheEnvelopeAndReturnsTheData(): void
    {
        $http = RecordingTransport::answering(200, '{"data":{"product":{"name":"Rapadura"}}}');
        $request = ServiceRequest::graphql('catalog', 'query($id: ID!) { product(id: $id) { name } }', ['id' => '42'])
            ->withHeaders(['Authorization' => 'Bearer t', 'content-type' => 'text/plain'])
            ->withTimeout(3.0);

        $response = new GraphqlTransport($http)->send($request);

        self::assertSame(200, $response->statusCode);
        self::assertSame(['product' => ['name' => 'Rapadura']], $response->body);
        self::assertArrayNotHasKey('graphql_errors', $response->metadata);
        $sent = $http->last();
        self::assertSame('POST', $sent->method);
        self::assertSame('/graphql', $sent->metadata['path']);
        self::assertSame('application/json', $sent->header('Content-Type'));
        self::assertSame('application/graphql-response+json, application/json', $sent->header('Accept'));
        self::assertSame('Bearer t', $sent->header('Authorization'));
        self::assertSame($request->payload, $sent->payload);
        self::assertSame(3.0, $sent->timeoutSeconds);
        self::assertSame('catalog', $sent->service);
    }

    #[Test]
    public function graphqlUsesTheRequestPathAndForcesPost(): void
    {
        $http = RecordingTransport::answering(200, '{"data":{}}');

        new GraphqlTransport($http)->send(new ServiceRequest(service: 'catalog', method: 'GET', protocol: Protocol::GraphQL, metadata: ['path' => '/api/gql', '_endpoint' => 'https://c']));

        self::assertSame('POST', $http->last()->method);
        self::assertSame('/api/gql', $http->last()->metadata['path']);
        self::assertSame('https://c', $http->last()->metadata['_endpoint']);
    }

    #[Test]
    public function graphqlErrorsKeepTheStatusAndTheWholeResult(): void
    {
        $body = '{"data":null,"errors":[{"message":"Not authorized"}]}';
        $http = new RecordingTransport(new ServiceResponse(statusCode: 403, body: $body, headers: ['Content-Type' => 'application/graphql-response+json'], metadata: ['attempts' => 1], durationMs: 4.0));

        $response = new GraphqlTransport($http)->send(ServiceRequest::graphql('catalog', '{ secret }'));

        self::assertSame(403, $response->statusCode);
        self::assertSame(['data' => null, 'errors' => [['message' => 'Not authorized']]], $response->body);
        self::assertSame([['message' => 'Not authorized']], $response->metadata['graphql_errors']);
        self::assertSame(1, $response->metadata['attempts']);
        self::assertSame(['Content-Type' => 'application/graphql-response+json'], $response->headers);
        self::assertSame(4.0, $response->durationMs);
    }

    #[Test]
    public function graphqlErrorsOfASuccessfulResponse(): void
    {
        $http = RecordingTransport::answering(200, '{"data":{"a":1},"errors":[{"message":"partial"}]}');

        $response = new GraphqlTransport($http)->send(ServiceRequest::graphql('catalog', '{ a b }'));

        self::assertSame(200, $response->statusCode);
        self::assertSame([['message' => 'partial']], $response->metadata['graphql_errors']);
    }

    #[Test]
    public function anEmptyErrorListIsNoError(): void
    {
        $response = new GraphqlTransport(RecordingTransport::answering(200, '{"data":{"a":1},"errors":[]}'))->send(ServiceRequest::graphql('catalog', '{ a }'));

        self::assertSame(['a' => 1], $response->body);
        self::assertArrayNotHasKey('graphql_errors', $response->metadata);
    }

    #[Test]
    public function aResultWithoutDataIsReturnedWhole(): void
    {
        $response = new GraphqlTransport(RecordingTransport::answering(200, '{"extensions":{"cost":3}}'))->send(ServiceRequest::graphql('catalog', '{ a }'));

        self::assertSame(['extensions' => ['cost' => 3]], $response->body);
    }

    #[Test]
    public function anHttpErrorWithoutJsonComesBackUnchanged(): void
    {
        $original = new ServiceResponse(statusCode: 502, body: '<html>Bad Gateway</html>', headers: ['Content-Type' => 'text/html']);

        self::assertSame($original, new GraphqlTransport(new RecordingTransport($original))->send(ServiceRequest::graphql('catalog', '{ a }')));
    }

    #[Test]
    public function aSuccessfulResponseThatIsNotJsonIsAProtocolError(): void
    {
        $this->expectException(ResponseException::class);
        $this->expectExceptionCode(6430);

        new GraphqlTransport(RecordingTransport::answering(200, 'OK'))->send(ServiceRequest::graphql('catalog', '{ a }'));
    }

    #[Test]
    public function graphqlSupportsOnlyGraphql(): void
    {
        $graphql = new GraphqlTransport(new RecordingTransport());

        self::assertTrue($graphql->supports(Protocol::GraphQL));
        self::assertFalse($graphql->supports(Protocol::Http));
    }

    // ── gRPC ─────────────────────────────────────────────────────────────

    #[Test]
    public function grpcCallsTheInvokerWithTheTargetAndMapsTheStatus(): void
    {
        $calls = [];
        $grpc = new GrpcTransport(static function (string $target, string $method, mixed $message, array $metadata) use (&$calls): array {
            $calls[] = [$target, $method, $message, $metadata];

            return [['id' => 7, 'name' => 'Ana'], (object) ['code' => 0, 'details' => '']];
        });

        $response = $grpc->send($this->rpc()->withHeaders(['authorization' => 'Bearer t']));

        self::assertSame([['users.internal:50051', '/users.UserService/Get', ['id' => 7], ['authorization' => 'Bearer t']]], $calls);
        self::assertSame(200, $response->statusCode);
        self::assertSame(['id' => 7, 'name' => 'Ana'], $response->body);
        self::assertSame(0, $response->metadata['grpc_status']);
        self::assertSame('', $response->metadata['grpc_details']);
        self::assertGreaterThanOrEqual(0.0, $response->durationMs);
    }

    /** @return iterable<string, array{int, int}> */
    public static function grpcStatuses(): iterable
    {
        $http = [200, 499, 500, 400, 504, 404, 409, 403, 429, 400, 409, 400, 501, 500, 503, 500, 401];

        foreach ($http as $code => $status) {
            yield "code {$code}" => [$code, $status];
        }

        yield 'an unknown code' => [42, 500];
        yield 'a negative code' => [-1, 500];
    }

    #[DataProvider('grpcStatuses')]
    #[Test]
    public function grpcStatusesMapToTheirHttpEquivalent(int $code, int $status): void
    {
        $grpc = new GrpcTransport(static fn(): array => [null, (object) ['code' => $code, 'details' => 'why']]);

        $response = $grpc->send($this->rpc());

        self::assertSame($status, $response->statusCode);
        self::assertSame($code, $response->metadata['grpc_status']);
        self::assertSame('why', $response->metadata['grpc_details']);
    }

    #[Test]
    public function grpcMeasuresTheCallInMilliseconds(): void
    {
        $response = new GrpcTransport(static function (): array {
            usleep(20_000);

            return [null, (object) ['code' => 0]];
        })->send($this->rpc());

        self::assertGreaterThanOrEqual(19.0, $response->durationMs);
        self::assertLessThan(1_000.0, $response->durationMs);
    }

    #[Test]
    public function grpcWithoutAnInvokerFails(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6420);
        $this->expectExceptionMessage('no gRPC invoker is configured');

        new GrpcTransport()->send($this->rpc());
    }

    #[Test]
    public function anInvokerFailureIsWrappedWithoutItsMessage(): void
    {
        $cause = new \RuntimeException('dial tcp 10.0.0.9:50051: secret-detail');

        try {
            new GrpcTransport(static fn(): never => throw $cause)->send($this->rpc());
            self::fail('the failure must surface');
        } catch (TransportException $exception) {
            self::assertSame(6420, $exception->getCode());
            self::assertSame($cause, $exception->getPrevious());
            self::assertStringNotContainsString('secret-detail', $exception->getMessage());
        }
    }

    #[Test]
    public function aPackageExceptionFromTheInvokerPassesUnchanged(): void
    {
        $failure = TimeoutException::timeout('users', 1.0);

        try {
            new GrpcTransport(static fn(): never => throw $failure)->send($this->rpc());
            self::fail('the failure must surface');
        } catch (TransportException $exception) {
            self::assertSame($failure, $exception);
        }
    }

    #[Test]
    public function anInvokerMustReturnAStatusCode(): void
    {
        foreach ([static fn(): string => 'ok', static fn(): array => [['id' => 1]], static fn(): array => [null, (object) ['details' => 'x']], static fn(): array => [null, (object) ['code' => '0']], static fn(): array => [null, ['code' => 0]]] as $invoker) {
            try {
                new GrpcTransport($invoker)->send($this->rpc());
                self::fail('the answer must be rejected');
            } catch (TransportException $exception) {
                self::assertStringContainsString('the gRPC invoker returned no status code', $exception->getMessage());
            }
        }
    }

    #[Test]
    public function detailsThatAreNotTextAreDropped(): void
    {
        $response = new GrpcTransport(static fn(): array => [null, (object) ['code' => 5, 'details' => ['x']]])->send($this->rpc());

        self::assertSame('', $response->metadata['grpc_details']);
        self::assertNull($response->body);
    }

    #[Test]
    public function grpcSupportsOnlyGrpc(): void
    {
        self::assertTrue(new GrpcTransport()->supports(Protocol::Grpc));
        self::assertFalse(new GrpcTransport()->supports(Protocol::Http));
    }

    // ── WebSocket ────────────────────────────────────────────────────────

    #[Test]
    public function webSocketOpensTheChannelTheFactoryBuilds(): void
    {
        $channel = new FakeChannel();
        $seen = null;
        $ws = new WebSocketTransport(static function (ServiceRequest $request) use ($channel, &$seen): FakeChannel {
            $seen = $request;

            return $channel;
        });
        $request = ServiceRequest::websocket('chat', '/ws');

        self::assertSame($channel, $ws->connect($request));
        self::assertSame($request, $seen);
    }

    #[Test]
    public function webSocketWithoutAFactoryFails(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('no WebSocket channel factory is configured');

        new WebSocketTransport()->connect(ServiceRequest::websocket('chat', '/ws'));
    }

    #[Test]
    public function theFactoryMustReturnAChannel(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('the WebSocket channel factory did not return a Channel');

        new WebSocketTransport(static fn(): \stdClass => new \stdClass())->connect(ServiceRequest::websocket('chat', '/ws'));
    }

    #[Test]
    public function webSocketSupportsOnlyWebSocket(): void
    {
        self::assertTrue(new WebSocketTransport()->supports(Protocol::WebSocket));
        self::assertFalse(new WebSocketTransport()->supports(Protocol::Sse));
    }

    #[Test]
    public function theFakeChannelRefusesUseAfterClose(): void
    {
        $channel = new FakeChannel();
        $channel->send('ping');
        self::assertSame(['ping'], array_map(static fn(ServiceResponse $message): mixed => $message->body, iterator_to_array($channel->listen(), false)));
        $channel->close();

        self::assertFalse($channel->isOpen());

        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6460);

        $channel->send('late');
    }

    private function rpc(): ServiceRequest
    {
        return ServiceRequest::rpc('users', '/users.UserService/Get', ['id' => 7])->withMetadata(['_host' => 'users.internal', '_port' => 50051]);
    }
}
