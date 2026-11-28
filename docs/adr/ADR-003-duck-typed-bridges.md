# ADR-003: Duck-Typed Bridges Over Hard Dependencies

## Status

Superseded in part by ADR-007 — the circuit breaker and rate limiter
bridges are typed on kariricode/contract and AuthenticatorBridge is
gone; the observability bridge stays callback-based (see Amendment).

## Date

2026-03-09 — decided in the 4.0 tarball; recorded in this layout on
2026-11-28.

## Context

The client integrates with circuit breakers, rate limiters, tracers and
token issuers of the ecosystem. Requiring their packages would install
them all for every user of the client.

### Prior Art

- Optional integrations through `suggest` in Composer packages.
- Closure injection for transports (GrpcTransport, WebSocketTransport).

## Decision

As decided in 4.0: integration bridges accepted any `object` and checked
the expected methods with `method_exists()`, so no ecosystem package
beyond kariricode/contract was required.

## Consequences

### Positive

- No hard dependency on the integrated packages.

### Negative

- No type checking of the bridge targets. In practice the method names
  the bridges looked for did not match the packages: kariricode/circuit-
  breaker implements the contract's `execute()` but reports a rejection
  with `CallNotPermittedException`, which the bridge recognised by
  searching the message for "circuit" or "open"; kariricode/rate-limiter
  answers `attempt()` with a `RateLimitDecision`, not a boolean; and
  kariricode/authenticator validates tokens and issues none, so
  AuthenticatorBridge had nothing to bridge to. A bridge whose target
  lacked the method silently did nothing.

## Alternatives Considered

| Alternative | Why not (in 2026-03) |
|---|---|
| Hard dependencies | installs unused packages |
| Contract interfaces | thought to need interfaces specific to the client in kariricode/contract |
| Closures for every bridge | less ergonomic than passing the component itself |

## References

- ADR-007.
- Composer, "suggest".

## Amendment — 2026-11-28 (Spec V4.3.3 conformance)

kariricode/contract 2.11 defines `Resilience\CircuitBreaker` and
`Resilience\RateLimiter`, which the ecosystem's packages implement, so
the second alternative no longer needs anything new in the contract:
CircuitBreakerBridge and RateLimiterBridge are typed on them, and the
contract is a runtime dependency of interfaces only (ADR-007). The
contract defines no tracer, so ObservabilityBridge keeps its two
callbacks. AuthenticatorBridge is removed; its refresh on 401 is now
`AuthInterceptor::fromTokenSource()` over the package's own
`TokenSource` contract.
