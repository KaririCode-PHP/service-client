<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\TestCase;

final class ServiceResponseTest extends TestCase
{
    public function testIsSuccess(): void
    {
        self::assertTrue((new ServiceResponse(200, ''))->isSuccess());
        self::assertTrue((new ServiceResponse(201, ''))->isSuccess());
        self::assertTrue((new ServiceResponse(204, ''))->isSuccess());
        self::assertFalse((new ServiceResponse(301, ''))->isSuccess());
        self::assertFalse((new ServiceResponse(404, ''))->isSuccess());
        self::assertFalse((new ServiceResponse(500, ''))->isSuccess());
    }

    public function testIsClientError(): void
    {
        self::assertTrue((new ServiceResponse(400, ''))->isClientError());
        self::assertTrue((new ServiceResponse(404, ''))->isClientError());
        self::assertFalse((new ServiceResponse(200, ''))->isClientError());
        self::assertFalse((new ServiceResponse(500, ''))->isClientError());
    }

    public function testIsServerError(): void
    {
        self::assertTrue((new ServiceResponse(500, ''))->isServerError());
        self::assertTrue((new ServiceResponse(503, ''))->isServerError());
        self::assertFalse((new ServiceResponse(200, ''))->isServerError());
        self::assertFalse((new ServiceResponse(404, ''))->isServerError());
    }

    public function testJsonFromArray(): void
    {
        $response = new ServiceResponse(200, ['key' => 'value']);
        self::assertSame(['key' => 'value'], $response->json());
    }

    public function testJsonFromString(): void
    {
        $response = new ServiceResponse(200, '{"key":"value"}');
        self::assertSame(['key' => 'value'], $response->json());
    }
}
