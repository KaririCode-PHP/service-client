<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Exception;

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
        yield 'service not found' => [static fn(): ServiceClientException => ConfigurationException::serviceNotFound('payments'), ScCode::ServiceNotFound, Configuration::class, '[SC_6401] Service "payments" is not registered.'];
        yield 'transport not found' => [static fn(): ServiceClientException => ConfigurationException::transportNotFound(Protocol::Grpc, 'streaming'), ScCode::TransportNotFound, Configuration::class, '[SC_6402] No streaming transport supports Grpc.'];
        yield 'invalid configuration' => [static fn(): ServiceClientException => ConfigurationException::invalidConfiguration('RetryInterceptor', 'the number of attempts must be at least 1'), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid RetryInterceptor configuration: the number of attempts must be at least 1.'];
        yield 'invalid endpoint' => [static fn(): ServiceClientException => ConfigurationException::invalidEndpoint('the port 0 is outside 1-65535'), ScCode::InvalidEndpoint, Configuration::class, '[SC_6491] Invalid service endpoint: the port 0 is outside 1-65535.'];
        yield 'connection failed' => [static fn(): ServiceClientException => TransportException::connectionFailed('payments', 'Connection refused'), ScCode::ConnectionFailed, Runtime::class, '[SC_6410] Connection to service "payments" failed: Connection refused.'];
        yield 'timeout' => [static fn(): ServiceClientException => TransportException::timeout('payments', 2.5), ScCode::Timeout, Runtime::class, '[SC_6411] Service "payments" did not answer within 2.5 s.'];
        yield 'timeout in whole seconds' => [static fn(): ServiceClientException => TransportException::timeout('payments', 30.0), ScCode::Timeout, Runtime::class, '[SC_6411] Service "payments" did not answer within 30 s.'];
        yield 'timeout in milliseconds' => [static fn(): ServiceClientException => TransportException::timeout('payments', 0.125), ScCode::Timeout, Runtime::class, '[SC_6411] Service "payments" did not answer within 0.125 s.'];
        yield 'transport error' => [static fn(): ServiceClientException => TransportException::transportError('users', 'no gRPC invoker is configured'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": no gRPC invoker is configured.'];
        yield 'stream rejected' => [static fn(): ServiceClientException => TransportException::streamRejected('events', 404), ScCode::StreamRejected, Runtime::class, '[SC_6421] Service "events" answered the stream request with status 404.'];
        yield 'response too large' => [static fn(): ServiceClientException => TransportException::responseTooLarge('files', 1024), ScCode::ResponseTooLarge, Runtime::class, '[SC_6422] Response of service "files" exceeds 1024 bytes.'];
        yield 'channel closed' => [static fn(): ServiceClientException => TransportException::channelClosed('chat'), ScCode::ChannelClosed, Runtime::class, '[SC_6460] Channel to service "chat" is closed.'];
        yield 'upstream error' => [static fn(): ServiceClientException => UpstreamErrorException::serverError('payments', new ServiceResponse(statusCode: 503, body: null)), ScCode::UpstreamError, Runtime::class, '[SC_6423] Service "payments" answered with status 503.'];
        yield 'circuit open' => [static fn(): ServiceClientException => CircuitOpenException::circuitOpen('payments', 12), ScCode::CircuitOpen, Runtime::class, '[SC_6440] Circuit of service "payments" is open; call rejected; retry in 12 s.'];
        yield 'circuit open without a hint' => [static fn(): ServiceClientException => CircuitOpenException::circuitOpen('payments', null), ScCode::CircuitOpen, Runtime::class, '[SC_6440] Circuit of service "payments" is open; call rejected.'];
        yield 'response not decodable' => [static fn(): ServiceClientException => ResponseException::notDecodable('Syntax error'), ScCode::ResponseNotDecodable, ProtocolFamily::class, '[SC_6430] Response body is not valid JSON: Syntax error.'];
        yield 'payload not encodable' => [static fn(): ServiceClientException => RequestException::payloadNotEncodable('Inf and NaN cannot be JSON encoded'), ScCode::PayloadNotEncodable, Validation::class, '[SC_6431] Request payload cannot be encoded as JSON: Inf and NaN cannot be JSON encoded.'];
        yield 'invalid header' => [static fn(): ServiceClientException => RequestException::invalidHeader('X-Tenant'), ScCode::InvalidHeader, Validation::class, '[SC_6470] Header "X-Tenant" has a name that is not a token or a value with control characters.'];
        yield 'invalid method' => [static fn(): ServiceClientException => RequestException::invalidMethod('GET /'), ScCode::InvalidMethod, Validation::class, '[SC_6471] Method "GET /" is not an HTTP token.'];
        yield 'invalid path' => [static fn(): ServiceClientException => RequestException::invalidPath(), ScCode::InvalidPath, Validation::class, '[SC_6472] Request path contains control characters or spaces.'];
        yield 'defaultTimeoutNotPositive' => [static fn(): ServiceClientException => ConfigurationException::defaultTimeoutNotPositive('TimeoutInterceptor'), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid TimeoutInterceptor configuration: the default timeout must be finite and greater than zero.'];
        yield 'basicUserHasAColon' => [static fn(): ServiceClientException => ConfigurationException::basicUserHasAColon(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid AuthInterceptor configuration: a Basic user name cannot contain a colon.'];
        yield 'headerProviderMalformed' => [static fn(): ServiceClientException => ConfigurationException::headerProviderMalformed(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid AuthInterceptor configuration: the header provider must return header names mapped to strings.'];
        yield 'tokenNotAString' => [static fn(): ServiceClientException => ConfigurationException::tokenNotAString(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid AuthInterceptor configuration: the token closure must return a string.'];
        yield 'requestTimeoutNotPositive' => [static fn(): ServiceClientException => ConfigurationException::requestTimeoutNotPositive(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid ServiceRequest configuration: the timeout must be finite and greater than zero.'];
        yield 'requestWithoutEndpoint' => [static fn(): ServiceClientException => ConfigurationException::requestWithoutEndpoint(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid ServiceRequest configuration: the request has no endpoint; send it through ServiceClient.'];
        yield 'backoffBaseDelayNegative' => [static fn(): ServiceClientException => ConfigurationException::backoffBaseDelayNegative(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid Backoff configuration: the base delay must not be negative.'];
        yield 'backoffMultiplierBelowOne' => [static fn(): ServiceClientException => ConfigurationException::backoffMultiplierBelowOne(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid Backoff configuration: the multiplier must be at least 1.'];
        yield 'backoffMaximumBelowBase' => [static fn(): ServiceClientException => ConfigurationException::backoffMaximumBelowBase(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid Backoff configuration: the maximum delay must not be below the base delay.'];
        yield 'backoffJitterOutOfRange' => [static fn(): ServiceClientException => ConfigurationException::backoffJitterOutOfRange(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid Backoff configuration: the jitter must be between 0 and 1.'];
        yield 'httpLimitsNotPositive' => [static fn(): ServiceClientException => ConfigurationException::httpLimitsNotPositive(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid HttpTransport configuration: the default timeout must be finite and positive, and the response size limit must be positive with room for its detection byte.'];
        yield 'rateLimitSettingsInvalid' => [static fn(): ServiceClientException => ConfigurationException::rateLimitSettingsInvalid(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid RateLimitInterceptor configuration: the capacity must be at least 1 and the refill rate greater than zero.'];
        yield 'retryAttemptsBelowOne' => [static fn(): ServiceClientException => ConfigurationException::retryAttemptsBelowOne(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid RetryInterceptor configuration: the number of attempts must be at least 1.'];
        yield 'circuitBreakerSettingsInvalid' => [static fn(): ServiceClientException => ConfigurationException::circuitBreakerSettingsInvalid(), ScCode::InvalidConfiguration, Configuration::class, '[SC_6490] Invalid CircuitBreakerInterceptor configuration: the failure threshold must be at least 1 and the open duration greater than zero.'];
        yield 'endpointHostInvalid' => [static fn(): ServiceClientException => ConfigurationException::endpointHostInvalid(), ScCode::InvalidEndpoint, Configuration::class, '[SC_6491] Invalid service endpoint: the host is not a host name or an IP address.'];
        yield 'endpointPortOutOfRange' => [static fn(): ServiceClientException => ConfigurationException::endpointPortOutOfRange(), ScCode::InvalidEndpoint, Configuration::class, '[SC_6491] Invalid service endpoint: the port is outside 1-65535.'];
        yield 'endpointBasePathInvalid' => [static fn(): ServiceClientException => ConfigurationException::endpointBasePathInvalid(), ScCode::InvalidEndpoint, Configuration::class, '[SC_6491] Invalid service endpoint: the base path must start with "/" and hold no query, fragment, space or control character.'];
        yield 'headerNameNotAToken' => [static fn(): ServiceClientException => RequestException::headerNameNotAToken(), ScCode::InvalidHeader, Validation::class, '[SC_6470] A header name is not an HTTP token.'];
        yield 'headerValueHasControlCharacters' => [static fn(): ServiceClientException => RequestException::headerValueHasControlCharacters('X-Tenant'), ScCode::InvalidHeader, Validation::class, '[SC_6470] Header "X-Tenant" has a value with control characters.'];
        yield 'methodNotAToken' => [static fn(): ServiceClientException => RequestException::methodNotAToken(), ScCode::InvalidMethod, Validation::class, '[SC_6471] The request method is not an HTTP token.'];
        yield 'payloadNotJson' => [static fn(): ServiceClientException => RequestException::payloadNotJson(), ScCode::PayloadNotEncodable, Validation::class, '[SC_6431] Request payload cannot be encoded as JSON (the previous exception says why).'];
        yield 'bodyNotJson' => [static fn(): ServiceClientException => ResponseException::bodyNotJson(), ScCode::ResponseNotDecodable, ProtocolFamily::class, '[SC_6430] Response body is not valid JSON (the previous exception says why).'];
        yield 'channelNotOpened' => [static fn(): ServiceClientException => TransportException::channelNotOpened('payments'), ScCode::ConnectionFailed, Runtime::class, '[SC_6410] Connection to service "payments" failed: an interceptor answered without opening the channel.'];
        yield 'streamNotOpened' => [static fn(): ServiceClientException => TransportException::streamNotOpened('payments'), ScCode::ConnectionFailed, Runtime::class, '[SC_6410] Connection to service "payments" failed (the previous exception says why).'];
        yield 'notAnEventStream' => [static fn(): ServiceClientException => TransportException::notAnEventStream('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the response is not a text/event-stream.'];
        yield 'webSocketFactoryMissing' => [static fn(): ServiceClientException => TransportException::webSocketFactoryMissing('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": no WebSocket channel factory is configured.'];
        yield 'webSocketFactoryReturnedNoChannel' => [static fn(): ServiceClientException => TransportException::webSocketFactoryReturnedNoChannel('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the WebSocket channel factory did not return a Channel.'];
        yield 'grpcInvokerMissing' => [static fn(): ServiceClientException => TransportException::grpcInvokerMissing('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": no gRPC invoker is configured.'];
        yield 'grpcInvokerFailed' => [static fn(): ServiceClientException => TransportException::grpcInvokerFailed('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the gRPC invoker failed.'];
        yield 'grpcStatusMissing' => [static fn(): ServiceClientException => TransportException::grpcStatusMissing('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the gRPC invoker returned no status code.'];
        yield 'bodyNotRead' => [static fn(): ServiceClientException => TransportException::bodyNotRead('users'), ScCode::TransportError, Runtime::class, '[SC_6420] Transport error calling service "users": the response body could not be read.'];
    }

    /**
     * What a handler reads instead of the message (Specification 4.8.1 §8.4; ADR-012).
     *
     * @return iterable<string, array{\Closure(): Throwable, array<string, mixed>}>
     */
    public static function failureData(): iterable
    {
        yield 'serviceNotFound' => [static fn(): Throwable => ConfigurationException::serviceNotFound('payments'), ['service' => 'payments']];
        yield 'transportNotFound' => [static fn(): Throwable => ConfigurationException::transportNotFound(Protocol::Grpc, 'streaming'), ['protocol' => Protocol::Grpc, 'pattern' => 'streaming']];
        yield 'defaultTimeoutNotPositive' => [static fn(): Throwable => ConfigurationException::defaultTimeoutNotPositive('TimeoutInterceptor'), ['component' => 'TimeoutInterceptor']];
        yield 'basicUserHasAColon' => [static fn(): Throwable => ConfigurationException::basicUserHasAColon(), ['component' => 'AuthInterceptor']];
        yield 'headerProviderMalformed' => [static fn(): Throwable => ConfigurationException::headerProviderMalformed(), ['component' => 'AuthInterceptor']];
        yield 'tokenNotAString' => [static fn(): Throwable => ConfigurationException::tokenNotAString(), ['component' => 'AuthInterceptor']];
        yield 'requestTimeoutNotPositive' => [static fn(): Throwable => ConfigurationException::requestTimeoutNotPositive(), ['component' => 'ServiceRequest']];
        yield 'requestWithoutEndpoint' => [static fn(): Throwable => ConfigurationException::requestWithoutEndpoint(), ['component' => 'ServiceRequest']];
        yield 'backoffBaseDelayNegative' => [static fn(): Throwable => ConfigurationException::backoffBaseDelayNegative(), ['component' => 'Backoff']];
        yield 'backoffMultiplierBelowOne' => [static fn(): Throwable => ConfigurationException::backoffMultiplierBelowOne(), ['component' => 'Backoff']];
        yield 'backoffMaximumBelowBase' => [static fn(): Throwable => ConfigurationException::backoffMaximumBelowBase(), ['component' => 'Backoff']];
        yield 'backoffJitterOutOfRange' => [static fn(): Throwable => ConfigurationException::backoffJitterOutOfRange(), ['component' => 'Backoff']];
        yield 'httpLimitsNotPositive' => [static fn(): Throwable => ConfigurationException::httpLimitsNotPositive(), ['component' => 'HttpTransport']];
        yield 'rateLimitSettingsInvalid' => [static fn(): Throwable => ConfigurationException::rateLimitSettingsInvalid(), ['component' => 'RateLimitInterceptor']];
        yield 'retryAttemptsBelowOne' => [static fn(): Throwable => ConfigurationException::retryAttemptsBelowOne(), ['component' => 'RetryInterceptor']];
        yield 'circuitBreakerSettingsInvalid' => [static fn(): Throwable => ConfigurationException::circuitBreakerSettingsInvalid(), ['component' => 'CircuitBreakerInterceptor']];
        yield 'endpointHostInvalid' => [static fn(): Throwable => ConfigurationException::endpointHostInvalid(), []];
        yield 'endpointPortOutOfRange' => [static fn(): Throwable => ConfigurationException::endpointPortOutOfRange(), []];
        yield 'endpointBasePathInvalid' => [static fn(): Throwable => ConfigurationException::endpointBasePathInvalid(), []];
        yield 'headerNameNotAToken' => [static fn(): Throwable => RequestException::headerNameNotAToken(), []];
        yield 'headerValueHasControlCharacters' => [static fn(): Throwable => RequestException::headerValueHasControlCharacters('X-Tenant'), ['header' => 'X-Tenant']];
        yield 'methodNotAToken' => [static fn(): Throwable => RequestException::methodNotAToken(), []];
        yield 'payloadNotJson' => [static fn(): Throwable => RequestException::payloadNotJson(), []];
        yield 'channelNotOpened' => [static fn(): Throwable => TransportException::channelNotOpened('payments'), ['service' => 'payments']];
        yield 'streamNotOpened' => [static fn(): Throwable => TransportException::streamNotOpened('payments'), ['service' => 'payments']];
        yield 'notAnEventStream' => [static fn(): Throwable => TransportException::notAnEventStream('users'), ['service' => 'users']];
        yield 'webSocketFactoryMissing' => [static fn(): Throwable => TransportException::webSocketFactoryMissing('users'), ['service' => 'users']];
        yield 'webSocketFactoryReturnedNoChannel' => [static fn(): Throwable => TransportException::webSocketFactoryReturnedNoChannel('users'), ['service' => 'users']];
        yield 'grpcInvokerMissing' => [static fn(): Throwable => TransportException::grpcInvokerMissing('users'), ['service' => 'users']];
        yield 'grpcInvokerFailed' => [static fn(): Throwable => TransportException::grpcInvokerFailed('users'), ['service' => 'users']];
        yield 'grpcStatusMissing' => [static fn(): Throwable => TransportException::grpcStatusMissing('users'), ['service' => 'users']];
        yield 'bodyNotRead' => [static fn(): Throwable => TransportException::bodyNotRead('users'), ['service' => 'users']];
        yield 'timeout' => [static fn(): Throwable => TransportException::timeout('payments', 2.5), ['service' => 'payments', 'seconds' => 2.5]];
        yield 'streamRejected' => [static fn(): Throwable => TransportException::streamRejected('events', 404), ['service' => 'events', 'status' => 404]];
        yield 'responseTooLarge' => [static fn(): Throwable => TransportException::responseTooLarge('files', 1024), ['service' => 'files', 'limit' => 1024]];
        yield 'channelClosed' => [static fn(): Throwable => TransportException::channelClosed('chat'), ['service' => 'chat']];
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
    public function theFactoriesThatTakeATextOrRepeatAValueAreDeprecated(): void
    {
        foreach ([[ConfigurationException::class, 'invalidConfiguration'], [ConfigurationException::class, 'invalidEndpoint'], [RequestException::class, 'invalidHeader'], [RequestException::class, 'invalidMethod'], [RequestException::class, 'payloadNotEncodable'], [ResponseException::class, 'notDecodable'], [TransportException::class, 'connectionFailed'], [TransportException::class, 'transportError']] as [$class, $method]) {
            self::assertMatchesRegularExpression('/@deprecated 5\.1\.0 Removed in 6\.0\.0/', (string) new \ReflectionMethod($class, $method)->getDocComment(), $method);
        }
    }

    #[Test]
    public function theInheritedConstructorsAreDeprecated(): void
    {
        foreach ([ConfigurationException::class, RequestException::class, ResponseException::class, TransportException::class] as $class) {
            self::assertMatchesRegularExpression('/@deprecated 5\.1\.0 Private in 6\.0\.0/', (string) new \ReflectionMethod($class, '__construct')->getDocComment(), $class);
        }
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
        $message = ConfigurationException::serviceNotFound("pay\nments\u{202E}")->getMessage();

        self::assertStringNotContainsString("\n", $message);
        self::assertStringNotContainsString("\u{202E}", $message);
        self::assertStringContainsString('pay\\nments', $message);
    }

    #[Test]
    public function previousExceptionsAreKept(): void
    {
        $cause = new \RuntimeException('socket closed');

        self::assertSame($cause, TransportException::transportError('svc', 'the gRPC invoker failed', $cause)->getPrevious());
        self::assertSame($cause, ResponseException::notDecodable('Syntax error', $cause)->getPrevious());
        self::assertSame($cause, RequestException::payloadNotEncodable('Syntax error', $cause)->getPrevious());
        self::assertSame($cause, CircuitOpenException::circuitOpen('svc', null, $cause)->getPrevious());
        self::assertNull(TransportException::transportError('svc', 'x')->getPrevious());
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
    public function aMalformedResponseIsAFaultOfTheServerThatACatchOfProtocolStillCatches(): void
    {
        $exception = ResponseException::notDecodable('Syntax error');
        $failure = Failure::of($exception);

        self::assertSame(Category::Runtime, $failure->category);
        self::assertFalse($failure->category->isClientFault());
        self::assertStringNotContainsString('Syntax error', $failure->message);
        self::assertTrue(new \ReflectionClass($exception)->implementsInterface(ProtocolFamily::class), 'Protocol until 5.0.0');
        self::assertTrue(new \ReflectionClass($exception)->isSubclassOf(ProtocolException::class), 'the Protocol base until 5.0.0');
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
