# ADR-006: Error Codes SC 6400–6499 on the kariricode/exception Families

## Status

Accepted — V4.0.1

## Date

2026-11-28

## Context

The 4.0.1 tarball threw one class, `ServiceClientException extends
\RuntimeException`, with ten factories and integer codes 6001–6090, four
of which no code path threw (`timeout`, `serializationFailed`,
`channelClosed`, `invalidConfiguration`). Every failure looked the same
to a caller and to an HTTP edge: an unknown service (a deployment
error), a refused connection (often transient) and a malformed response
(the peer's fault) were all `\RuntimeException`. Other failures escaped
uncoded: `JsonException` from `ServiceResponse::json()` and from
encoding a payload, and the SPL exceptions of PHP's stream wrapper.

The ecosystem registry, CODE-BLOCKS.md of kariricode/exception, gives
6000–6099 to kariricode/database, which the review put first under its
tie-break rule (reviewed code wins), and proposes 6400–6499 for this
package, with every code shifted by 400.

### Prior Art

- kariricode/exception 2.0: `ErrorCode` enums with a prefix and a block,
  the family bases (Configuration, NotFound, Validation, Protocol,
  Runtime, ContainerFailure) and the CODE-BLOCKS.md registry.
- kariricode/configurator ADR-011, kariricode/runtime ADR-008: the same
  move.
- kariricode/contract `Resilience\CallNotPermittedException`, which
  kariricode/circuit-breaker implements.

## Decision

1. `Exception\ScCode` is the code table: prefix SC, block 6400–6499,
   ranges per concern (resolution, connecting, transport and responses,
   payload encoding, resilience, channels, requests, configuration).
   Messages start with `[SC_<code>]`.
2. `ServiceClientException` becomes the marker interface every exception
   implements, so `catch (ServiceClientException $e)` keeps working; the
   factories move to final classes, each on the kariricode/exception
   base of its family:

| Class | Family | Codes | What it reports |
|---|---|---|---|
| ConfigurationException | Configuration | 6401, 6402, 6490, 6491 | unknown service or transport, settings out of range, an endpoint that is not a host and port |
| TransportException | Runtime | 6410, 6411, 6420–6422, 6460 | refused connection, timeout, transport error, rejected stream, oversized response, closed channel |
| UpstreamErrorException | Runtime | 6423 | a 5xx carried through a contract circuit breaker (ADR-007) |
| CircuitOpenException | Runtime, and the contract's CallNotPermittedException | 6440 | a call rejected by an open circuit, with Retry-After |
| ResponseException | Protocol | 6430 | a response body that is not the JSON it should be |
| RequestException | Validation | 6431, 6470–6472 | a payload JSON cannot encode, an invalid header, method or path |

3. Messages name services, headers, methods and statuses, quoted with the
   base's `quote()`, which escapes control and bidirectional characters;
   they never carry a header value, a payload, a body or a URL, which may
   hold credentials.
4. `exhaustedRetries` (6050) is not carried over: RetryInterceptor returns
   the last response or rethrows the last failure (ADR-009).

## Consequences

### Positive

- An HTTP edge maps the families: Configuration to 500, Runtime to 503
  or 500, CallNotPermitted to 503 with Retry-After, Validation to 422.
- RetryInterceptor and CircuitBreakerInterceptor decide on codes and
  classes instead of messages.

### Negative

- Every code changed, and the factories moved off the class callers
  caught; no 4.0.x release shipped them, so 4.0.1 is the first coded
  release.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep 6000–6099 | the registry gives them to kariricode/database |
| One class per code | twenty classes for one catch point and five families |
| All Runtime | an unknown service is not transient and a bad header is the caller's input: the edge would answer 503 and invite a retry |
| A fresh block of 400 codes | 17 codes fit a block of 100 with room per concern |

## References

- kariricode/exception CODE-BLOCKS.md: https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
- KaririCode Specification V4.3.3 §8.4 (exception families); errata E-047 (no secrets in messages).
- CWE-209 (error messages with sensitive information).
- ADR-007, ADR-008, ADR-009.
