<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Contract\Exception\Runtime;
use KaririCode\Exception\ProtocolException as ProtocolBase;
use KaririCode\Exception\ErrorCode;

// ── Exception: ResponseException ─────────────────────────────────────
// A response body that does not follow its format.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a response that breaks its format: a body that is not the JSON
 * that `ServiceResponse::json()` or GraphqlTransport expect. The peer is
 * at fault, not the caller; the message gives the decoder's reason, never
 * the body.
 *
 * Family Runtime, a fault of the server (ADR-011): an edge answers 500, or
 * 503 with a delay, with a generic text, never the decoder's reason. It
 * keeps its Protocol base until 5.0.0, so a catch of `Protocol` or of that
 * base still catches it; `Category::of()` reads Runtime first.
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
 * References: ADR-006; ADR-011; Spec V4.3.3 §8.4; KaririCode Specification
 * ADR-001 and ADR-002; RFC 8259; CWE-209.
 *
 * @see https://www.rfc-editor.org/rfc/rfc8259
 *
 * @api
 */
final class ResponseException extends ProtocolBase implements ServiceClientException, Runtime
{
    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-012).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function bodyNotJson(?\Throwable $previous = null): self
    {
        return new self(errorCode: ScCode::ResponseNotDecodable, message: 'Response body is not valid JSON (the previous exception says why).', previous: $previous);
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use bodyNotJson(); the decoder's reason goes in the previous exception (E-047) (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function notDecodable(string $reason, ?\Throwable $previous = null): self
    {
        return new self(errorCode: ScCode::ResponseNotDecodable, message: "Response body is not valid JSON: {$reason}.", previous: $previous);
    }
}
