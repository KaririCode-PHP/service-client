# ADR-001: Interceptor Pipeline Over Decorator Chain

**Status:** Accepted
**Date:** 2026-03-09

## Context

Outbound service calls need cross-cutting concerns: retry, auth, circuit breaking, tracing, rate limiting. Two patterns exist: decorator wrapping (Symfony HttpClient) and interceptor pipeline (gRPC ecosystem).

Symfony uses `new RetryableHttpClient(new CircuitBreakerClient(new LoggingClient($base)))` — nested constructors that couple order to instantiation. gRPC uses `ChainUnaryInterceptor(retry, auth, tracing)` — a flat list where each interceptor calls `next()`.

## Decision

Use an interceptor pipeline with `intercept(request, next)` semantics. Each interceptor receives the request and a callable to invoke the next interceptor. The pipeline is immutable — adding an interceptor returns a new pipeline.

## Alternatives Considered

- **Decorator chain (Symfony):** Coupling of order to construction. Adding an interceptor requires rewrapping. No per-service customization without separate client instances.
- **Event-based (PSR-14):** No control over execution order. Cannot short-circuit. Response modification requires awkward event mutation.
- **Middleware stack (PSR-15):** Server-side pattern. Semantically wrong for outbound — confuses request/response direction.

## Consequences

**Positive:** Flat configuration, immutable pipeline, per-service interceptor chains, protocol-agnostic (same chain for HTTP and gRPC).

**Negative:** One more abstraction layer. Developers familiar with Guzzle middleware need to learn the interceptor contract.
