<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\ValidationException as ValidationBase;

// ── Exception: RequestException ──────────────────────────────────────
// A request that cannot be sent as it was built.
// ─────────────────────────────────────────────────────────────────────

/**
 * Rejects a request that cannot be sent as built: a header name that is
 * not a token or a value with control characters (header injection,
 * CWE-113), a method that is not a token, a path with control characters
 * or spaces, a payload JSON cannot encode. Values that may be secret —
 * header values, paths with query strings, payloads — stay out of the
 * message.
 *
 * Preconditions: built only through its named constructors.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $request = $request->withHeaders(['X-Tenant' => $tenantFromInput]);
 *     } catch (RequestException $e) {
 *         $message = $e->getMessage(); // [SC_6470] Header "X-Tenant" …
 *     }
 *
 * References: ADR-006, ADR-008; Spec V4.3.3 §8.4 (Validation family); RFC
 * 9110 §5.1, §5.5, §9.1; CWE-113.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-5.5
 *
 * @api
 */
final class RequestException extends ValidationBase implements ServiceClientException
{
    public static function invalidHeader(string $name): self
    {
        return new self(ScCode::InvalidHeader, 'Header ' . self::quote($name) . ' has a name that is not a token or a value with control characters.');
    }

    public static function invalidMethod(string $method): self
    {
        return new self(ScCode::InvalidMethod, 'Method ' . self::quote($method) . ' is not an HTTP token.');
    }

    public static function invalidPath(): self
    {
        return new self(ScCode::InvalidPath, 'Request path contains control characters or spaces.');
    }

    public static function payloadNotEncodable(string $reason, ?\Throwable $previous = null): self
    {
        return new self(errorCode: ScCode::PayloadNotEncodable, message: "Request payload cannot be encoded as JSON: {$reason}.", previous: $previous);
    }
}
