# ADR-004: Immutable Request/Response Value Objects

## Status

Accepted — V4.0.1 (decided in the 4.0 line; the values validate their
contents since the conformance pass, see Amendment)

## Date

2026-03-09 — decided in the 4.0 tarball; recorded in this layout on
2026-11-28.

## Context

Interceptors change requests (headers, timeouts) and observe responses.
With mutable objects, one interceptor's change is visible to others in
an order that depends on when each runs.

### Prior Art

- PSR-7's immutable messages and their `with*()` methods.
- ARFA 1.3 P2 (immutable values).

## Decision

`ServiceRequest`, `ServiceResponse`, `ServiceEndpoint` and `CallResult`
are `final readonly class` values; a change produces a new instance
through a `with*()` method.

## Consequences

### Positive

- No hidden side effects between interceptors; values can be shared.

### Negative

- One allocation per change, negligible next to a network call.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Mutable objects | changes leak between interceptors |
| A builder per change | verbose for adding one header |

## References

- PSR-7, "Immutability".
- ARFA 1.3 P2.

## Amendment — 2026-11-28 (Spec V4.3.3 conformance)

- A value rejects contents that cannot be sent safely: `ServiceRequest`
  rejects header names that are not tokens and values with control
  characters (header injection, CWE-113) and a timeout that is not
  positive; `ServiceEndpoint` rejects a host that is not a host name or
  an IP address, a port outside 1–65535 and a base path with a query, a
  fragment, spaces or control characters (ADR-008).
- `withHeaders()` replaces a header given in another case; `header()`
  on requests and responses looks a header up without regard to case.
- `ServiceResponse::json()` throws `ResponseException` (SC_6430) instead
  of an uncoded `JsonException`; `withMetadata()` lets interceptors
  report on the response.
- `CallResult` reports the attempts (from RetryInterceptor) and the
  trace ID (from TracingInterceptor), which the tarball declared and
  never filled; `fromCache` is removed, since no interceptor caches.
- `Backoff` is a new value: the delays of RetryInterceptor (ADR-009).
