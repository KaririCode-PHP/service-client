<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Transport;

use KaririCode\ServiceClient\Core\Transport\HttpStream;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The bytes of a request, read by a listener that never answers, and the ways a connection is not made. */
final class HttpStreamTest extends TestCase
{
    /** @return iterable<string, array{string, string|null, array<string, string>, array<string, string>, string}> method, body, headers, php.ini settings and the request */
    public static function requests(): iterable
    {
        yield 'a GET' => ['GET', null, [], [], "GET /base/a?b=1 HTTP/1.1\r\nHost: 127.0.0.1:{port}\r\nConnection: close\r\n\r\n"];
        yield 'an empty body' => ['POST', '', [], [], "POST /base/a?b=1 HTTP/1.1\r\nHost: 127.0.0.1:{port}\r\nConnection: close\r\n\r\n"];
        yield 'a body' => ['POST', 'x=1', ['Content-Type' => 'text/plain'], [], "POST /base/a?b=1 HTTP/1.1\r\nHost: 127.0.0.1:{port}\r\nConnection: close\r\nContent-Length: 3\r\nContent-Type: text/plain\r\n\r\nx=1"];
        yield 'headers of the request win' => ['GET', null, ['host' => 'other', 'Connection' => 'keep-alive', 'User-Agent' => 'mine'], ['user_agent' => 'php'], "GET /base/a?b=1 HTTP/1.1\r\nhost: other\r\nConnection: keep-alive\r\nUser-Agent: mine\r\n\r\n"];
        yield 'the settings of php.ini' => ['GET', null, [], ['user_agent' => 'php', 'from' => 'ops@example.test'], "GET /base/a?b=1 HTTP/1.1\r\nFrom: ops@example.test\r\nHost: 127.0.0.1:{port}\r\nConnection: close\r\nUser-Agent: php\r\n\r\n"];
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $settings
     */
    #[Test]
    #[DataProvider('requests')]
    public function sendsTheRequest(string $method, ?string $body, array $headers, array $settings, string $expected): void
    {
        $before = array_map(static fn(string $name): string => (string) ini_get($name), array_combine(array_keys($settings), array_keys($settings)));
        [$listener, $port] = $this->listener();

        try {
            array_walk($settings, static fn(string $value, string $name): string|false => ini_set($name, $value));
            $this->assertTimesOut(fn(): array => new HttpStream()->open(request: $this->request("http://127.0.0.1:{$port}/base/", $headers), method: $method, body: $body, timeout: 0.02));

            $peer = stream_socket_accept($listener, 1.0);
            self::assertIsResource($peer);
            self::assertSame(str_replace('{port}', (string) $port, $expected), stream_get_contents($peer));
            fclose($peer);
        } finally {
            array_walk($before, static fn(string $value, string $name): string|false => ini_set($name, $value));
            fclose($listener);
        }
    }

    #[Test]
    public function theCredentialsOfTheUrlAreSentUnlessTheRequestHasItsOwn(): void
    {
        $userInfo = 'user:pass';

        foreach ([[[], 'Authorization: Basic ' . base64_encode($userInfo)], [['authorization' => 'Bearer x'], 'authorization: Bearer x']] as [$headers, $expected]) {
            [$listener, $port] = $this->listener();
            $this->assertTimesOut(fn(): array => new HttpStream()->open(request: $this->request("http://{$userInfo}@127.0.0.1:{$port}", $headers), method: 'GET', body: null, timeout: 0.02));
            $peer = stream_socket_accept($listener, 1.0);
            self::assertIsResource($peer);
            $lines = explode("\r\n", (string) stream_get_contents($peer));
            fclose($peer);
            fclose($listener);

            self::assertSame([$expected], array_values(array_filter($lines, static fn(string $line): bool => stripos($line, 'authorization') === 0)));
        }
    }

    #[Test]
    public function withoutATimeoutTheSettingOfPhpApplies(): void
    {
        self::assertSame(2.5, HttpStream::seconds(2.5));
        self::assertSame((float) ini_get('default_socket_timeout'), HttpStream::seconds(null));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHandshakeThatNeverEndsIsATimeout(): void
    {
        [$listener, $port] = $this->listener();

        try {
            $this->assertTimesOut(fn(): array => new HttpStream()->open(request: $this->request("https://127.0.0.1:{$port}"), method: 'GET', body: null, timeout: 0.02));
        } finally {
            fclose($listener);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function endpointsThatAreNotHttp(): iterable
    {
        yield 'a file' => ['file:///etc/hostname'];
        yield 'another scheme' => ['ftp://127.0.0.1'];
        yield 'no scheme' => ['127.0.0.1:80'];
        yield 'no host' => ['http://'];
        yield 'an invalid port' => ['http://127.0.0.1:99999'];
    }

    #[Test]
    #[DataProvider('endpointsThatAreNotHttp')]
    #[Group('fail-closed')]
    public function onlyAnHttpUrlIsOpened(string $endpoint): void
    {
        try {
            new HttpStream()->open(request: $this->request($endpoint), method: 'GET', body: null, timeout: 1.0);
            self::fail('the endpoint must be refused');
        } catch (ConnectionFailedException $failure) {
            self::assertSame('the endpoint is not an http or https URL', $failure->getPrevious()?->getMessage());
        }
    }

    #[Test]
    public function aRefusedConnectionIsNotATimeoutHoweverLongTheTimeout(): void
    {
        foreach ([null, 1e300] as $timeout) {
            error_clear_last();

            try {
                new HttpStream()->open(request: $this->request('http://127.0.0.1:1'), method: 'GET', body: null, timeout: $timeout);
                self::fail('nothing listens on port 1');
            } catch (ConnectionFailedException $failure) {
                self::assertSame('Connection refused', $failure->getPrevious()?->getMessage());
                self::assertNull(error_get_last(), 'the warning of PHP names the address');
            }
        }
    }

    /** @param \Closure(): array<int, mixed> $open */
    private function assertTimesOut(\Closure $open): void
    {
        try {
            $open();
            self::fail('nobody answers');
        } catch (TimeoutException $failure) {
            self::assertSame(0.02, $failure->seconds);
        }
    }

    /** @return array{resource, int} */
    private function listener(): array
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($listener);

        return [$listener, (int) substr((string) strrchr((string) stream_socket_get_name($listener, false), ':'), 1)];
    }

    /** @param array<string, string> $headers */
    private function request(string $endpoint, array $headers = []): ServiceRequest
    {
        return new ServiceRequest(service: 'svc', method: 'GET', protocol: Protocol::Http, headers: $headers, metadata: ['_endpoint' => $endpoint, 'path' => '/a?b=1']);
    }
}
