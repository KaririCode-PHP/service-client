# ADR-003: Duck-Typed Bridges Over Hard Dependencies

**Status:** Accepted
**Date:** 2026-03-09

## Context

ServiceClient integrates with CircuitBreaker, RateLimiter, Observability, and Authenticator. Hard `require` dependencies would force installing all ecosystem packages.

## Decision

Integration bridges accept `object` and check for expected methods via `method_exists()`. This maintains zero hard dependencies beyond `kariricode/contract` while enabling full ecosystem integration.

## Alternatives Considered

- **Hard dependencies:** Forces installation of unused packages. Violates ARFA 1.3 P4 (protocol agnosticism extends to dependency agnosticism).
- **Interface-based contracts:** Requires `kariricode/contract` to define ServiceClient-specific interfaces, creating circular upgrade pressure.
- **Closure injection:** Used for Transports (gRPC, WebSocket). For ecosystem bridges, object duck-typing is more ergonomic — the developer passes the real component instance.

## Consequences

**Positive:** Zero deps, graceful degradation (bridges no-op if method missing), easy testing with anonymous classes.

**Negative:** No compile-time type checking on bridge targets. Mitigated by clear docblocks documenting expected method signatures.
