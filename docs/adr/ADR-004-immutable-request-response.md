# ADR-004: Immutable Request/Response Value Objects

**Status:** Accepted
**Date:** 2026-03-09

## Context

Interceptors modify requests (add headers, set timeout) and observe responses. Mutable objects create ordering bugs where one interceptor's modification is visible to others before `next()` is called.

## Decision

`ServiceRequest` and `ServiceResponse` are `final readonly class`. All modifications produce new instances via `with*()` methods. This enforces ARFA 1.3 P1 (Immutable State Transformation).

## Alternatives Considered

- **Mutable objects:** Simpler API but race conditions in concurrent interceptors and invisible side effects.
- **Builder pattern:** Too verbose for the common case of adding one header.

## Consequences

**Positive:** Thread-safe, no side effects, clear data flow through pipeline, ARFA P1 compliant.

**Negative:** Object allocation per transformation. Negligible for outbound calls (microseconds vs. network milliseconds).
