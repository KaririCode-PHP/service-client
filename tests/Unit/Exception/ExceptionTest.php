<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Exception;

use KaririCode\ServiceClient\Exception\TransportNotFoundException;
use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Exception\StreamRejectedException;
use KaririCode\ServiceClient\Exception\ServiceNotFoundException;
use KaririCode\ServiceClient\Exception\ResponseTooLargeException;
use KaririCode\ServiceClient\Exception\PayloadNotEncodableException;
use KaririCode\ServiceClient\Exception\InvalidPathException;
use KaririCode\ServiceClient\Exception\InvalidMethodException;
use KaririCode\ServiceClient\Exception\InvalidHeaderException;
use KaririCode\ServiceClient\Exception\InvalidEndpointException;
use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\ChannelClosedException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Protocol as ProtocolFamily;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Exception\Category;
use KaririCode\Exception\Failure;
use KaririCode\Exception\ProtocolException;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\CircuitOpenException;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\Exception\ResponseException;
use KaririCode\ServiceClient\Exception\ScCode;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Exception\UpstreamErrorException;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

final class ExceptionTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): ServiceClientException, ScCode, class-string, string}> */
    public static function exceptions(): iterable
    {
        yield 'service not found' => [static fn(): ServiceClientException => ServiceNotFoundException::serviceNotFound('payments'), ScCode::ServiceNotFound, Configuration::class, '[SC_6401] Service "payments" is not registered.'];
        yield 'transport not found' => [static fn(): ServiceClientException => TransportNotFoundException::transportNotFound(Protocol::Grpc, 'streaming'), ScCode::TransportNotFound, Configuration::class, '[SC_6402] No streaming transport supports Grpc.'];
        yield 'invalid configuration' => [static fn(): ServiceClientException => InvalidConfigurationException::retryAttemptsBelowOne(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid RetryInterceptor configuration: the number of attempts must be at least 1.'];
        yield 'invalid endpoint' => [static fn(): ServiceClientException => InvalidEndpointException::endpointPortOutOfRange(), ScCode::InvalidEndpoint, Configuration::class, '[SC_6491] Invalid service endpoint: the port is outside 1-65535.'];
        yield 'connection failed' => [static fn(): ServiceClientException => ConnectionFailedException::streamNotOpened('payments', new \RuntimeException('Connection refused')), ScCode::ConnectionFailed, Runtime::class, '[SC_6410] Connection to service "payments" failed (the previous exception says why).'];
        yield 'timeout' => [static fn(): ServiceClientException => TimeoutException::timeout('payments', 2.5), ScCode::Timeout, Runtime::class, '[SC_6411] Service "payments" did not answer within 2.5 s.'];
        yield 'timeout in whole seconds' => [static fn(): ServiceClientException => TimeoutException::timeout('payments', 30.0), ScCode::Timeout, Runtime::class, '[SC_6411] Service "payments" did not answer within 30 s.'];
        yield 'timeout in milliseconds' => [static fn(): ServiceClientException => TimeoutException::timeout('payments', 0.125), ScCode::Timeout, Runtime::class, '[SC_6411] Service "payments" did not answer within 0.125 s.'];
        yield 'transport error' => [static fn(): ServiceClientException => TransportErrorException::grpcInvokerMissing('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": no gRPC invoker is configured.'];
        yield 'stream rejected' => [static fn(): ServiceClientException => StreamRejectedException::streamRejected('events', 404), ScCode::StreamRejected, Runtime::class, '[SC_6421] Service "events" answered the stream request with status 404.'];
        yield 'response too large' => [static fn(): ServiceClientException => ResponseTooLargeException::responseTooLarge('files', 1024), ScCode::ResponseTooLarge, Runtime::class, '[SC_6422] Response of service "files" exceeds 1024 bytes.'];
        yield 'headers too large' => [static fn(): ServiceClientException => ResponseTooLargeException::headersTooLarge('files', 1024), ScCode::ResponseTooLarge, Runtime::class, '[SC_6422] Headers of the response of service "files" exceed 1024 bytes.'];
        yield 'channel closed' => [static fn(): ServiceClientException => ChannelClosedException::channelClosed('chat'), ScCode::ChannelClosed, Runtime::class, '[SC_6460] Channel to service "chat" is closed.'];
        yield 'upstream error' => [static fn(): ServiceClientException => UpstreamErrorException::serverError('payments', new ServiceResponse(statusCode: 503, body: null)), ScCode::UpstreamError, Runtime::class, '[SC_6423] Service "payments" answered with status 503.'];
        yield 'circuit open' => [static fn(): ServiceClientException => CircuitOpenException::circuitOpen('payments', 12), ScCode::CircuitOpen, Runtime::class, '[SC_6440] Circuit of service "payments" is open; call rejected; retry in 12 s.'];
        yield 'circuit open without a hint' => [static fn(): ServiceClientException => CircuitOpenException::circuitOpen('payments', null), ScCode::CircuitOpen, Runtime::class, '[SC_6440] Circuit of service "payments" is open; call rejected.'];
        yield 'response not decodable' => [static fn(): ServiceClientException => ResponseException::bodyNotJson(new \RuntimeException('Syntax error')), ScCode::ResponseNotDecodable, Runtime::class, '[SC_6430] Response body is not valid JSON (the previous exception says why).'];
        yield 'payload not encodable' => [static fn(): ServiceClientException => PayloadNotEncodableException::payloadNotJson(new \RuntimeException('Inf and NaN cannot be JSON encoded')), ScCode::PayloadNotEncodable, Validation::class, '[SC_6431] Request payload cannot be encoded as JSON (the previous exception says why).'];
        yield 'invalid header' => [static fn(): ServiceClientException => InvalidHeaderException::headerValueHasControlCharacters('X-Tenant'), ScCode::InvalidHeader, Validation::class, '[SC_6470] Header "X-Tenant" has a value with control characters.'];
        yield 'invalid method' => [static fn(): ServiceClientException => InvalidMethodException::methodNotAToken(), ScCode::InvalidMethod, Validation::class, '[SC_6471] The request method is not an HTTP token.'];
        yield 'invalid path' => [static fn(): ServiceClientException => InvalidPathException::invalidPath(), ScCode::InvalidPath, Validation::class, '[SC_6472] Request path contains control characters or spaces.'];
        yield 'defaultTimeoutNotPositive' => [static fn(): ServiceClientException => InvalidConfigurationException::defaultTimeoutNotPositive('TimeoutInterceptor'), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid TimeoutInterceptor configuration: the default timeout must be finite and greater than zero.'];
        yield 'basicUserHasAColon' => [static fn(): ServiceClientException => InvalidConfigurationException::basicUserHasAColon(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid AuthInterceptor configuration: a Basic user name cannot contain a colon.'];
        yield 'headerProviderMalformed' => [static fn(): ServiceClientException => InvalidConfigurationException::headerProviderMalformed(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid AuthInterceptor configuration: the header provider must return header names mapped to strings.'];
        yield 'tokenNotAString' => [static fn(): ServiceClientException => InvalidConfigurationException::tokenNotAString(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid AuthInterceptor configuration: the token closure must return a string.'];
        yield 'requestTimeoutNotPositive' => [static fn(): ServiceClientException => InvalidConfigurationException::requestTimeoutNotPositive(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid ServiceRequest configuration: the timeout must be finite and greater than zero.'];
        yield 'requestWithoutEndpoint' => [static fn(): ServiceClientException => InvalidConfigurationException::requestWithoutEndpoint(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid ServiceRequest configuration: the request has no endpoint; send it through ServiceClient.'];
        yield 'backoffBaseDelayNegative' => [static fn(): ServiceClientException => InvalidConfigurationException::backoffBaseDelayNegative(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid Backoff configuration: the base delay must not be negative.'];
        yield 'backoffMultiplierBelowOne' => [static fn(): ServiceClientException => InvalidConfigurationException::backoffMultiplierBelowOne(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid Backoff configuration: the multiplier must be finite and at least 1.'];
        yield 'backoffMaximumBelowBase' => [static fn(): ServiceClientException => InvalidConfigurationException::backoffMaximumBelowBase(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid Backoff configuration: the maximum delay must not be below the base delay.'];
        yield 'backoffJitterOutOfRange' => [static fn(): ServiceClientException => InvalidConfigurationException::backoffJitterOutOfRange(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid Backoff configuration: the jitter must be finite and between 0 and 1.'];
        yield 'httpLimitsNotPositive' => [static fn(): ServiceClientException => InvalidConfigurationException::httpLimitsNotPositive(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid HttpTransport configuration: the default timeout must be finite and positive, and the response size limit must be positive with room for its detection byte.'];
        yield 'rateLimitSettingsInvalid' => [static fn(): ServiceClientException => InvalidConfigurationException::rateLimitSettingsInvalid(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid RateLimitInterceptor configuration: the capacity must be at least 1 and the refill rate greater than zero.'];
        yield 'retryAttemptsBelowOne' => [static fn(): ServiceClientException => InvalidConfigurationException::retryAttemptsBelowOne(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid RetryInterceptor configuration: the number of attempts must be at least 1.'];
        yield 'circuitBreakerSettingsInvalid' => [static fn(): ServiceClientException => InvalidConfigurationException::circuitBreakerSettingsInvalid(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid CircuitBreakerInterceptor configuration: the failure threshold must be at least 1 and the open duration greater than zero.'];
        yield 'endpointHostInvalid' => [static fn(): ServiceClientException => InvalidEndpointException::endpointHostInvalid(), ScCode::InvalidEndpoint, Configuration::class, '[SC_6491] Invalid service endpoint: the host is not a host name or an IP address.'];
        yield 'endpointPortOutOfRange' => [static fn(): ServiceClientException => InvalidEndpointException::endpointPortOutOfRange(), ScCode::InvalidEndpoint, Configuration::class, '[SC_6491] Invalid service endpoint: the port is outside 1-65535.'];
        yield 'endpointBasePathInvalid' => [static fn(): ServiceClientException => InvalidEndpointException::endpointBasePathInvalid(), ScCode::InvalidEndpoint, Configuration::class, '[SC_6491] Invalid service endpoint: the base path must start with "/" and hold no query, fragment, space or control character.'];
        yield 'headerNameNotAToken' => [static fn(): ServiceClientException => InvalidHeaderException::headerNameNotAToken(), ScCode::InvalidHeader, Validation::class, '[SC_6470] A header name is not an HTTP token.'];
        yield 'headerValueHasControlCharacters' => [static fn(): ServiceClientException => InvalidHeaderException::headerValueHasControlCharacters('X-Tenant'), ScCode::InvalidHeader, Validation::class, '[SC_6470] Header "X-Tenant" has a value with control characters.'];
        yield 'methodNotAToken' => [static fn(): ServiceClientException => InvalidMethodException::methodNotAToken(), ScCode::InvalidMethod, Validation::class, '[SC_6471] The request method is not an HTTP token.'];
        yield 'payloadNotJson' => [static fn(): ServiceClientException => PayloadNotEncodableException::payloadNotJson(), ScCode::PayloadNotEncodable, Validation::class, '[SC_6431] Request payload cannot be encoded as JSON (the previous exception says why).'];
        yield 'bodyNotJson' => [static fn(): ServiceClientException => ResponseException::bodyNotJson(), ScCode::ResponseNotDecodable, Runtime::class, '[SC_6430] Response body is not valid JSON (the previous exception says why).'];
        yield 'channelNotOpened' => [static fn(): ServiceClientException => ConnectionFailedException::channelNotOpened('payments'), ScCode::ConnectionFailed, Runtime::class, '[SC_6410] Connection to service "payments" failed: an interceptor answered without opening the channel.'];
        yield 'streamNotOpened' => [static fn(): ServiceClientException => ConnectionFailedException::streamNotOpened('payments'), ScCode::ConnectionFailed, Runtime::class, '[SC_6410] Connection to service "payments" failed (the previous exception says why).'];
        yield 'notAnEventStream' => [static fn(): ServiceClientException => TransportErrorException::notAnEventStream('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the response is not a text/event-stream.'];
        yield 'webSocketFactoryMissing' => [static fn(): ServiceClientException => TransportErrorException::webSocketFactoryMissing('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": no WebSocket channel factory is configured.'];
        yield 'webSocketFactoryReturnedNoChannel' => [static fn(): ServiceClientException => TransportErrorException::webSocketFactoryReturnedNoChannel('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the WebSocket channel factory did not return a Channel.'];
        yield 'grpcInvokerMissing' => [static fn(): ServiceClientException => TransportErrorException::grpcInvokerMissing('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": no gRPC invoker is configured.'];
        yield 'grpcInvokerFailed' => [static fn(): ServiceClientException => TransportErrorException::grpcInvokerFailed('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the gRPC invoker failed.'];
        yield 'grpcStatusMissing' => [static fn(): ServiceClientException => TransportErrorException::grpcStatusMissing('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the gRPC invoker returned no status code.'];
        yield 'bodyCutShort' => [static fn(): ServiceClientException => TransportErrorException::bodyCutShort('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the response body ended before its stated end.'];
        yield 'bodyFramingInvalid' => [static fn(): ServiceClientException => TransportErrorException::bodyFramingInvalid('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the header fields or chunks of the response do not say where its body ends.'];
        yield 'statusMissing' => [static fn(): ServiceClientException => TransportErrorException::statusMissing('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the response has no HTTP status code.'];
        yield 'headersCutShort' => [static fn(): ServiceClientException => TransportErrorException::headersCutShort('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the response ended inside its headers.'];
        yield 'headerLineInvalid' => [static fn(): ServiceClientException => TransportErrorException::headerLineInvalid('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the response has a line in its headers that is not a header.'];
        yield 'bodyNotRead' => [static fn(): ServiceClientException => TransportErrorException::bodyNotRead('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the response body could not be read.'];
    }

    /**
     * What a handler reads instead of the message (Specification 4.8.1 §8.4; ADR-012).
     *
     * @return iterable<string, array{\Closure(): Throwable, array<string, mixed>}>
     */
    public static function failureData(): iterable
    {
        yield 'serviceNotFound' => [static fn(): Throwable => ServiceNotFoundException::serviceNotFound('payments'), ['service' => 'payments']];
        yield 'transportNotFound' => [static fn(): Throwable => TransportNotFoundException::transportNotFound(Protocol::Grpc, 'streaming'), ['protocol' => Protocol::Grpc, 'pattern' => 'streaming']];
        yield 'defaultTimeoutNotPositive' => [static fn(): Throwable => InvalidConfigurationException::defaultTimeoutNotPositive('TimeoutInterceptor'), ['component' => 'TimeoutInterceptor']];
        yield 'basicUserHasAColon' => [static fn(): Throwable => InvalidConfigurationException::basicUserHasAColon(), ['component' => 'AuthInterceptor']];
        yield 'headerProviderMalformed' => [static fn(): Throwable => InvalidConfigurationException::headerProviderMalformed(), ['component' => 'AuthInterceptor']];
        yield 'tokenNotAString' => [static fn(): Throwable => InvalidConfigurationException::tokenNotAString(), ['component' => 'AuthInterceptor']];
        yield 'requestTimeoutNotPositive' => [static fn(): Throwable => InvalidConfigurationException::requestTimeoutNotPositive(), ['component' => 'ServiceRequest']];
        yield 'requestWithoutEndpoint' => [static fn(): Throwable => InvalidConfigurationException::requestWithoutEndpoint(), ['component' => 'ServiceRequest']];
        yield 'backoffBaseDelayNegative' => [static fn(): Throwable => InvalidConfigurationException::backoffBaseDelayNegative(), ['component' => 'Backoff']];
        yield 'backoffMultiplierBelowOne' => [static fn(): Throwable => InvalidConfigurationException::backoffMultiplierBelowOne(), ['component' => 'Backoff']];
        yield 'backoffMaximumBelowBase' => [static fn(): Throwable => InvalidConfigurationException::backoffMaximumBelowBase(), ['component' => 'Backoff']];
        yield 'backoffJitterOutOfRange' => [static fn(): Throwable => InvalidConfigurationException::backoffJitterOutOfRange(), ['component' => 'Backoff']];
        yield 'httpLimitsNotPositive' => [static fn(): Throwable => InvalidConfigurationException::httpLimitsNotPositive(), ['component' => 'HttpTransport']];
        yield 'rateLimitSettingsInvalid' => [static fn(): Throwable => InvalidConfigurationException::rateLimitSettingsInvalid(), ['component' => 'RateLimitInterceptor']];
        yield 'retryAttemptsBelowOne' => [static fn(): Throwable => InvalidConfigurationException::retryAttemptsBelowOne(), ['component' => 'RetryInterceptor']];
        yield 'circuitBreakerSettingsInvalid' => [static fn(): Throwable => InvalidConfigurationException::circuitBreakerSettingsInvalid(), ['component' => 'CircuitBreakerInterceptor']];
        yield 'endpointHostInvalid' => [static fn(): Throwable => InvalidEndpointException::endpointHostInvalid(), []];
        yield 'endpointPortOutOfRange' => [static fn(): Throwable => InvalidEndpointException::endpointPortOutOfRange(), []];
        yield 'endpointBasePathInvalid' => [static fn(): Throwable => InvalidEndpointException::endpointBasePathInvalid(), []];
        yield 'headerNameNotAToken' => [static fn(): Throwable => InvalidHeaderException::headerNameNotAToken(), []];
        yield 'headerValueHasControlCharacters' => [static fn(): Throwable => InvalidHeaderException::headerValueHasControlCharacters('X-Tenant'), ['header' => 'X-Tenant']];
        yield 'methodNotAToken' => [static fn(): Throwable => InvalidMethodException::methodNotAToken(), []];
        yield 'payloadNotJson' => [static fn(): Throwable => PayloadNotEncodableException::payloadNotJson(), []];
        yield 'channelNotOpened' => [static fn(): Throwable => ConnectionFailedException::channelNotOpened('payments'), ['service' => 'payments']];
        yield 'streamNotOpened' => [static fn(): Throwable => ConnectionFailedException::streamNotOpened('payments'), ['service' => 'payments']];
        yield 'notAnEventStream' => [static fn(): Throwable => TransportErrorException::notAnEventStream('users'), ['service' => 'users']];
        yield 'webSocketFactoryMissing' => [static fn(): Throwable => TransportErrorException::webSocketFactoryMissing('users'), ['service' => 'users']];
        yield 'webSocketFactoryReturnedNoChannel' => [static fn(): Throwable => TransportErrorException::webSocketFactoryReturnedNoChannel('users'), ['service' => 'users']];
        yield 'grpcInvokerMissing' => [static fn(): Throwable => TransportErrorException::grpcInvokerMissing('users'), ['service' => 'users']];
        yield 'grpcInvokerFailed' => [static fn(): Throwable => TransportErrorException::grpcInvokerFailed('users'), ['service' => 'users']];
        yield 'grpcStatusMissing' => [static fn(): Throwable => TransportErrorException::grpcStatusMissing('users'), ['service' => 'users']];
        yield 'bodyCutShort' => [static fn(): Throwable => TransportErrorException::bodyCutShort('users'), ['service' => 'users']];
        yield 'bodyFramingInvalid' => [static fn(): Throwable => TransportErrorException::bodyFramingInvalid('users'), ['service' => 'users']];
        yield 'statusMissing' => [static fn(): Throwable => TransportErrorException::statusMissing('users'), ['service' => 'users']];
        yield 'headersCutShort' => [static fn(): Throwable => TransportErrorException::headersCutShort('users'), ['service' => 'users']];
        yield 'headerLineInvalid' => [static fn(): Throwable => TransportErrorException::headerLineInvalid('users'), ['service' => 'users']];
        yield 'bodyNotRead' => [static fn(): Throwable => TransportErrorException::bodyNotRead('users'), ['service' => 'users']];
        yield 'timeout' => [static fn(): Throwable => TimeoutException::timeout('payments', 2.5), ['service' => 'payments', 'seconds' => 2.5]];
        yield 'streamRejected' => [static fn(): Throwable => StreamRejectedException::streamRejected('events', 404), ['service' => 'events', 'status' => 404]];
        yield 'responseTooLarge' => [static fn(): Throwable => ResponseTooLargeException::responseTooLarge('files', 1024), ['service' => 'files', 'limit' => 1024]];
        yield 'headersTooLarge' => [static fn(): Throwable => ResponseTooLargeException::headersTooLarge('files', 1024), ['service' => 'files', 'limit' => 1024]];
        yield 'channelClosed' => [static fn(): Throwable => ChannelClosedException::channelClosed('chat'), ['service' => 'chat']];
    }

    /**
     * @param \Closure(): Throwable $build
     * @param array<string, mixed>   $data
     */
    #[DataProvider('failureData')]
    #[Test]
    public function eachFailureCarriesItsData(\Closure $build, array $data): void
    {
        $failure = $build();
        $carried = [];

        foreach (new \ReflectionObject($failure)->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $value = $property->getValue($failure);

            if ($property->getDeclaringClass()->getName() === $failure::class && null !== $value && '' !== $value && [] !== $value) {
                $carried[$property->getName()] = $value;
            }
        }

        self::assertSame($data, $carried);
    }

    #[Test]
    public function legacyFactoriesAreAbsent(): void
    {
        foreach ([[ConfigurationException::class, 'invalidConfiguration'], [ConfigurationException::class, 'invalidEndpoint'], [RequestException::class, 'invalidHeader'], [RequestException::class, 'invalidMethod'], [RequestException::class, 'payloadNotEncodable'], [ResponseException::class, 'notDecodable'], [TransportException::class, 'connectionFailed'], [TransportException::class, 'transportError']] as [$class, $method]) {
            self::assertFalse(method_exists($class, $method), $method);
        }
    }

    #[Test]
    public function oldGroupsAreCatchMarkersAndResponseConstructorIsPrivate(): void
    {
        foreach ([ConfigurationException::class, RequestException::class, TransportException::class] as $class) {
            self::assertTrue(interface_exists($class));
            self::assertContains(ServiceClientException::class, new \ReflectionClass($class)->getInterfaceNames());
        }
        self::assertTrue(new \ReflectionMethod(ResponseException::class, '__construct')->isPrivate());
    }

    /**
     * The exceptions are built inside the test, not in the provider, so
     * mutation testing attributes their messages to it.
     *
     * @param \Closure(): ServiceClientException $build
     * @param class-string                        $family
     */
    #[DataProvider('exceptions')]
    #[Test]
    public function everyExceptionIsCodedInItsFamily(\Closure $build, ScCode $code, string $family, string $message): void
    {
        $exception = $build();
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertInstanceOf($family, $exception);
        self::assertSame($message, $exception->getMessage());
    }

    #[Test]
    public function quotedNamesCannotForgeALogLine(): void
    {
        $message = ServiceNotFoundException::serviceNotFound("pay\nments\u{202E}")->getMessage();

        self::assertStringNotContainsString("\n", $message);
        self::assertStringNotContainsString("\u{202E}", $message);
        self::assertStringContainsString('pay\\nments', $message);
    }

    #[Test]
    public function previousExceptionsAreKept(): void
    {
        $cause = new \RuntimeException('socket closed');

        self::assertSame($cause, TransportErrorException::grpcInvokerFailed('svc', $cause)->getPrevious());
        self::assertSame($cause, ResponseException::bodyNotJson($cause)->getPrevious());
        self::assertSame($cause, PayloadNotEncodableException::payloadNotJson($cause)->getPrevious());
        self::assertSame($cause, CircuitOpenException::circuitOpen('svc', null, $cause)->getPrevious());
        self::assertNull(TransportErrorException::grpcInvokerMissing('svc')->getPrevious());
        self::assertNull(CircuitOpenException::circuitOpen('svc', null)->getPrevious());
    }

    #[Test]
    public function circuitOpenIsTheContractsRejection(): void
    {
        $exception = CircuitOpenException::circuitOpen('payments', 9);

        self::assertTrue(new \ReflectionClass($exception)->implementsInterface(CallNotPermittedException::class));
        self::assertSame(9, $exception->retryAfterSeconds);
        self::assertSame('payments', $exception->service);
    }

    /** ADR-011: the peer is at fault, so the caller gets a generic text, not the decoder's reason. */
    #[Test]
    public function aMalformedResponseIsOnlyARuntimeFault(): void
    {
        $exception = ResponseException::bodyNotJson(new \RuntimeException('Syntax error'));
        $failure = Failure::of($exception);

        self::assertSame(Category::Runtime, $failure->category);
        self::assertFalse($failure->category->isClientFault());
        self::assertStringNotContainsString('Syntax error', $failure->message);
        self::assertFalse(new \ReflectionClass($exception)->implementsInterface(ProtocolFamily::class));
        self::assertFalse(new \ReflectionClass($exception)->isSubclassOf(ProtocolException::class));
    }

    #[Test]
    public function upstreamErrorCarriesTheResponse(): void
    {
        $response = new ServiceResponse(statusCode: 502, body: 'bad gateway');

        self::assertSame($response, UpstreamErrorException::serverError('svc', $response)->response);
    }

    #[Test]
    public function theCodeTableBelongsToBlock6400(): void
    {
        self::assertSame('SC', ScCode::prefix());
        self::assertSame(6400, ScCode::block()->first);
        self::assertSame(6499, ScCode::block()->last);
    }
}
