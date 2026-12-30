# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [6.1.0] — 2026-12-30

### Security

- **The headers of an answer have a limit of 256 KiB**, interim answers (1xx)
  included, for HTTP, GraphQL and event streams
  ([ADR-015](docs/adr/ADR-015-the-headers-of-an-answer-have-a-limit.md)). More is
  refused with `ResponseTooLargeException` (SC_6422). Before, only `memory_limit`
  stopped them, with a fatal error that ended the worker. An answer that 6.0.0
  returned with more headers fails now: this is the one exception to the
  [compatibility promise](README.md#compatibility).
- A header that a service repeats many times takes less time to read: the values
  are joined in place.

### Changed

- The package declares KaririCode Specification 4.11.1. Its erratum concerns
  `kariricode/contract` only, so no rule changes here.

## [6.0.0] — 2026-12-28

### Breaking changes

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
- `ConfigurationException`, `TransportException` and `RequestException` are
  interfaces now. A `catch` of them still works. They cannot be constructed,
  and their factories moved to one final class per code, such as
  `TimeoutException` and `InvalidHeaderException`. The codes do not change.
  The [migration record](docs/quality/STRICT-EXCEPTION-6-TARGET.md) lists every
  replacement.
- The data of a failure (`$service`, `$status`, `$limit`, `$seconds`,
  `$component`, `$header`…) belongs to the concrete class: catch that class
  before you read it.
- The public exception constructors and the factories deprecated in 5.1.0 are
  removed: `invalidConfiguration()`, `invalidEndpoint()`, `connectionFailed()`,
  `transportError()`, `invalidHeader()`, `invalidMethod()`,
  `payloadNotEncodable()` and `notDecodable()`.
- `ResponseException` belongs to the Runtime family only; a `catch` of the
  Protocol family no longer catches it.
- `RetryInterceptor` repeats `ConnectionFailedException` and
  `TimeoutException`. A custom transport must throw one of them for its failure
  to be retried.
- `LoggingInterceptor` and `ObservabilityBridge` report a failure as a token,
  such as `SC_6411` or `external_failure`, instead of the exception's message.
  Update log searches and alerts that match the old text. An exception thrown by
  the logger of `LoggingInterceptor` no longer reaches the caller.
- `SseTransport` refuses every method but GET, and POST when
  `maxPostResponseBytes` is set, with `InvalidMethodException`; 5.x sent them as
  GET. It also refuses a repeated or
  ambiguous Content-Type, and types that only start with `text/event-stream`.
- `HttpTransport`, `GraphqlTransport` and `SseTransport` fail where 5.x returned
  an incomplete answer, a shortened event stream or status 0: see *Fixed*. So does
  a server that states a longer `Content-Length` than it sends.
- An answer that stops inside its headers, or has a malformed header line, is a
  `TransportErrorException` (6420), which `RetryInterceptor` does not repeat. 5.x
  returned some of them as complete and reported others as a failed connection.
- The HTTP, GraphQL and Server-Sent Events transports open the socket themselves
  instead of going through PHP's `http` stream wrapper. They need
  `stream_socket_client()`, no longer need `allow_url_fopen`, and do not pass
  through a replacement of the wrapper, such as a test recorder. The request on the
  wire is the same.
- Timeouts, and the multiplier and jitter of `Backoff`, must be finite: `INF`
  and `NAN` are refused with `InvalidConfigurationException`.
- `CircuitBreakerInterceptor` and `RateLimitInterceptor` refuse `NAN` as an open
  duration, a capacity or a refill rate with `InvalidConfigurationException`. The
  breaker never rejected a call with it, and the limiter never waited.
- `ServiceClient` reads its configurations when it is built. `null` in place of a
  `ServiceConfiguration`, which 5.x took as "not configured", and an interceptor
  of the wrong type, which 5.x found at the first call of that service, end in a
  `TypeError` there.

### Added

- Interceptors for event streams. `AuthInterceptor`, `TracingInterceptor`,
  `TimeoutInterceptor`, `LoggingInterceptor` and `RateLimiterBridge` implement
  `StreamInterceptor` too, and the new `StreamCircuitBreakerBridge` holds one permit
  of a `ManualCircuitBreaker` for the life of a stream. They run only where you
  register them for streams, and none of them opens a stream again.

- `ServiceRequest::ssePost()` opens an event stream by POST, for services that stream
  the answer to a prompt. `SseTransport` sends it only when it was built with
  `maxPostResponseBytes`, the most bytes such an answer may have
  ([ADR-013](docs/adr/ADR-013-bounded-post-event-stream.md)). There is no deadline for
  the whole stream.

### Changed

- A call through `ServiceClient` runs about 12% fewer instructions than in 5.1.1, with OPcache and
  under the JIT; [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md) has the counts. They cover
  the client's own work in a call through tracing, timeout, bearer token and retry to a transport that
  answers at once, and do not say that a call over the network takes less time. The client now puts the
  interceptors of each configured service together once, when it is built, and copies the request once
  to add its endpoint and its default timeout. Building a client with many configured services is more
  work than before.

- An event stream takes more CPU for each event than in 5.1.1, because the package now finds the end of
  the stream itself. Only a very dense stream is likely to show it.

- The branch alias of `main` is `6.x-dev`.

- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

- For the development of this package only: CI runs KaririCode DevKit 1.15.0, pinned by version and
  SHA-256, and verifies its signature and build attestation. The instruction baseline of the call lane
  was measured again on 5.1.1 with PHP 8.4.29 ([evidence](docs/quality/CALL-LANE-RECALIBRATION.md)).
  The `fail-closed` test group also covers calls refused by the circuit breaker and the rate limiter
  bridge, endpoints that cannot form a URL, and answers cut or stalled at any point, over plain TCP
  and TLS.

### Fixed

- `HttpTransport` and `GraphqlTransport` refuse a response body that ends before
  its `Content-Length` or its last chunk with `TransportErrorException` (6420).
  5.x returned the part that had arrived as a complete response. A body whose
  length or chunks are contradictory or malformed is refused too, and so is one
  whose `Transfer-Encoding` repeats `chunked` or combines it with anything else
  ([ADR-014](docs/adr/ADR-014-a-body-ends-where-its-headers-say.md)).
- An answer that stalls inside its headers is a `TimeoutException`. 5.x could
  return status 200 with the late headers as the body, or with a header cut in two.
- An answer whose connection closes inside its headers is refused. 5.x could
  return it with status 200 and an empty body.
- An event stream in chunks, or with a `Content-Length`, that stops before its end
  gives the events that arrived and then a `TransportErrorException`. 5.x ended it
  like a complete stream. The framings refused for a body are refused here too.
- Over TLS, a body or an event stream that states no length is refused with 6420 when
  the connection breaks with an error. 5.x ended it like a complete one.
- Bytes after the stated `Content-Length` or the last chunk are not read. 5.x
  returned what followed a `Content-Length` as part of the body or stream. The
  answer to a `HEAD` request, and one with status 101, 204 or 304, has an empty body,
  whatever follows its headers.
- An event stream in chunks gives each event when it arrives. PHP's chunk filter
  could hold an event back until more data came or the read timed out.
- An event stream without a timeout of its own that gets no answer within PHP's
  `default_socket_timeout` ends with `TimeoutException` (6411). 5.x reported a failed
  connection (6410).
- More than one interim answer (1xx) before the final one is passed over. 5.x
  returned the second one as the response.
- An answer without an HTTP status is a `TransportErrorException`, not a response
  with status 0.
- An event stream opened by GET that stalls inside a line ends with
  `TimeoutException`. The part of the line that had arrived was delivered as a
  complete event.
- `HttpTransport` returns as soon as the body is complete, and an event stream in
  chunks or with a `Content-Length` ends there. Neither waits any longer for a server
  that keeps the connection open.
- `RetryInterceptor` ignores a `Retry-After` header that contains a NUL byte and
  waits the backoff. Such a header made PHP throw a `ValueError`, and the 429 or
  503 was lost.
- `HttpTransport` refuses `PHP_INT_MAX` as `maxResponseBytes` when it is built. 5.x
  took it, and the first answer ended in a `TypeError`.
- `Backoff` keeps a delay beyond the integer range at `maxDelayMs`. 5.x could return a
  negative one when `maxDelayMs` was close to `PHP_INT_MAX`.
- Response headers, the data lines of an event and the headers added to a request are
  handled without temporary copies. Order and content stay the same.

### Documentation

- README and SECURITY.md say that a gRPC invoker receives neither the timeout nor
  the `tls` setting, and that only PHP's `memory_limit` bounds response headers.
- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101). *Limits* now names the state kept
  per process, the missing connection reuse and the reading of a 503.

