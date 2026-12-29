<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

// ── Exception: ScCode ────────────────────────────────────────────────
// The error codes of the package: block 6400–6499, prefix SC.
// ─────────────────────────────────────────────────────────────────────

/**
 * The error codes of kariricode/service-client: block 6400–6499 of the
 * ecosystem registry under the prefix SC, so a log line that starts with
 * `[SC_6410]` names this package and one failure. Backed enum — ARFA 1.3
 * E-003 justification: the ErrorCode contract of kariricode/exception
 * reads the integer as `getCode()`.
 *
 * Error code ranges:
 *   6400-6409  Resolving a service and its transport (ConfigurationException)
 *   6410-6419  Connecting (TransportException)
 *   6420-6429  Transport failures and responses (TransportException, UpstreamErrorException)
 *   6430-6439  Encoding payloads (ResponseException, RequestException)
 *   6440-6449  Resilience (CircuitOpenException)
 *   6450-6459  reserved
 *   6460-6469  Channels (TransportException)
 *   6470-6479  Requests (RequestException)
 *   6480-6489  reserved
 *   6490-6499  Configuration (ConfigurationException)
 *
 * The 4.0.1 tarball used 6000–6099, which kariricode/database holds; the
 * registry moved the package to 6400–6499 with every code shifted by 400,
 * before the first release (ADR-006).
 *
 * Preconditions: a code is stable API (registry rule 4): a case is never
 * renumbered and a retired value is never reused.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\ScCode;
 *
 * assert(ScCode::Timeout->value === 6411);
 * assert(ScCode::prefix() === 'SC');
 * assert(ScCode::block()->first === 6400 && ScCode::block()->last === 6499);
 * ```
 *
 * References: ADR-006; Spec V4.3.3 §8.4; the registry of record,
 * CODE-BLOCKS.md of kariricode/exception. ARFA 1.3 P5: stable,
 * machine-readable codes.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
enum ScCode: int implements ErrorCode
{
    case ServiceNotFound = 6401;
    case TransportNotFound = 6402;
    case ConnectionFailed = 6410;
    case Timeout = 6411;
    case TransportError = 6420;
    case StreamRejected = 6421;
    case ResponseTooLarge = 6422;
    case UpstreamError = 6423;
    case ResponseNotDecodable = 6430;
    case PayloadNotEncodable = 6431;
    case CircuitOpen = 6440;
    case ChannelClosed = 6460;
    case InvalidHeader = 6470;
    case InvalidMethod = 6471;
    case InvalidPath = 6472;
    case InvalidConfiguration = 6490;
    case InvalidEndpoint = 6491;

    #[\Override]
    public static function prefix(): string
    {
        return 'SC';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(6400, 6499);
    }
}
