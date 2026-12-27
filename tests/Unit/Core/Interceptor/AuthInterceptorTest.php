<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Interceptor;

use KaririCode\ServiceClient\Contract\CredentialProvider;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\Core\Interceptor\AuthInterceptor;
use KaririCode\ServiceClient\Tests\Unit\Double\FakeTokenSource;
use KaririCode\ServiceClient\Tests\Unit\Double\RecordingTransport;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AuthInterceptorTest extends TestCase
{
    #[Test]
    public function bearerWithAToken(): void
    {
        self::assertSame('Bearer abc', $this->authorization(AuthInterceptor::bearer('abc')));
    }

    #[Test]
    public function bearerWithAClosureReadsTheCurrentToken(): void
    {
        $token = 'first';
        $auth = AuthInterceptor::bearer(static function () use (&$token): string {
            return $token;
        });

        self::assertSame('Bearer first', $this->authorization($auth));
        $token = 'second';
        self::assertSame('Bearer second', $this->authorization($auth));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBearerClosureMustReturnAString(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('the token closure must return a string');

        $this->authorization(AuthInterceptor::bearer(static fn(): int => 42));
    }

    #[Test]
    public function apiKey(): void
    {
        $transport = new RecordingTransport();

        AuthInterceptor::apiKey('k-123')->intercept($this->request(), $transport->send(...));
        AuthInterceptor::apiKey('k-456', 'X-Service-Key')->intercept($this->request(), $transport->send(...));

        self::assertSame('k-123', $transport->requests[0]->header('X-API-Key'));
        self::assertSame('k-456', $transport->requests[1]->header('X-Service-Key'));
        self::assertNull($transport->requests[1]->header('X-API-Key'));
    }

    #[Test]
    public function basic(): void
    {
        self::assertSame('Basic ' . base64_encode('svc-user:p@ss:word'), $this->authorization(AuthInterceptor::basic('svc-user', 'p@ss:word')));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBasicUserNameCannotHoldAColon(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('a Basic user name cannot contain a colon');

        AuthInterceptor::basic('svc:user', 'secret');
    }

    #[Test]
    public function fromProviderAsksForTheEndpointsCredentials(): void
    {
        $endpoint = new ServiceEndpoint(host: 'vault.internal', port: 443, protocol: Protocol::Http);
        $provider = new class implements CredentialProvider {
            public ?ServiceEndpoint $asked = null;

            #[\Override]
            public function credentials(ServiceEndpoint $endpoint): array
            {
                $this->asked = $endpoint;

                return ['Authorization' => 'Bearer from-vault', 'X-Tenant' => 'acme'];
            }
        };
        $transport = new RecordingTransport();

        AuthInterceptor::fromProvider($provider, $endpoint)->intercept($this->request(), $transport->send(...));

        self::assertSame($endpoint, $provider->asked);
        self::assertSame(['Authorization' => 'Bearer from-vault', 'X-Tenant' => 'acme'], $transport->last()->headers);
    }

    #[Test]
    public function aTokenSourceRefreshesOnceAfterA401(): void
    {
        $source = new FakeTokenSource();
        $transport = new RecordingTransport(new ServiceResponse(statusCode: 401, body: null), new ServiceResponse(statusCode: 200, body: 'ok'));

        $response = AuthInterceptor::fromTokenSource($source, 'ledger')->intercept($this->request(), $transport->send(...));

        self::assertSame(200, $response->statusCode);
        self::assertSame(['Bearer token-1', 'Bearer token-2'], array_map(static fn(ServiceRequest $sent): ?string => $sent->header('Authorization'), $transport->requests));
        self::assertSame(['ledger', 'ledger'], $source->audiences);
    }

    #[Test]
    public function aSecond401IsReturned(): void
    {
        $transport = RecordingTransport::answering(401);

        $response = AuthInterceptor::fromTokenSource(new FakeTokenSource(), 'ledger')->intercept($this->request(), $transport->send(...));

        self::assertSame(401, $response->statusCode);
        self::assertCount(2, $transport->requests);
    }

    #[Test]
    public function noRefreshWithoutA401(): void
    {
        $source = new FakeTokenSource();
        $transport = RecordingTransport::answering(403);

        AuthInterceptor::fromTokenSource($source, 'ledger')->intercept($this->request(), $transport->send(...));

        self::assertCount(1, $transport->requests);
        self::assertSame(['ledger'], $source->audiences);
    }

    #[Test]
    #[Group('fail-closed')]
    public function staticCredentialsDoNotRetryA401(): void
    {
        $transport = RecordingTransport::answering(401);

        AuthInterceptor::bearer('expired')->intercept($this->request(), $transport->send(...));

        self::assertCount(1, $transport->requests);
    }

    #[Test]
    public function customHeadersSeeTheRequest(): void
    {
        $transport = new RecordingTransport();

        AuthInterceptor::custom(static fn(ServiceRequest $request): array => ['X-Signature' => hash('sha256', $request->service)])
            ->intercept($this->request(), $transport->send(...));

        self::assertSame(hash('sha256', 'ledger'), $transport->last()->header('X-Signature'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aProviderMustReturnHeaderNamesMappedToStrings(): void
    {
        foreach ([static fn(): string => 'Authorization: x', static fn(): array => ['X-Count' => 3], static fn(): array => ['no-name']] as $provider) {
            try {
                AuthInterceptor::custom($provider)->intercept($this->request(), new RecordingTransport()->send(...));
                self::fail('the provider must be rejected');
            } catch (ConfigurationException $exception) {
                self::assertStringContainsString('the header provider must return header names mapped to strings', $exception->getMessage());
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCredentialWithALineBreakIsRejectedWithoutBeingEchoed(): void
    {
        try {
            $this->authorization(AuthInterceptor::bearer("abc\r\nX-Admin: 1"));
            self::fail('the header must be rejected');
        } catch (RequestException $exception) {
            self::assertStringContainsString('"Authorization"', $exception->getMessage());
            self::assertStringNotContainsString('abc', $exception->getMessage());
        }
    }

    #[Test]
    public function secretsStayOutOfStackTraces(): void
    {
        $parameters = new \ReflectionMethod(AuthInterceptor::class, 'basic')->getParameters();

        self::assertSame([], $parameters[0]->getAttributes(\SensitiveParameter::class));
        self::assertCount(1, $parameters[1]->getAttributes(\SensitiveParameter::class));
        self::assertCount(1, new \ReflectionMethod(AuthInterceptor::class, 'bearer')->getParameters()[0]->getAttributes(\SensitiveParameter::class));
        self::assertCount(1, new \ReflectionMethod(AuthInterceptor::class, 'apiKey')->getParameters()[0]->getAttributes(\SensitiveParameter::class));
    }

    private function request(): ServiceRequest
    {
        return new ServiceRequest(service: 'ledger', method: 'GET', protocol: Protocol::Http);
    }

    private function authorization(AuthInterceptor $auth): ?string
    {
        $transport = new RecordingTransport();
        $auth->intercept($this->request(), $transport->send(...));

        return $transport->last()->header('Authorization');
    }
}
