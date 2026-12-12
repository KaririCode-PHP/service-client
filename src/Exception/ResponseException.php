<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ProtocolException as ProtocolBase;

// ── Exception: ResponseException ─────────────────────────────────────
// A response body that does not follow its format.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a response that breaks its format: a body that is not the JSON
 * that `ServiceResponse::json()` or GraphqlTransport expect. The peer is
 * at fault, not the caller; the message gives the decoder's reason, never
 * the body.
 *
 * Preconditions: built only through its named constructor.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $data = $result->response->json();
 *     } catch (ResponseException $e) {
 *         $message = $e->getMessage(); // [SC_6430] Response body is not valid JSON: Syntax error.
 *     }
 *
 * References: ADR-006; Spec V4.3.3 §8.4 (Protocol family); RFC 8259.
 *
 * @see https://www.rfc-editor.org/rfc/rfc8259
 *
 * @api
 */
final class ResponseException extends ProtocolBase implements ServiceClientException
{
    public static function notDecodable(string $reason, ?\Throwable $previous = null): self
    {
        return new self(errorCode: ScCode::ResponseNotDecodable, message: "Response body is not valid JSON: {$reason}.", previous: $previous);
    }
}
