<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;

// ── Exception: ResponseException ─────────────────────────────────────
// A response body that does not follow its format.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a response that breaks its format: a body that is not the JSON
 * that `ServiceResponse::json()` or GraphqlTransport expect. The peer is
 * at fault, not the caller; the decoder's reason is in the previous
 * exception, and the message never holds the body.
 *
 * Family Runtime, a fault of the server (ADR-011): an edge answers 500, or
 * 503 with a delay, with a generic text, never the decoder's reason. It
 * uses the Runtime base directly; a catch of the Protocol family no longer
 * catches this upstream fault.
 *
 * Preconditions: built only through its named constructor.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\ResponseException;
 *
 * $cause = new JsonException('example cause');
 * $failure = ResponseException::bodyNotJson($cause);
 * assert($failure->getCode() === 6430);
 * assert($failure->getPrevious() === $cause);
 * ```
 *
 * References: ADR-006; ADR-011; Spec V4.3.3 §8.4; KaririCode Specification
 * ADR-001 and ADR-002; RFC 8259; CWE-209.
 *
 * @see https://www.rfc-editor.org/rfc/rfc8259
 *
 * @api
 */
final class ResponseException extends RuntimeBase implements ServiceClientException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ScCode::ResponseNotDecodable, message: $message, previous: $previous);
    }

    public static function bodyNotJson(?\Throwable $previous = null): self
    {
        return new self(message: 'Response body is not valid JSON (the previous exception says why).', previous: $previous);
    }

}
