<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Exception\ErrorCode;

// ── Exception: ServiceClientException ────────────────────────────────
// Marker of every exception the package throws.
// ─────────────────────────────────────────────────────────────────────

/**
 * The marker every exception of kariricode/service-client implements, so
 * one `catch` covers the package, as the base class of the same name did
 * in the 4.0.1 tarball; each concrete exception also extends the
 * kariricode/exception base of its family and carries an ScCode case in
 * `$errorCode`.
 *
 * Families: an unknown service or transport and invalid settings are
 * Configuration (the deployment is wrong); connection failures, timeouts,
 * transport errors and open circuits are Runtime (often transient); a
 * response that cannot be decoded is Runtime (the peer broke the
 * format); a request that cannot be sent as built is Validation. Messages
 * name services, headers and statuses, never header values, payloads or
 * URLs, which may carry credentials.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface; no state.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\ServiceClientException;
 * use KaririCode\ServiceClient\Exception\ResponseException;
 *
 * try {
 *     throw ResponseException::bodyNotJson();
 * } catch (ServiceClientException $failure) {
 *     assert($failure->getCode() === 6430);
 * }
 * ```
 *
 * References: ADR-006; Spec V4.3.3 §8.4. ARFA 1.3 P5: one catch point,
 * coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
interface ServiceClientException extends ExceptionInterface
{
    /** The ScCode case of the failure; `getCode()` is its integer. */
    public ErrorCode $errorCode { get; }
}