## [5.1.1] — 2026-12-20

### Changed

- Clarify the upstream vulnerability-reporting scope and integration support
  boundaries in SECURITY.md (PR #13).

## [5.1.0] — 2026-12-17

Conformance with KaririCode Specification 4.8.1 (ADR-012). Nothing a 5.0
caller uses is removed; codes stay, and no message repeats a rejected value
or a message of PHP.

### Added

- One named constructor per rule (§8.4, E-073): seventeen on
  `ConfigurationException` (`retryAttemptsBelowOne()`,
  `endpointPortOutOfRange()`, `backoffJitterOutOfRange()`…), nine on
  `TransportException` (`channelNotOpened()`, `streamNotOpened()`,
  `grpcInvokerFailed()`…), four on `RequestException`
  (`headerNameNotAToken()`, `headerValueHasControlCharacters()`,
  `methodNotAToken()`, `payloadNotJson()`) and `ResponseException::bodyNotJson()`.
- Typed failure data, `public private(set)`: `$service`, `$protocol`,
  `$pattern`, `$component`, `$header`, `$seconds`, `$status`, `$limit`.
- Instruction lane `service-client-call`, with OPcache and with JIT, its
  baseline in `tools/quality/devkit-instructions.json` and `composer
  perf-cachegrind` (§13.4); 5.1.0 counts within 0.02% of 5.0.0 on it.
- `ExceptionShapeTest` and `TestNamesTest` in the conformance suite; the
  exception test checks each rule's code, message and data.

### Changed

- No message repeats the rejected port, a header name that is not a token
  or a method that is not one. The reasons of `json_encode()`,
  `json_decode()` and PHP's stream wrapper move to the previous exception
  (E-047). Messages are not part of the compatibility promise (§32.3).
- `ServiceRequest` checks a header's name and value apart, so each fails
  with its own rule.
- Eleven inline overrides name the analyser limitation beside them; three
  that changed nothing go (E-077).
- The 201 tests with a `test` prefix take the name of the behaviour they
  check, and two test helpers become private (§19.8, E-091).
- CI runs KaririCode Devkit 1.9.0 from its release PHAR, checked by
  SHA-256; `composer.json` declares Specification 4.8.1.

### Deprecated

- `ConfigurationException::invalidConfiguration()` and `invalidEndpoint()`,
  `TransportException::connectionFailed()` and `transportError()`,
  `RequestException::payloadNotEncodable()` and
  `ResponseException::notDecodable()`, which take a text, and
  `RequestException::invalidHeader()` and `invalidMethod()`, which repeat a
  rejected name: use the named constructor of the rule. All go in 6.0.0.
- The public constructors of `ConfigurationException`, `RequestException`,
  `ResponseException` and `TransportException`, inherited from their
  `kariricode/exception` base: each class now declares it with
  `@deprecated 5.1.0 Private in 6.0.0`.

## [5.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\ServiceClient\Interceptor\` | `KaririCode\ServiceClient\Core\Interceptor\` |
  | `KaririCode\ServiceClient\Transport\` | `KaririCode\ServiceClient\Core\Transport\` |

- The tests mirror the new folders.
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.10.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.2.0] — 2026-12-12

### Fixed

- `ResponseException` (6430), a response body that is not the JSON it
  should be, implements `Runtime`: the peer is at fault, so an edge that
  encodes failures by category (KaririCode Specification ADR-001) answers
  500, or 503 with a delay, with a generic text, instead of the 400 and the
  decoder's reason of a Protocol failure (ADR-011). It keeps its Protocol
  base, so every catch of `Protocol` or of that base still catches it.

### Deprecated

- The Protocol family of `ResponseException`; 5.0.0 builds it on the
  Runtime base.

## [4.1.0] — 2026-12-12

### Changed

- `RetryInterceptor` decides by the category of the response, as
  KaririCode Specification ADR-001 asks (decision 4; ADR-010):
  ResourceExhausted (429) and Runtime (503) are repeated for any request,
  a fault of the server (500, 502) and DeadlineExceeded (504) only when
  the request is safe to repeat, a Conflict (409) never. Which responses
  are repeated does not change.
- Requires kariricode/exception `^2.1`.

## [4.0.1] — 2026-11-28

The first release published from this repository: the 4.0 line was
developed outside it and delivered as a tarball, and no 4.0.x was ever
installable (it required an unpublished `kariricode/contract` ^4.0). It
was prepared in two passes — the tarball's own review of 2026-03-09
(4.0.1 over 4.0.0, recorded below the conformance pass) and the
conformance pass of 2026-11-28 to KaririCode Specification V4.3.3.

### Spec V4.3.3 conformance (2026-11-28)

**Breaking**

- Requires `kariricode/contract` ^2.11 and `kariricode/exception` ^2.0.3;
  `composer.lock` is committed and `extra.arfa` became `extra.kariricode`
  (ADR-005).
- Every exception carries a code from block 6400–6499 under the prefix SC
  (ADR-006): `ServiceClientException` is now the interface every exception
  implements; the factories moved to `ConfigurationException`,
  `TransportException`, `CircuitOpenException`, `ResponseException` and
  `RequestException`. All codes changed (6000–6099, which
  kariricode/database holds, became SC_6401–SC_6491); `exhaustedRetries()`
  and `serializationFailed()` are removed.
- `Transport`, `StreamingTransport` and `BidirectionalTransport` take a
  `Protocol` in `supports()`, and `TransportRegistry` looks transports up
  by `Protocol` (ADR-002).
- RetryInterceptor repeats 500, 502, 504, connection failures and
  timeouts only for idempotent methods or requests with an
  Idempotency-Key header; its constructor takes `maxAttempts`, a
  `Backoff` and a sleep closure (ADR-009).
- HttpTransport and SseTransport no longer follow redirects; a 3xx is
  returned (ADR-008).
- `ServiceClient` takes its per-service configurations in the constructor
  and `configure()` is removed; `ServiceClientFactory` passes them
  (ADR-001).
- CircuitBreakerBridge takes a `Resilience\CircuitBreaker` and
  RateLimiterBridge a `Resilience\RateLimiter` of kariricode/contract;
  `AuthenticatorBridge` is removed (ADR-007).
- `ServiceRequest` rejects invalid header names and values and timeouts
  that are not positive; `ServiceEndpoint` rejects hosts, ports and base
  paths that cannot form a URL.
- `CallResult::$fromCache` is removed; GrpcTransport passes the target as
  `host:port`; `ServiceRequest::websocket()` uses GET.

**Added**

- `ValueObject\Backoff`; `Contract\TokenSource` and
  `AuthInterceptor::fromTokenSource()`; `ServiceClientFactory::create()`;
  `ServiceRequest::header()`, `ServiceResponse::header()` and
  `ServiceResponse::withMetadata()`; `Exception\ScCode` and
  `UpstreamErrorException`.
- `HttpTransport` options `defaultTimeoutSeconds` and `maxResponseBytes`.
- The integration suite, which runs the transports against PHP's
  built-in web server, and the conformance suite.
- SECURITY.md, CONTRIBUTING.md, ADR-005 to ADR-009 and the QD-V433
  record.

**Changed**

- The gates run through KaririCode Devkit with the root configs:
  PHPStan level max on `src` and `tests`, Psalm level 1, PER-CS 3.0, the
  §13 budgets with an empty baseline, Infection with MSI ≥ 80, the secret
  scan and both audits; CI pins actions by SHA and kcode by SHA-256
  (ADR-005).
- A string payload is sent as application/octet-stream unless the
  request sets Content-Type.
- The built-in circuit breaker and rate limiter read a monotonic clock;
  the circuit breaker counts only failures of the dependency.
- Every type documents its preconditions, thread safety, side effects,
  an example and its references; calls with three or more arguments name
  them; ADR-001 to ADR-004 follow the canonical layout and record their
  amendments.

**Fixed**

- RetryInterceptor repeated a POST after a 502, a 504 or a dropped
  connection, which could duplicate a payment; its jitter could exceed
  the maximum delay, it ignored Retry-After, and `maxAttempts: 0` threw
  without sending. A Retry-After HTTP-date is read with an explicit
  IMF-fixdate format, not `DATE_RFC7231`, which PHP 8.5 deprecates.
- Header values and methods went to the wire unchecked, so input with
  CR LF could inject headers or a request (CWE-113).
- Redirects were followed with the original headers, Authorization
  included, to any origin.
- Failures carried PHP's warning, with the full URL and its query string.
- A timeout was reported as a connection failure; bodies had no size
  limit; a repeated response header kept only its last value; the status
  came from `$http_response_header`, which PHP 8.5 deprecates.
- SseTransport dropped `data:` lines without a space, ignored ids and
  parsed error pages as event streams.
- GraphqlTransport answered 200 for any response with GraphQL errors.
- GrpcTransport treated a missing status as OK.
- `ServiceResponse::json()` threw an uncoded `JsonException`.
- CircuitBreakerBridge recognised a rejection by searching the message
  for "circuit" or "open"; RateLimiterBridge treated the limiter's
  decision object as true and never limited a call; AuthenticatorBridge
  called a method kariricode/authenticator does not have.
- CircuitBreakerInterceptor opened on the caller's own invalid requests;
  RateLimitInterceptor divided by a refill rate of zero.
- TracingInterceptor sent any string the provider returned as the trace
  ID.
- `CallResult` never reported attempts or the trace ID.

### Review of the 4.0.1 tarball (2026-03-09)

**Fixed**

- HttpTransport claimed GraphQL support, so GraphqlTransport could be
  bypassed depending on registration order.
- HttpTransport reported the first status of a redirect chain instead of
  the last.
- CircuitBreakerInterceptor did not reset its failure count in half-open,
  so one failure after the cooldown reopened it.
- `ServiceClient::connect()` bypassed the interceptor pipeline.

**Changed**

- RetryInterceptor caught `\Throwable` with a transient-error filter
  (narrowed again in the conformance pass, above).
- `ServiceConfiguration::$defaultTimeoutSeconds` was applied to requests
  without a timeout.

**Removed**

- The unused `CallPattern` enum, the `$halfOpenSuccessRatio` parameter of
  CircuitBreakerInterceptor and a buffer SseTransport never read.

### 4.0.0 (tarball, 2026-03-09)

The first version: a service client with three call patterns, eight
contracts, five transports, seven interceptors, four bridges and a map
resolver.

[Unreleased]: https://github.com/KaririCode-PHP/service-client/compare/v6.1.0...HEAD
[4.2.0]: https://github.com/KaririCode-PHP/service-client/compare/v4.1.0...v4.2.0
[4.1.0]: https://github.com/KaririCode-PHP/service-client/compare/v4.0.1...v4.1.0
[6.1.0]: https://github.com/KaririCode-PHP/service-client/compare/v6.0.0...v6.1.0
[6.0.0]: https://github.com/KaririCode-PHP/service-client/compare/v5.1.1...v6.0.0
[5.1.1]: https://github.com/KaririCode-PHP/service-client/releases/tag/v5.1.1
[5.1.0]: https://github.com/KaririCode-PHP/service-client/releases/tag/v5.1.0
[5.0.0]: https://github.com/KaririCode-PHP/service-client/releases/tag/v5.0.0
[4.0.1]: https://github.com/KaririCode-PHP/service-client/releases/tag/v4.0.1
