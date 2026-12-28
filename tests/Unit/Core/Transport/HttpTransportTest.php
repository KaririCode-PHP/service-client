<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Transport;

use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Core\Transport\HttpStream;
use KaririCode\ServiceClient\Core\Transport\HttpTransport;
use KaririCode\ServiceClient\Exception\InvalidMethodException;
use KaririCode\ServiceClient\Exception\InvalidPathException;
use KaririCode\ServiceClient\Core\Transport\SseTransport;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What the HTTP transports decide before a byte is sent, and how they
 * report a refused connection; tests/Integration exercises them against
 * a real server.
 */
final class HttpTransportTest extends TestCase
{
    #[Test]
    #[Group('fail-closed')]
    public function aMethodThatIsNotATokenIsRejectedBeforeConnecting(): void
    {
        try {
            new HttpTransport()->send($this->request(method: "GET / HTTP/1.1\r\nHost: evil"));
            self::fail('the method must be rejected');
        } catch (RequestException $exception) {
            self::assertSame(6471, $exception->getCode());
            self::assertStringNotContainsString("\n", $exception->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function directHttpOpeningAlsoRefusesAnInvalidMethod(): void
    {
        $this->expectException(InvalidMethodException::class);
        $this->expectExceptionCode(6471);
        new HttpStream()->open($this->request(), "GET \r\n", null, null);
    }

    #[Test]
    #[Group('fail-closed')]
    public function directHttpOpeningRefusesNonStringPathMetadata(): void
    {
        $this->expectException(InvalidPathException::class);
        $this->expectExceptionCode(6472);
        new HttpStream()->open($this->request()->withMetadata(['path' => 42]), 'GET', null, null);
    }

    #[Test]
    #[Group('fail-closed')]
    public function onlyAHeaderThatOccursOnceIsASingleton(): void
    {
        $http = new HttpStream();

        self::assertNull($http->singletonHeader([], 'Content-Type'));
        self::assertNull($http->singletonHeader(['Content-Type: a/b', 'content-type: a/b'], 'Content-Type'));
        self::assertSame('a/b; c="d:e"', $http->singletonHeader(['Content-Type-Hint: x', 'content-type:a/b; c="d:e" '], 'Content-Type'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPathWithControlCharactersOrSpacesIsRejected(): void
    {
        foreach (["/a\r\nX-Admin: 1", '/a b', "/a\0", 42] as $path) {
            try {
                new HttpTransport()->send($this->request(path: $path));
                self::fail('the path must be rejected');
            } catch (RequestException $exception) {
                self::assertSame(6472, $exception->getCode());
                self::assertSame('[SC_6472] Request path contains control characters or spaces.', $exception->getMessage());
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRequestWithoutAnEndpointMustGoThroughTheClient(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('the request has no endpoint; send it through ServiceClient');

        new HttpTransport()->send(ServiceRequest::http('svc', 'GET', '/'));
    }

    #[Test]
    public function aPayloadJsonCannotEncodeIsRejected(): void
    {
        foreach ([['amount' => INF], ['name' => "\xB1\x31"]] as $payload) {
            try {
                new HttpTransport()->send($this->request(method: 'POST', payload: $payload));
                self::fail('the payload must be rejected');
            } catch (RequestException $exception) {
                self::assertSame(6431, $exception->getCode());
                self::assertInstanceOf(\JsonException::class, $exception->getPrevious());
            }
        }
    }

    #[Test]
    public function aRefusedConnectionChainsTheCauseButNotTheUrl(): void
    {
        try {
            new HttpTransport(defaultTimeoutSeconds: 2.0)->send($this->request(path: '/charges?token=s3cr3t'));
            self::fail('nothing listens on port 1');
        } catch (TransportException $exception) {
            self::assertSame(6410, $exception->getCode());
            self::assertSame('[SC_6410] Connection to service "svc" failed (the previous exception says why).', $exception->getMessage());
            self::assertNotSame('', (string) $exception->getPrevious()?->getMessage());
            foreach ([$exception->getMessage(), (string) $exception->getPrevious()?->getMessage()] as $text) {
                self::assertStringNotContainsString('s3cr3t', $text);
                self::assertStringNotContainsString('127.0.0.1:1', $text);
            }
        }
    }

    #[Test]
    public function theSseTransportConnectsWhenIteratedAndReportsARefusalAlike(): void
    {
        $stream = new SseTransport()->stream($this->request(path: '/stream'));

        $this->expectException(TransportException::class);
        $this->expectExceptionCode(6410);

        $stream->current();
    }

    #[Test]
    #[Group('fail-closed')]
    public function theSettingsMustBePositive(): void
    {
        foreach ([[0.0, 1], [1.0, 0]] as [$timeout, $limit]) {
            try {
                new HttpTransport(defaultTimeoutSeconds: $timeout, maxResponseBytes: $limit);
                self::fail('the settings must be rejected');
            } catch (ConfigurationException $exception) {
                self::assertStringContainsString('Invalid HttpTransport configuration', $exception->getMessage());
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function unaryByteCeilingReservesTheOverflowDetectionByte(): void
    {
        self::assertTrue(new HttpTransport(maxResponseBytes: PHP_INT_MAX - 1)->supports(Protocol::Http));
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(6490);
        new HttpTransport(maxResponseBytes: PHP_INT_MAX);
    }

    #[Test]
    public function eachTransportSupportsItsProtocol(): void
    {
        self::assertTrue(new HttpTransport()->supports(Protocol::Http));
        self::assertFalse(new HttpTransport()->supports(Protocol::GraphQL));
        self::assertTrue(new SseTransport()->supports(Protocol::Sse));
        self::assertFalse(new SseTransport()->supports(Protocol::Http));
    }

    private function request(string $method = 'GET', mixed $path = '/', mixed $payload = null): ServiceRequest
    {
        return new ServiceRequest(
            service: 'svc',
            method: $method,
            protocol: Protocol::Http,
            payload: $payload,
            metadata: ['_endpoint' => 'http://127.0.0.1:1', 'path' => $path],
        );
    }
}
