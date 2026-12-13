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
use PHPUnit\Framework\TestCase;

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
    }

    /**
     * The exceptions are built inside the test, not in the provider, so
     * mutation testing attributes their messages to it.
     *
     * @param \Closure(): ServiceClientException $build
     * @param class-string                        $family
     */
    #[DataProvider('exceptions')]
    public function testEveryExceptionIsCodedInItsFamily(\Closure $build, ScCode $code, string $family, string $message): void
    {
        $exception = $build();
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertInstanceOf($family, $exception);
        self::assertSame($message, $exception->getMessage());
    }

    public function testQuotedNamesCannotForgeALogLine(): void
    {
        $message = ConfigurationException::serviceNotFound("pay\nments\u{202E}")->getMessage();

        self::assertStringNotContainsString("\n", $message);
        self::assertStringNotContainsString("\u{202E}", $message);
        self::assertStringContainsString('pay\\nments', $message);
    }

    public function testPreviousExceptionsAreKept(): void
    {
        $cause = new \RuntimeException('socket closed');

        self::assertSame($cause, TransportException::transportError('svc', 'the gRPC invoker failed', $cause)->getPrevious());
        self::assertSame($cause, ResponseException::notDecodable('Syntax error', $cause)->getPrevious());
        self::assertSame($cause, RequestException::payloadNotEncodable('Syntax error', $cause)->getPrevious());
        self::assertSame($cause, CircuitOpenException::circuitOpen('svc', null, $cause)->getPrevious());
        self::assertNull(TransportException::transportError('svc', 'x')->getPrevious());
        self::assertNull(CircuitOpenException::circuitOpen('svc', null)->getPrevious());
    }

    public function testCircuitOpenIsTheContractsRejection(): void
    {
        $exception = CircuitOpenException::circuitOpen('payments', 9);

        self::assertTrue(new \ReflectionClass($exception)->implementsInterface(CallNotPermittedException::class));
        self::assertSame(9, $exception->retryAfterSeconds);
        self::assertSame('payments', $exception->service);
    }

    /** ADR-011: the peer is at fault, so the caller gets a generic text, not the decoder's reason. */
    public function testAMalformedResponseIsAFaultOfTheServerThatACatchOfProtocolStillCatches(): void
    {
        $exception = ResponseException::notDecodable('Syntax error');
        $failure = Failure::of($exception);

        self::assertSame(Category::Runtime, $failure->category);
        self::assertFalse($failure->category->isClientFault());
        self::assertStringNotContainsString('Syntax error', $failure->message);
        self::assertTrue(new \ReflectionClass($exception)->implementsInterface(ProtocolFamily::class), 'Protocol until 5.0.0');
        self::assertTrue(new \ReflectionClass($exception)->isSubclassOf(ProtocolException::class), 'the Protocol base until 5.0.0');
    }

    public function testUpstreamErrorCarriesTheResponse(): void
    {
        $response = new ServiceResponse(statusCode: 502, body: 'bad gateway');

        self::assertSame($response, UpstreamErrorException::serverError('svc', $response)->response);
    }

    public function testTheCodeTableBelongsToBlock6400(): void
    {
        self::assertSame('SC', ScCode::prefix());
        self::assertSame(6400, ScCode::block()->first);
        self::assertSame(6499, ScCode::block()->last);
    }
}
