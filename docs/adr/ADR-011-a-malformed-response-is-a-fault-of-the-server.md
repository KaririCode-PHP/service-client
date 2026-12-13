# ADR-011: A Malformed Response Is a Fault of the Server

## Status

Accepted — V4.2.0

## Date

2026-12-12

## Context

`ResponseException` (6430) reports a response body that is not the JSON it
should be. ADR-006 put it in the Protocol family, the family of malformed
wire data. Its own docblock says who is at fault: the peer, not the
caller.

[KaririCode Specification ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md)
reads Protocol as a fault of the caller: an HTTP edge answers 400, a gRPC
edge INVALID_ARGUMENT, and the caller reads the exception's own text,
because a client fault may show it (decision 3). A service that let this
exception reach its edge told its caller that the caller's request was
malformed, and showed the decoder's reason, when the request was fine and
a service behind it answered with something that is not JSON.

Moving the exception to the Runtime base would break a `catch (Protocol)`
in a minor release. Specification ADR-002 sets how a released exception
joins another family: it implements the family's interface and keeps its
base until the next major release.

## Decision

- `ResponseException` implements `Runtime` and keeps its Protocol base.
  `Category::of()` reads Runtime before Protocol, so an edge answers it as
  a fault of the server: HTTP 500, or 503 when a delay is known, gRPC
  UNAVAILABLE, with the generic text of Runtime, never the decoder's reason
  (CWE-209).
- Every `catch (Protocol)` and every catch of the Protocol base still
  catches it. 5.0.0 builds it on the Runtime base and drops Protocol.
- Its code, message and factory do not change. `CircuitBreakerInterceptor`
  already counted it as a failure; it still does.

## Consequences

- A malformed response no longer reaches a caller as its own mistake, and
  its decoder's reason stays in the logs.
- A queue retries a job that failed this way with backoff, as it retries
  Runtime: a proxy's error page during an outage is transient, and a peer
  that always answers badly ends in the dead-letter queue after the limit.
- Until 5.0.0 the exception carries two families; the conformance test
  lists it as the one transitional exception of the package.

## Alternatives Considered

- **Move it to the Runtime base now.** Rejected: a breaking change in a
  minor release.
- **Keep Protocol alone.** Rejected: the caller is blamed for the peer's
  fault, and sees the decoder's reason.
- **A category of its own for upstream failures.** Rejected: Specification
  ADR-001 has none, and Runtime already means "the server could not do it,
  try again later".

## References

- KaririCode Specification ADR-001 (decisions 2 and 3) and ADR-002
  (joining a family in a minor release).
- kariricode/exception ADR-005 (`Category::of()`, `Failure`).
- ADR-006 (exception families and the SC block).
- MITRE CWE-209.
