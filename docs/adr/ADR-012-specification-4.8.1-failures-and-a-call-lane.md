# ADR-012: Specification 4.8.1: One Rule per Named Constructor, Typed Failure Data, a Call Lane

## Status

Accepted — V5.1.0; amends ADR-006 (codes and families stay as it set them)

## Date

2026-12-17

## Context

KaririCode Specification 4.8.1 gives a failure class its shape (§8.4,
E-073, E-074): one named constructor per rule, none taking a part of its
text from its caller; what a handler needs in typed properties; a private
constructor, or, where a class inherited the public constructor of its
`kariricode/exception` base, one declared `@deprecated <version> Private in
<next major>` in the next minor release (`kariricode/exception` ADR-006);
and a message that never repeats a rejected value or a foreign message
(E-047). An inline override of an analyser names the tool limitation beside
it (E-077), a test carries `#[Test]` and no `test` prefix (§19.8, E-091),
and a component on the request path declares instruction lanes that read
what they produce (§13.4, E-078, E-094).

5.0.0 had six named constructors that took a text:
`ConfigurationException::invalidConfiguration($component, $reason)`, for
thirteen settings of nine classes, and `invalidEndpoint($reason)`, for
three, one of which repeated the rejected port;
`TransportException::connectionFailed($service, $reason)`, for two rules,
one of which passed the reason PHP's stream wrapper gave, and
`transportError($service, $reason)`, for seven;
`RequestException::payloadNotEncodable($reason)` and
`ResponseException::notDecodable($reason)`, which passed `json_encode()`'s
and `json_decode()`'s own messages. `invalidHeader()` and `invalidMethod()`
repeated a header name or a method that failed their check. Four classes
inherited the public constructor of their base, and none carried typed
data. Fourteen inline overrides gave a reason of the domain, none of a
tool, and three changed nothing. Two hundred and one tests had a `test`
prefix, and two test helpers were public. Calling a service had no lane.

## Decision

1. **One rule per named constructor.** `ConfigurationException` gains
   `defaultTimeoutNotPositive()`, `basicUserHasAColon()`,
   `headerProviderMalformed()`, `tokenNotAString()`,
   `requestTimeoutNotPositive()`, `requestWithoutEndpoint()`,
   `backoffBaseDelayNegative()`, `backoffMultiplierBelowOne()`,
   `backoffMaximumBelowBase()`, `backoffJitterOutOfRange()`,
   `httpLimitsNotPositive()`, `rateLimitSettingsInvalid()`,
   `retryAttemptsBelowOne()`, `circuitBreakerSettingsInvalid()`,
   `endpointHostInvalid()`, `endpointPortOutOfRange()` and
   `endpointBasePathInvalid()`; `TransportException` gains
   `channelNotOpened()`, `streamNotOpened()`, `notAnEventStream()`,
   `webSocketFactoryMissing()`, `webSocketFactoryReturnedNoChannel()`,
   `grpcInvokerMissing()`, `grpcInvokerFailed()`, `grpcStatusMissing()`
   and `bodyNotRead()`; `RequestException` gains `headerNameNotAToken()`,
   `headerValueHasControlCharacters()`, `methodNotAToken()` and
   `payloadNotJson()`; `ResponseException` gains `bodyNotJson()`. Every
   call site throws them; `Backoff` throws from the `match` that finds the
   setting. The eight replaced constructors are deprecated until 6.0.0 and
   keep their 5.0.0 behaviour.
2. **No rejected value or foreign message in a message (E-047).** The
   port, a header name that is not a token and a method that is not one
   are gone; a header whose value holds a control character is still named,
   since its name passed. The reasons of `json_encode()`, `json_decode()`
   and the stream wrapper stay in the previous exception (a `JsonException`,
   or an `ErrorException` that holds the wrapper's reason, never the URL),
   and the message says so.
3. **Typed failure data**, `public private(set)`, set after `new self`:
   `ConfigurationException::$service`, `$protocol`, `$pattern`,
   `$component`; `RequestException::$header`; `TransportException::$service`,
   `$seconds`, `$status`, `$limit`. `CircuitOpenException` and
   `UpstreamErrorException` already carried theirs, with private
   constructors.
4. **Constructors.** `ConfigurationException`, `RequestException`,
   `ResponseException` and `TransportException` declare the constructor
   they inherited, with `@deprecated 5.1.0 Private in 6.0.0`.
5. **Inline overrides.** Removing all fourteen was tried, together and one
   by one: three change nothing and go (`@var mixed $headers` of
   `AuthInterceptor::headersFrom()`, `$line` of `HttpStream` and `$channel`
   of `WebSocketTransport`); each of the other eleven still hides a Psalm or
   PHPStan error and names the limitation beside its domain note:
   `MixedAssignment` for any mixed value, even one narrowed next (ten), and
   an array, which neither analyser narrows from `array_all()` over its keys
   and values.
6. **Tests.** The 201 tests with a `test` prefix take the name of the
   behaviour they check (§19.8); the two helpers anonymous interceptors
   called become private and reach them as closures.
7. **A call lane.** `service-client-call` makes the README's payments call
   1,000 times per pass through tracing, a timeout, a bearer token and
   retries, to a transport in the lane that answers at once, so it counts
   the client's own work and no network; it reads every answer, disables
   the cycle collector and fails when the count of decoded answers differs
   from the expected one. Instructions per steady pass on PHP 8.4.28,
   `tools/quality/devkit-instructions.json`:

   | Mode | 5.1.0 (baseline) | 5.0.0, same lane |
   |---|---|---|
   | opcache | 90,922,756 | 90,904,764 |
   | jit | 76,737,441 | 76,735,441 |

   The runs set `opcache.file_update_protection=0` through
   `PHP_INI_SCAN_DIR`: with its default of 2 seconds, Devkit 1.9.0 can count
   about 240,000 more instructions in the first lane of a run.
8. **What waits for 6.0.0.** A class for each failure (`ExceptionShapeTest`
   lists `ConfigurationException`, `RequestException` and
   `TransportException`, which carry several codes), the private
   constructors and the removal of the deprecated named constructors.

## Consequences

- A handler reads the service, the protocol and pattern, the component,
  the header, the timeout, the status or the limit from typed properties;
  messages are not part of the compatibility promise (§32.3).
- Operators find the cause of a refused connection, of a body that is not
  JSON and of a payload JSON cannot encode in the previous exception.
- A 5.0 caller of `new` on the four classes and of the deprecated named
  constructors keeps working until 6.0.0.
- `composer perf-cachegrind` gates the cost of a call through the
  interceptors, about 91,000 instructions with OPcache, where Valgrind is
  installed.

## Alternatives Considered

1. **One named constructor per class that takes the rule from an enum** —
   rejected: one constructor would state many rules, and §8.4 asks for one
   rule each.
2. **Keep the stream wrapper's reason in the message** — rejected: it is
   a foreign message (E-047); it stays one call away, in the previous
   exception.
3. **Private constructors in 5.1.0** — rejected: `new` on the four classes
   would break inside 5.x (§32.3).

## References

- KaririCode Specification 4.8.1 §8.4, §13.3, §13.4, §19.8, §29.2, §32.3;
  errata E-047, E-073, E-074, E-077, E-078, E-091, E-094
- `kariricode/exception` SPEC-001 §2.3 and §4; its ADR-006
- ADR-005, ADR-006, ADR-008, ADR-011
