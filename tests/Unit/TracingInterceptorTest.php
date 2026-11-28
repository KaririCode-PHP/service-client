<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Interceptor\TracingInterceptor;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\TestCase;

final class TracingInterceptorTest extends TestCase
{
    public function testInjectsTraceparentHeader(): void
    {
        $tracing = TracingInterceptor::w3c();
        $capturedHeaders = [];

        $tracing->intercept(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static function (ServiceRequest $req) use (&$capturedHeaders) {
                $capturedHeaders = $req->headers;
                return new ServiceResponse(200, 'ok');
            },
        );

        self::assertArrayHasKey('traceparent', $capturedHeaders);
        self::assertMatchesRegularExpression(
            '/^00-[a-f0-9]{32}-[a-f0-9]{16}-01$/',
            $capturedHeaders['traceparent'],
        );
    }

    public function testUsesProvidedTraceId(): void
    {
        $tracing = new TracingInterceptor(static fn (): string => 'aabbccdd11223344aabbccdd11223344');
        $capturedHeaders = [];

        $tracing->intercept(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static function (ServiceRequest $req) use (&$capturedHeaders) {
                $capturedHeaders = $req->headers;
                return new ServiceResponse(200, 'ok');
            },
        );

        self::assertStringStartsWith('00-aabbccdd11223344aabbccdd11223344-', $capturedHeaders['traceparent']);
    }

    public function testInjectsTraceIdIntoMetadata(): void
    {
        $tracing = TracingInterceptor::w3c();
        $capturedMeta = [];

        $tracing->intercept(
            new ServiceRequest('svc', 'GET', Protocol::Http),
            static function (ServiceRequest $req) use (&$capturedMeta) {
                $capturedMeta = $req->metadata;
                return new ServiceResponse(200, 'ok');
            },
        );

        self::assertArrayHasKey('_trace_id', $capturedMeta);
        self::assertArrayHasKey('_span_id', $capturedMeta);
        self::assertSame(32, strlen($capturedMeta['_trace_id']));
        self::assertSame(16, strlen($capturedMeta['_span_id']));
    }
}
