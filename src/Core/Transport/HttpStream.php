<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Exception\InvalidMethodException;
use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;

// ── Transport: HttpStream ────────────────────────────────────────────
// Sends an HTTP request over a socket; status and headers.
// ─────────────────────────────────────────────────────────────────────

/**
 * Opens a connection, sends an HTTP/1.1 request over it and reads the status
 * and headers of the answer (HttpResponseHead); HttpTransport and
 * SseTransport read the body from the stream it returns, with
 * HttpResponseBody. Shared rules: HttpRequestTarget says where the request
 * goes; the method must be a token; redirects are returned, never followed,
 * so credentials never reach another origin; TLS peers are verified; a
 * failure names its cause, never the URL. The request is the one
 * PHP's http wrapper sends, the `user_agent` and `from` settings of php.ini
 * included; the wrapper itself cannot tell a whole header section from one
 * that stalled (ADR-014). A header section over 256 KiB is refused (ADR-015).
 *
 * Preconditions: the request went through ServiceClient, which adds the
 * `_endpoint` metadata.
 *
 * Thread-safety: no state; each call opens its own connection.
 *
 * Side effects: opens a network connection and sends the request.
 *
 * Example:
 *
 *     [$stream, $status, $headers, $lines] = new HttpStream()->open(request: $request, method: 'GET', body: null, timeout: 5.0);
 *
 * References: ADR-008, ADR-014, ADR-015; RFC 9110 §9.1 (methods), §15.4
 * (redirection); RFC 9112 §3 (request line); PHP manual, "SSL context
 * options"; CWE-601, CWE-200.
 *
 * @see https://www.php.net/manual/en/context.ssl.php
 *
 * @internal
 */
