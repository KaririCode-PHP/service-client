<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

/**
 * Catch marker for the request failure group.
 * The concrete failure types have one stable SC code and private constructors.
 * This marker preserves catch grouping, not the former factory API.
 *
 * Preconditions: implemented by the corresponding final component failures.
 * Thread-safety: interface, no state.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\ServiceClient\Exception\RequestException;
 * use KaririCode\ServiceClient\Exception\InvalidMethodException;
 *
 * try {
 *     throw InvalidMethodException::methodNotAToken();
 * } catch (RequestException $failure) {
 *     assert($failure->getCode() === 6471);
 * }
 * ```
 *
 * References: ADR-012; Specification §8.4.
 *
 * @api
 */
interface RequestException extends ServiceClientException {}
