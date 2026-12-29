<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Integration;

/**
 * A loopback server that answers with exact bytes, for what PHP's built-in
 * web server would not send: a body cut short, a pause inside a line, a
 * header no server should write. The request says which answer it wants, so
 * one server serves a whole test class. Over TLS, trust() makes this
 * process accept the certificate of the server until stop().
 */
final class RawServer
{
    /**
     * @param resource $process
     * @param resource $output
     */
    private function __construct(private $process, private $output, public readonly string $address, public readonly string $uri, private readonly ?string $certificate) {}

    public static function start(): self
    {
        return self::launch(null);
    }

    public static function startTls(): self
    {
        return self::launch(tempnam(sys_get_temp_dir(), 'kariricode-raw-'));
    }

    private static function launch(string|false|null $certificate): self
    {
        if ($certificate === false) {
            throw new \RuntimeException('no file for the certificate');
        }

        $process = proc_open(
            command: [PHP_BINARY, dirname(__DIR__) . '/Fixture/raw-answer.php', ...($certificate === null ? [] : [$certificate])],
            descriptor_spec: [0 => ['null'], 1 => ['pipe', 'w'], 2 => ['null']],
            pipes: $pipes,
        );

        if (!is_resource($process) || !isset($pipes[1])) {
            throw new \RuntimeException('the raw server did not start');
        }

        stream_set_timeout($pipes[1], 5);
        $address = trim((string) fgets($pipes[1]));

        return new self($process, $pipes[1], $address, $certificate === null ? 'http://' . $address : 'https://localhost:' . substr((string) strrchr($address, ':'), 1), $certificate);
    }

    /**
     * The request header that asks for an answer.
     *
     * @param list<string> $parts    the answer, written part by part
     * @param int          $pauseMs  the milliseconds between two parts
     * @param bool         $keepOpen whether the connection stays open after the last part
     * @param bool         $abrupt   whether a TLS connection ends without its close_notify
     *
     * @return array<string, string>
     */
    public static function answer(array $parts, int $pauseMs = 0, bool $keepOpen = false, bool $abrupt = false): array
    {
        $answer = ['parts' => array_map(base64_encode(...), $parts), 'pauseMs' => $pauseMs, 'keepOpen' => $keepOpen, 'abrupt' => $abrupt];

        return ['X-Answer' => base64_encode(json_encode(value: $answer, flags: JSON_THROW_ON_ERROR))];
    }

    /** OpenSSL reads the variable at each connection, where the php.ini setting is fixed at start. */
    public function trust(): self
    {
        putenv('SSL_CERT_FILE=' . $this->certificate);

        return $this;
    }

    public function stop(): void
    {
        fclose($this->output);
        proc_terminate($this->process);
        proc_close($this->process);

        if ($this->certificate !== null) {
            putenv('SSL_CERT_FILE');
            unlink($this->certificate);
        }
    }
}
