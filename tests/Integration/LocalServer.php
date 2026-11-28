<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Integration;

/**
 * PHP's built-in web server on a free local port, serving
 * tests/Fixture/server.php with four workers, so a slow endpoint does not
 * hold up the others.
 */
final class LocalServer
{
    /** @param resource $process */
    private function __construct(private $process, public readonly int $port) {}

    public static function start(): self
    {
        for ($try = 0; $try < 5; ++$try) {
            $port = random_int(20_000, 60_000);
            $process = proc_open(
                command: [PHP_BINARY, '-S', "127.0.0.1:{$port}", dirname(__DIR__) . '/Fixture/server.php'],
                descriptor_spec: [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
                pipes: $pipes,
                env_vars: [...getenv(), 'PHP_CLI_SERVER_WORKERS' => '4'],
            );

            if (is_resource($process) && self::accepts($port)) {
                return new self($process, $port);
            }

            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
        }

        throw new \RuntimeException('the built-in web server did not start');
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }

    private static function accepts(int $port): bool
    {
        for ($wait = 0; $wait < 100; ++$wait) {
            $socket = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.1);

            if ($socket !== false) {
                fclose($socket);

                return true;
            }

            usleep(50_000);
        }

        return false;
    }
}
