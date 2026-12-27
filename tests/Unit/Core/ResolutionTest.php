<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core;

use KaririCode\ServiceClient\Contract\BidirectionalTransport;
use KaririCode\ServiceClient\Contract\Channel;
use KaririCode\ServiceClient\Contract\StreamingTransport;
use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Core\MapServiceResolver;
use KaririCode\ServiceClient\Core\ServiceConfiguration;
use KaririCode\ServiceClient\Core\TransportRegistry;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Tests\Unit\Double\FakeChannel;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ResolutionTest extends TestCase
{
    #[Test]
    public function theMapResolverResolvesRegisteredServices(): void
    {
        $resolver = new MapServiceResolver();
        $endpoint = new ServiceEndpoint(host: 'payments.internal', port: 443, protocol: Protocol::Http);
        $resolver->register('payments', $endpoint);

        self::assertTrue($resolver->has('payments'));
        self::assertFalse($resolver->has('ledger'));
        self::assertSame($endpoint, $resolver->resolve('payments'));
    }

    #[Test]
    public function anUnknownServiceIsAConfigurationError(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(6401);
        $this->expectExceptionMessage('Service "ledger" is not registered.');

        new MapServiceResolver()->resolve('ledger');
    }

    #[Test]
    public function registeringAgainReplacesTheEndpoint(): void
    {
        $resolver = new MapServiceResolver();
        $resolver->register('svc', new ServiceEndpoint(host: 'old.internal', port: 443, protocol: Protocol::Http));
        $resolver->register('svc', new ServiceEndpoint(host: 'new.internal', port: 443, protocol: Protocol::Http));

        self::assertSame('new.internal', $resolver->resolve('svc')->host);
    }

    #[Test]
    public function theRegistryPicksTheFirstTransportThatSupportsTheProtocol(): void
    {
        $registry = new TransportRegistry();
        $grpc = $this->unary(Protocol::Grpc);
        $firstHttp = $this->unary(Protocol::Http);
        $secondHttp = $this->unary(Protocol::Http);
        $registry->registerTransport($grpc);
        $registry->registerTransport($firstHttp);
        $registry->registerTransport($secondHttp);

        self::assertSame($firstHttp, $registry->transport(Protocol::Http));
        self::assertSame($grpc, $registry->transport(Protocol::Grpc));
    }

    #[Test]
    public function eachCallPatternHasItsOwnTransports(): void
    {
        $registry = new TransportRegistry();
        $streaming = $this->streaming(Protocol::Sse);
        $bidirectional = $this->bidirectional(Protocol::WebSocket);
        $registry->registerStreamingTransport($this->streaming(Protocol::Grpc));
        $registry->registerStreamingTransport($streaming);
        $registry->registerBidirectionalTransport($this->bidirectional(Protocol::Grpc));
        $registry->registerBidirectionalTransport($bidirectional);

        self::assertSame($streaming, $registry->streamingTransport(Protocol::Sse));
        self::assertSame($bidirectional, $registry->bidirectionalTransport(Protocol::WebSocket));
    }

    #[Test]
    public function aMissingUnaryTransportNamesThePattern(): void
    {
        $registry = new TransportRegistry();
        $registry->registerStreamingTransport($this->streaming(Protocol::Http));

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(6402);
        $this->expectExceptionMessage('No unary transport supports Http.');

        $registry->transport(Protocol::Http);
    }

    #[Test]
    public function aMissingStreamingTransportNamesThePattern(): void
    {
        $registry = new TransportRegistry();
        $registry->registerTransport($this->unary(Protocol::Sse));

        $this->expectExceptionMessage('No streaming transport supports Sse.');

        $registry->streamingTransport(Protocol::Sse);
    }

    #[Test]
    public function aMissingBidirectionalTransportNamesThePattern(): void
    {
        $registry = new TransportRegistry();
        $registry->registerBidirectionalTransport($this->bidirectional(Protocol::Grpc));

        $this->expectExceptionMessage('No bidirectional transport supports WebSocket.');

        $registry->bidirectionalTransport(Protocol::WebSocket);
    }

    #[Test]
    public function aServiceConfigurationRejectsANonPositiveTimeout(): void
    {
        $endpoint = new ServiceEndpoint(host: 'svc.internal', port: 443, protocol: Protocol::Http);

        self::assertSame(0.5, new ServiceConfiguration(endpoint: $endpoint, defaultTimeoutSeconds: 0.5)->defaultTimeoutSeconds);
        self::assertNull(new ServiceConfiguration(endpoint: $endpoint)->defaultTimeoutSeconds);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Invalid ServiceConfiguration configuration: the default timeout must be finite and greater than zero.');

        new ServiceConfiguration(endpoint: $endpoint, defaultTimeoutSeconds: 0.0);
    }

    private function unary(Protocol $protocol): Transport
    {
        return new readonly class ($protocol) implements Transport {
            public function __construct(private Protocol $protocol) {}

            #[\Override]
            public function send(ServiceRequest $request): ServiceResponse
            {
                return new ServiceResponse(statusCode: 200, body: null);
            }

            #[\Override]
            public function supports(Protocol $protocol): bool
            {
                return $protocol === $this->protocol;
            }
        };
    }

    private function streaming(Protocol $protocol): StreamingTransport
    {
        return new readonly class ($protocol) implements StreamingTransport {
            public function __construct(private Protocol $protocol) {}

            #[\Override]
            public function stream(ServiceRequest $request): \Generator
            {
                yield new ServiceResponse(statusCode: 200, body: null);
            }

            #[\Override]
            public function supports(Protocol $protocol): bool
            {
                return $protocol === $this->protocol;
            }
        };
    }

    private function bidirectional(Protocol $protocol): BidirectionalTransport
    {
        return new readonly class ($protocol) implements BidirectionalTransport {
            public function __construct(private Protocol $protocol) {}

            #[\Override]
            public function connect(ServiceRequest $request): Channel
            {
                return new FakeChannel();
            }

            #[\Override]
            public function supports(Protocol $protocol): bool
            {
                return $protocol === $this->protocol;
            }
        };
    }
}
