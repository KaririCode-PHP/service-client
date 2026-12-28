<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Integration;

/**
 * A loopback server that answers with exact bytes, for what PHP's built-in
 * web server would not send: a body cut short, a pause inside a line, a
 * header no server should write. The request says which answer it wants, so
 * one server serves a whole test class.
 */
final class RawServer
{
    /**
     * @param resource $process
     * @param resource $output
     */
    private function __construct(private $process, private $output, public readonly string $address) {}

    public static function start(): self
    {
        $process = proc_open(
            command: [PHP_BINARY, dirname(__DIR__) . '/Fixture/raw-answer.php'],
            descriptor_spec: [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            pipes: $pipes,
        );

        if (!is_resource($process) || !isset($pipes[1])) {
            throw new \RuntimeException('the raw server did not start');
        }

        stream_set_timeout($pipes[1], 5);

        return new self($process, $pipes[1], trim((string) fgets($pipes[1])));
    }

    /**
     * The request header that asks for an answer.
     *
     * @param list<string> $parts    the answer, written part by part
     * @param int          $pauseMs  the milliseconds between two parts
     * @param bool         $keepOpen whether the connection stays open after the last part
     *
     * @return array<string, string>
     */
    public static function answer(array $parts, int $pauseMs = 0, bool $keepOpen = false): array
    {
        $answer = ['parts' => array_map(base64_encode(...), $parts), 'pauseMs' => $pauseMs, 'keepOpen' => $keepOpen];

        return ['X-Answer' => base64_encode(json_encode(value: $answer, flags: JSON_THROW_ON_ERROR))];
    }

    public function stop(): void
    {
        fclose($this->output);
        proc_terminate($this->process);
        proc_close($this->process);
    }
}
