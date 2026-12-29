<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Contract;

// ── Contract: TokenSource ────────────────────────────────────────────
// Bearer tokens for an audience, with a refresh.
// ─────────────────────────────────────────────────────────────────────

/**
 * Issues bearer tokens for an audience and refreshes one the server
 * rejected: an OAuth 2.0 client-credentials client, a token cache, a
 * workload identity. AuthInterceptor::fromTokenSource() sends `token()`
 * and, when the response is 401, sends the request once more with
 * `refresh()`.
 *
 * Preconditions: tokens carry no control characters; refresh() returns a
 * token newer than the rejected one, or throws.
 *
 * Thread-safety: implementations that cache tokens keep that state per
 * instance.
 *
 * Side effects: implementations may call an authorization server.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Contract\TokenSource;
 * use KaririCode\ServiceClient\Tests\Unit\Double\FakeTokenSource;
 *
 * $source = new FakeTokenSource();
 * assert($source instanceof TokenSource);
 * assert($source->token('catalog') === 'token-1');
 * assert($source->refresh('catalog') === 'token-2');
 * assert($source->audiences === ['catalog', 'catalog']);
 * ```
 *
 * References: ADR-007; RFC 6749 §4.4 (client credentials); RFC 6750 §3
 * (the WWW-Authenticate response to an invalid token).
 *
 * @see https://www.rfc-editor.org/rfc/rfc6750#section-3
 *
 * @api
 */
interface TokenSource
{
    public function token(string $audience): string;

    public function refresh(string $audience): string;
}
