<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Core\Transport;

use KaririCode\ServiceClient\Exception\PayloadNotEncodableException;
use KaririCode\ServiceClient\Exception\RequestException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;

/**
 * Shared body encoding policy for unary HTTP and explicitly opened POST streams.
 *
 * Preconditions: the request has passed ServiceRequest header validation.
 * Thread-safety: stateless; each call uses only the supplied request.
 * Side effects: invokes JSON serialization if the value is not a string or null.
 * Example: HttpRequestBody::encode(ServiceRequest::http(service: 'example', method: 'PUT', path: '/resource')).
 * References: ADR-008 decision 5; ADR-013.
 *
 * @internal
 */
final class HttpRequestBody
{
    /**
     * @return array{0: string|null, 1: string}
     *
     * @throws RequestException When the payload cannot be encoded as JSON
     */
    public static function encode(ServiceRequest $request): array
    {
        if ($request->payload === null) {
            return [null, ''];
        }

        if (is_string($request->payload)) {
            return [$request->payload, 'application/octet-stream'];
        }

        try {
            return [json_encode(value: $request->payload, flags: JSON_THROW_ON_ERROR), 'application/json'];
        } catch (\JsonException $exception) {
            throw PayloadNotEncodableException::payloadNotJson($exception);
        }
    }
}
