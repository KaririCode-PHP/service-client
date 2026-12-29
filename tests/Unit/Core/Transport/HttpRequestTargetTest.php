<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Transport;

use KaririCode\ServiceClient\Core\Transport\HttpRequestTarget;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class HttpRequestTargetTest extends TestCase
{
    /** @return iterable<string, array{string, string, array{string, string, string, string}}> endpoint, path, and the address, authority, path and credentials */
    public static function urls(): iterable
    {
        yield 'the default port of http' => ['http://catalog', '', ['tcp://catalog:80', 'catalog', '/', '']];
        yield 'the default port of https' => ['HTTPS://catalog:443', '/a', ['ssl://catalog:443', 'catalog', '/a', '']];
        yield 'the port of the other scheme' => ['https://catalog:80', '/a', ['ssl://catalog:80', 'catalog:80', '/a', '']];
        yield 'an IPv6 address' => ['http://[::1]:8080/v1/', '/a?b=c&d', ['tcp://[::1]:8080', '[::1]:8080', '/v1/a?b=c&d', '']];
        yield 'an empty query and a fragment' => ['http://catalog', '/a?#f', ['tcp://catalog:80', 'catalog', '/a?', '']];
        yield 'a path that looks like an authority' => ['http://catalog', '//evil:1/a', ['tcp://catalog:80', 'catalog', '/evil:1/a', '']];
        yield 'credentials' => [self::withUserInfo('us%40er:p+w%3A'), '/', ['tcp://catalog:80', 'catalog', '/', 'us@er:p w:']];
        yield 'a user alone' => [self::withUserInfo('user'), '/', ['tcp://catalog:80', 'catalog', '/', 'user:']];
    }

    private static function withUserInfo(string $userInfo): string
    {
        return "http://{$userInfo}@catalog";
    }

    /** @param array{string, string, string, string} $expected */
    #[Test]
    #[DataProvider('urls')]
    public function saysWhereTheRequestGoes(string $endpoint, string $path, array $expected): void
    {
        $target = HttpRequestTarget::of(new ServiceRequest(service: 'svc', method: 'GET', protocol: Protocol::Http, metadata: ['_endpoint' => $endpoint, 'path' => $path]));

        self::assertSame($expected, [$target->address(), $target->authority(), $target->path, $target->credentials]);
    }
}
