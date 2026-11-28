<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Transport;

use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Transport ────────────────────────────────────────────────────────
// HTTP transport using PHP streams (ext-curl free).
// Production deployments should inject a PSR-18 adapter or
// replace this with a cURL-based implementation.
// ──────────────────────────────────────────────────────────────────

final class HttpTransport implements Transport
{
    public function send(ServiceRequest $request): ServiceResponse
    {
        $baseUri = $request->metadata['_endpoint'] ?? '';
        $path = $request->metadata['path'] ?? '';
        $url = rtrim($baseUri, '/') . '/' . ltrim($path, '/');

        $body = null;
        if ($request->payload !== null) {
            $body = is_string($request->payload)
                ? $request->payload
                : json_encode($request->payload, JSON_THROW_ON_ERROR);
        }

        $headers = $request->headers;
        if ($body !== null && !isset($headers['Content-Type'])) {
            $headers['Content-Type'] = 'application/json';
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        $context = stream_context_create([
            'http' => [
                'method' => strtoupper($request->method),
                'header' => implode("\r\n", $headerLines),
                'content' => $body,
                'timeout' => $request->timeoutSeconds ?? 30.0,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $start = hrtime(true);

        $responseBody = @file_get_contents($url, false, $context);

        if ($responseBody === false) {
            throw ServiceClientException::connectionFailed(
                $request->service,
                error_get_last()['message'] ?? 'Unknown error',
            );
        }

        $durationMs = (hrtime(true) - $start) / 1_000_000;
        $statusCode = $this->parseStatusCode($http_response_header ?? []);
        $responseHeaders = $this->parseHeaders($http_response_header ?? []);

        return new ServiceResponse(
            statusCode: $statusCode,
            body: $responseBody,
            headers: $responseHeaders,
            durationMs: $durationMs,
        );
    }

    public function supports(string $protocol): bool
    {
        return $protocol === 'Http';
    }

    // ── Internal ──────────────────────────────────────────────────

    /** @param list<string> $headers */
    private function parseStatusCode(array $headers): int
    {
        // Iterate fully — redirects prepend earlier status lines.
        // The LAST HTTP/x.y line is the actual response status.
        $statusCode = 0;

        foreach ($headers as $header) {
            if (preg_match('/^HTTP\/[\d.]+ (\d{3})/', $header, $matches)) {
                $statusCode = (int) $matches[1];
            }
        }

        return $statusCode;
    }

    /**
     * @param list<string> $rawHeaders
     * @return array<string, string>
     */
    private function parseHeaders(array $rawHeaders): array
    {
        $parsed = [];

        foreach ($rawHeaders as $header) {
            if (str_contains($header, ':')) {
                [$name, $value] = explode(':', $header, 2);
                $parsed[trim($name)] = trim($value);
            }
        }

        return $parsed;
    }
}
