<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Exception\InvalidPathException;
use KaririCode\ServiceClient\Exception\InvalidMethodException;
use KaririCode\ServiceClient\Exception\InvalidConfigurationException;
use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\ConfigurationException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;

// ── Transport: HttpStream ────────────────────────────────────────────
// Opens an HTTP request as a PHP stream; status and headers.
// ─────────────────────────────────────────────────────────────────────

/**
 * Opens an HTTP request through PHP's http stream wrapper and reads the
 * status line and headers; HttpTransport and SseTransport read the body
 * from the stream it returns. Shared rules: the URL is the endpoint's base
 * URI, a slash and the request's `path` metadata; the method must be a
 * token and the path free of spaces and control characters; redirects are
 * returned, never followed, so credentials never reach another origin;
 * TLS peers are verified; an answer without an HTTP status is a failure;
 * a failure names its cause, never the URL. PHP's wrapper reads every
 * response header before it returns, and gives no way to limit them.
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
 *     [$stream, $status, $headers] = new HttpStream()->open(request: $request, method: 'GET', body: null, timeout: 5.0);
 *
 * References: ADR-008; RFC 9110 §9.1 (methods), §15.4 (redirection);
 * PHP manual, "HTTP context options"; CWE-601, CWE-200.
 *
 * @see https://www.php.net/manual/en/context.http.php
 *
 * @internal
 */
final readonly class HttpStream
{
    /** An HTTP method: an RFC 9110 token. */
    private const string METHOD = '/\A[!#$%&\'*+\-.^_`|~0-9A-Za-z]+\z/';

    /** A request path: no space or control character. */
    private const string PATH = '/\A[^\x00-\x20\x7F]*\z/';

    /** The status line of a response: its code. */
    private const string STATUS_LINE = '~\AHTTP/\d(?:\.\d)? (\d{3})~';

    /**
     * Sends the request, with its headers, and returns the open body
     * stream, the status and the response headers. A chunked body is still
     * in its chunks.
     *
     * @return array{0: resource, 1: int, 2: array<string, string>}
     *
     * @throws RequestException       When the method or the path cannot be sent
     * @throws ConfigurationException When the request has no endpoint
     * @throws TransportException     When the connection fails or times out, or the answer has no HTTP status
     */
    public function open(ServiceRequest $request, string $method, ?string $body, ?float $timeout): array
    {
        if (preg_match(self::METHOD, $method) !== 1) {
            throw InvalidMethodException::methodNotAToken();
        }

        $stream = $this->connect(url: $this->url($request), request: $request, context: $this->context(method: $method, headers: $request->headers, body: $body, timeout: $timeout), timeout: $timeout);
        $lines = $this->headerLines($stream);

        $status = $this->status($lines);

        if ($status === 0) {
            fclose($stream);

            throw TransportErrorException::statusMissing($request->service);
        }

        return [$stream, $status, $this->headers($lines)];
    }

    /**
     * Read a singleton directly from the final response's raw header lines.
     * Unlike the combined header map, the raw occurrence count cannot be
     * hidden by a malformed quoted parameter spanning two header lines.
     *
     * @param resource $stream
     *
     * @return string|null A value only when exactly one occurrence exists.
     */
    public function singletonHeader($stream, string $name): ?string
    {
        $value = null;
        foreach ($this->headerLines($stream) as $line) {
            $parts = explode(separator: ':', string: $line, limit: 2);
            if (count($parts) !== 2 || strcasecmp(trim($parts[0]), $name) !== 0) {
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
     * Takes a chunked body out of its chunks while it is read, as a stream
     * without a known end needs. PHP's filter ends a cut body without a
     * word: a body that must be complete is read by HttpResponseBody.
     *
     * @param resource $stream
     */
    public function decodeChunks($stream): void
    {
        if (strcasecmp($this->singletonHeader($stream, 'Transfer-Encoding') ?? '', 'chunked') === 0) {
            stream_filter_append(stream: $stream, filter_name: 'dechunk', mode: STREAM_FILTER_READ);
        }
    }

    /** @throws RequestException|ConfigurationException When the URL cannot be built */
    private function url(ServiceRequest $request): string
    {
        $base = $request->metadata['_endpoint'] ?? null;
        $path = $request->metadata['path'] ?? '';

        if (!is_string($base)) {
            throw InvalidConfigurationException::requestWithoutEndpoint();
        }

        if (!is_string($path) || preg_match(self::PATH, $path) !== 1) {
            throw InvalidPathException::invalidPath();
        }

        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }

    /**
     * @param array<string, string> $headers
     *
     * @return resource
     */
    private function context(string $method, array $headers, ?string $body, ?float $timeout)
    {
        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        $http = [
            'method' => $method,
            'header' => $lines,
            'ignore_errors' => true,
            'follow_location' => 0,
            'protocol_version' => 1.1,
            'auto_decode' => false,
        ];

        if ($body !== null) {
            $http['content'] = $body;
        }

        if ($timeout !== null) {
            $http['timeout'] = $timeout;
        }

        return stream_context_create(['http' => $http, 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    }

    /**
     * @param resource $context
     *
     * @return resource
     *
     * @throws TransportException When the stream cannot be opened
     */
    private function connect(string $url, ServiceRequest $request, $context, ?float $timeout)
    {
        $warning = '';
        set_error_handler(static function (int $level, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });

        $start = hrtime(true);

        try {
            $stream = fopen(filename: $url, mode: 'r', use_include_path: false, context: $context);
        } finally {
            restore_error_handler();
        }

        if ($stream !== false) {
            return $stream;
        }

        $reason = preg_match(pattern: '/failed to open stream: (.+)\z/is', subject: $warning, matches: $match) === 1 ? rtrim(trim($match[1]), '.!') : 'the stream could not be opened';
        $elapsed = (float) (hrtime(true) - $start) / 1e9;

        // The wrapper reports a timeout as "HTTP request failed": a failure
        // that took the whole timeout is one.
        throw $timeout !== null && ($elapsed >= 0.95 * $timeout || stripos($reason, 'timed out') !== false)
            ? TimeoutException::timeout($request->service, $timeout)
            : ConnectionFailedException::streamNotOpened(service: $request->service, previous: new \ErrorException($reason));
    }

    /**
     * The response's header lines, from its status line on.
     *
     * @param resource $stream
     *
     * @return list<string>
     */
    private function headerLines($stream): array
    {
        /** @var mixed $raw the http wrapper stores the header lines here; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $raw = stream_get_meta_data($stream)['wrapper_data'] ?? [];
        $lines = [];

        foreach (is_array($raw) ? $raw : [] as $line) {
            if (!is_string($line)) {
                continue;
            }

            if (preg_match(self::STATUS_LINE, $line) === 1) {
                $lines = [$line];
                continue;
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /** @param list<string> $lines */
    private function status(array $lines): int
    {
        return preg_match(pattern: self::STATUS_LINE, subject: $lines[0] ?? '', matches: $match) === 1 ? (int) $match[1] : 0;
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

        foreach (array_slice($lines, 1) as $line) {
            $colon = strpos($line, ':');

            if ($colon === false) {
                continue;
            }

            $name = trim(substr(string: $line, offset: 0, length: $colon));
            $value = trim(substr($line, $colon + 1));
            $headers[$name] = isset($headers[$name]) ? $headers[$name] . ', ' . $value : $value;
        }

        return $headers;
    }
}
