<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Transport;

use KaririCode\ServiceClient\Contract\StreamingTransport;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Transport ────────────────────────────────────────────────────────
// SSE (Server-Sent Events) streaming transport.
// Consumes an EventSource stream and yields ServiceResponse items.
// ──────────────────────────────────────────────────────────────────

final class SseTransport implements StreamingTransport
{
    /** @return \Generator<int, ServiceResponse> */
    public function stream(ServiceRequest $request): \Generator
    {
        $baseUri = $request->metadata['_endpoint'] ?? '';
        $path = $request->metadata['path'] ?? '';
        $url = rtrim($baseUri, '/') . '/' . ltrim($path, '/');

        $headers = $request->headers;
        $headers['Accept'] = 'text/event-stream';
        $headers['Cache-Control'] = 'no-cache';

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headerLines),
                'timeout' => $request->timeoutSeconds ?? 0,
                'ignore_errors' => true,
            ],
        ]);

        $stream = @fopen($url, 'r', false, $context);

        if ($stream === false) {
            throw ServiceClientException::connectionFailed(
                $request->service,
                error_get_last()['message'] ?? 'Failed to open SSE stream',
            );
        }

        try {
            $eventData = '';
            $eventType = 'message';

            while (!feof($stream)) {
                $line = fgets($stream);

                if ($line === false) {
                    break;
                }

                $line = rtrim($line, "\r\n");

                if ($line === '') {
                    // Empty line = event boundary
                    if ($eventData !== '') {
                        yield new ServiceResponse(
                            statusCode: 200,
                            body: $eventData,
                            metadata: ['event_type' => $eventType],
                        );
                        $eventData = '';
                        $eventType = 'message';
                    }
                    continue;
                }

                if (str_starts_with($line, 'data: ')) {
                    $eventData .= ($eventData !== '' ? "\n" : '') . substr($line, 6);
                } elseif (str_starts_with($line, 'event: ')) {
                    $eventType = substr($line, 7);
                }
                // id: and retry: fields are silently consumed
            }
        } finally {
            fclose($stream);
        }
    }

    public function supports(string $protocol): bool
    {
        return $protocol === 'Sse';
    }
}
