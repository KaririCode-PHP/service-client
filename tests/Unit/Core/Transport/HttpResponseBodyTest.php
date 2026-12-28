<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Core\Transport;

use KaririCode\ServiceClient\Core\Transport\HttpResponseBody;
use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Tests\Unit\Double\BrokenConnectionFilter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What a socket cannot show on demand; tests/Integration/ResponseFramingTest.php reads real answers. */
final class HttpResponseBodyTest extends TestCase
{
    #[Test]
    #[Group('fail-closed')]
    public function aConnectionThatPhpReportsAsBrokenIsNotAnAnswerWithoutAStatedEnd(): void
    {
        $stream = $this->streamOf('half of the bo');
        stream_filter_register('kariricode.broken-connection', BrokenConnectionFilter::class);
        self::assertNotFalse(stream_filter_append($stream, 'kariricode.broken-connection', STREAM_FILTER_READ));

        try {
            $this->expectException(TransportErrorException::class);
            $this->expectExceptionMessage('the response body ended before its stated end');

            $this->body($stream)->read(method: 'GET', status: 200, headers: []);
        } finally {
            fclose($stream);
        }
    }

    #[Test]
    public function anInterimStatusHasNoBody(): void
    {
        $stream = $this->streamOf('not a body');

        try {
            self::assertSame('', $this->body($stream)->read(method: 'GET', status: 199, headers: []));
            self::assertSame('not a body', $this->body($stream)->read(method: 'GET', status: 200, headers: []));
        } finally {
            fclose($stream);
        }
    }

    /** @return resource */
    private function streamOf(string $content)
    {
        $stream = tmpfile();
        self::assertIsResource($stream);
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }

    /** @param resource $stream */
    private function body($stream): HttpResponseBody
    {
        return new HttpResponseBody(stream: $stream, service: 'svc', timeout: 1.0, limit: 1024);
    }
}
