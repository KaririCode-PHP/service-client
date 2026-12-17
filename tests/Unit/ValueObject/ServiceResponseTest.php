<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\ValueObject;

use KaririCode\ServiceClient\Exception\ResponseException;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ServiceResponseTest extends TestCase
{
    /** @return iterable<string, array{int, bool, bool, bool}> */
    public static function statuses(): iterable
    {
        yield '101' => [101, false, false, false];
        yield '199' => [199, false, false, false];
        yield '200' => [200, true, false, false];
        yield '299' => [299, true, false, false];
        yield '300' => [300, false, false, false];
        yield '399' => [399, false, false, false];
        yield '400' => [400, false, true, false];
        yield '499' => [499, false, true, false];
        yield '500' => [500, false, false, true];
        yield '599' => [599, false, false, true];
    }

    #[DataProvider('statuses')]
    #[Test]
    public function classifiesTheStatus(int $status, bool $success, bool $clientError, bool $serverError): void
    {
        $response = new ServiceResponse(statusCode: $status, body: null);

        self::assertSame($success, $response->isSuccess());
        self::assertSame($clientError, $response->isClientError());
        self::assertSame($serverError, $response->isServerError());
    }

    #[Test]
    public function headerIsMatchedWithoutRegardToCase(): void
    {
        $response = new ServiceResponse(statusCode: 200, body: null, headers: ['Content-Type' => 'application/json']);

        self::assertSame('application/json', $response->header('content-type'));
        self::assertNull($response->header('Retry-After'));
    }

    #[Test]
    public function jsonDecodesATextBody(): void
    {
        self::assertSame(['id' => 7, 'tags' => ['a']], new ServiceResponse(statusCode: 200, body: '{"id":7,"tags":["a"]}')->json());
    }

    #[Test]
    public function jsonReturnsAnArrayBodyAsItIs(): void
    {
        self::assertSame(['already' => 'decoded'], new ServiceResponse(statusCode: 200, body: ['already' => 'decoded'])->json());
    }

    #[Test]
    public function jsonWrapsADecodedScalar(): void
    {
        self::assertSame(['data' => 42], new ServiceResponse(statusCode: 200, body: '42')->json());
        self::assertSame(['data' => null], new ServiceResponse(statusCode: 200, body: 'null')->json());
    }

    #[Test]
    public function jsonOfAnotherBodyIsEmpty(): void
    {
        self::assertSame([], new ServiceResponse(statusCode: 204, body: null)->json());
        self::assertSame([], new ServiceResponse(statusCode: 200, body: 3.5)->json());
    }

    #[Test]
    public function jsonRejectsAnInvalidBodyWithoutRepeatingIt(): void
    {
        try {
            new ServiceResponse(statusCode: 502, body: '<html>secret-token</html>')->json();
            self::fail('the body is not JSON');
        } catch (ResponseException $exception) {
            self::assertSame(6430, $exception->getCode());
            self::assertSame('[SC_6430] Response body is not valid JSON (the previous exception says why).', $exception->getMessage());
            self::assertStringNotContainsString('secret-token', $exception->getMessage());
            self::assertInstanceOf(\JsonException::class, $exception->getPrevious());
            self::assertSame('Syntax error', $exception->getPrevious()->getMessage());
        }
    }

    #[Test]
    public function jsonDecodesUpToTheDepthLimit(): void
    {
        self::assertSame([[[]]], new ServiceResponse(statusCode: 200, body: '[[[]]]')->json());

        $this->expectException(ResponseException::class);

        new ServiceResponse(statusCode: 200, body: str_repeat('[', 513) . str_repeat(']', 513))->json();
    }

    #[Test]
    public function withMetadataMergesAndKeepsTheRest(): void
    {
        $response = new ServiceResponse(statusCode: 201, body: 'b', headers: ['X-A' => '1'], metadata: ['a' => 1], durationMs: 12.5);
        $tagged = $response->withMetadata(['attempts' => 2, 'a' => 3]);

        self::assertSame(['a' => 1], $response->metadata);
        self::assertSame(['a' => 3, 'attempts' => 2], $tagged->metadata);
        self::assertSame(201, $tagged->statusCode);
        self::assertSame('b', $tagged->body);
        self::assertSame(['X-A' => '1'], $tagged->headers);
        self::assertSame(12.5, $tagged->durationMs);
    }

    #[Test]
    public function defaults(): void
    {
        $response = new ServiceResponse(statusCode: 200, body: 'x');

        self::assertSame([], $response->headers);
        self::assertSame([], $response->metadata);
        self::assertSame(0.0, $response->durationMs);
    }
}