final readonly class HttpStream
{
    /** An HTTP method: an RFC 9110 token. */
    private const string METHOD = '/\A[!#$%&\'*+\-.^_`|~0-9A-Za-z]+\z/';

    /** The longest timeout given to PHP, in seconds: about 31 years, which its integers hold on every platform. */
    private const float LONGEST_TIMEOUT = 1e9;

    /**
     * Sends the request, with its headers, and returns the open body
     * stream, the status, the response headers as a map and their raw
     * lines. A chunked body is still in its chunks.
     *
     * @return array{0: resource, 1: int, 2: array<string, string>, 3: list<string>}
     *
     * @throws RequestException       When the method or the path cannot be sent
     * @throws ConfigurationException When the request has no endpoint
     * @throws TransportException     When the connection fails or times out, or the answer has no whole header section, or one that is too large
     */
    public function open(ServiceRequest $request, string $method, ?string $body, ?float $timeout): array
    {
        if (preg_match(self::METHOD, $method) !== 1) {
            throw InvalidMethodException::methodNotAToken();
        }

        $target = HttpRequestTarget::of($request);
        $seconds = self::seconds($timeout);
        $stream = $this->connect(target: $target, service: $request->service, timeout: $seconds);

        try {
            $this->send(stream: $stream, message: $this->message(method: $method, target: $target, request: $request, body: $body));
            [$status, $lines] = new HttpResponseHead(stream: $stream, service: $request->service, timeout: $seconds)->read();
        } catch (TransportException $failure) {
            fclose($stream);

            throw $failure;
        }

        return [$stream, $status, $this->headers($lines), $lines];
    }

    /** The seconds a read may take: the timeout, or PHP's default_socket_timeout. */
    public static function seconds(?float $timeout): float
    {
        return $timeout ?? (float) ini_get('default_socket_timeout');
    }

    /**
     * Read a singleton directly from the raw header lines of the answer.
     * Unlike the combined header map, the raw occurrence count cannot be
     * hidden by a malformed quoted parameter spanning two header lines.
     *
     * @param list<string> $lines
     *
     * @return string|null A value only when exactly one occurrence exists.
     */
    public function singletonHeader(array $lines, string $name): ?string
    {
        $value = null;
        foreach ($lines as $line) {
            $parts = explode(separator: ':', string: $line, limit: 2);
            if (count($parts) !== 2 || strcasecmp($parts[0], $name) !== 0) {
                continue;
            }

            if ($value !== null) {
                return null;
            }
            $value = trim($parts[1]);
        }

        return $value;
    }

    /**
     * @return resource
     *
     * @throws TransportException When the connection cannot be opened
     */
    private function connect(HttpRequestTarget $target, string $service, float $timeout)
    {
        $limit = min($timeout, self::LONGEST_TIMEOUT);
        $reason = '';
        $start = hrtime(true);
        // PHP warns of what it also returns, and names the address in the warning.
        set_error_handler(static fn(int $level, string $message): bool => true);

        try {
            $stream = stream_socket_client(
                address: $target->address(),
                error_message: $reason,
                timeout: $limit,
                context: stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]),
            );
        } finally {
            restore_error_handler();
        }

        if ($stream !== false) {
            stream_set_timeout(stream: $stream, seconds: (int) $limit, microseconds: (int) ceil(($limit - floor($limit)) * 1e6));

            return $stream;
        }

        $this->notConnected(service: $service, reason: $reason, timeout: $timeout, elapsed: (float) (hrtime(true) - $start) / 1e9);
    }

    /** A TLS handshake that times out has no reason of its own: a failure that took the whole timeout is one. */
    private function notConnected(string $service, ?string $reason, float $timeout, float $elapsed): never
    {
        $reason = $reason === null || $reason === '' ? 'the connection could not be opened' : $reason;

        throw $timeout > 0.0 && ($elapsed >= 0.95 * $timeout || stripos($reason, 'timed out') !== false)
            ? TimeoutException::timeout($service, $timeout)
            : ConnectionFailedException::streamNotOpened(service: $service, previous: new \ErrorException($reason));
    }

    /** The request as it goes over the wire. A header of the request replaces the one that would be added. */
    private function message(string $method, HttpRequestTarget $target, ServiceRequest $request, ?string $body): string
    {
        $added = [
            'Authorization' => $target->credentials === '' ? '' : 'Basic ' . base64_encode($target->credentials),
            'From' => (string) ini_get('from'),
            'Host' => $target->authority(),
            'Connection' => 'close',
            'User-Agent' => (string) ini_get('user_agent'),
            'Content-Length' => $body === null || $body === '' ? '' : (string) strlen($body),
        ];
        $lines = [$method . ' ' . $target->path . ' HTTP/1.1'];

        foreach ($added as $name => $value) {
            if ($value !== '' && $request->header($name) === null) {
                $lines[] = $name . ': ' . $value;
            }
        }

        foreach ($request->headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        return implode("\r\n", $lines) . "\r\n\r\n" . ($body ?? '');
    }

    /**
     * Sends what the service accepts: one may answer, with a 413 for example, before it has the whole request.
     *
     * @param resource $stream
     */
    private function send($stream, string $message): void
    {
        set_error_handler(static fn(int $level, string $message): bool => true);

        try {
            fwrite($stream, $message);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Header lines as a map; repeated headers are joined with ", " (RFC
     * 9110 §5.3).
     *
     * @param list<string> $lines
     *
     * @return array<string, string>
     */
    private function headers(array $lines): array
    {
        $headers = [];

        foreach ($lines as $line) {
            $colon = strpos($line, ':');

            if ($colon === false) {
                continue;
            }

            $name = substr(string: $line, offset: 0, length: $colon);
            $value = trim(substr($line, $colon + 1));

            if (isset($headers[$name])) {
                // In place: 80,000 repetitions fit in the limit, and a copy of the value for each costs 0.2 s.
                $headers[$name] .= ', ' . $value;
            } else {
                $headers[$name] = $value;
            }
        }

        return $headers;
    }
}
