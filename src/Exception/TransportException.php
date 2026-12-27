<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Exception;

/**
 * Catch marker for the transport failure group.
 * The concrete failure types have one stable SC code and private constructors.
 * This marker preserves catch grouping, not the former factory API.
 *
 * Preconditions: implemented by the corresponding final component failures.
 * Thread-safety: interface, no state.
 * Side effects: none.
 * Example: catch (TransportException $failure) to inspect its code within the group.
 * References: ADR-012; Specification §8.4.
 *
 * @api
 */
interface TransportException extends ServiceClientException {}
