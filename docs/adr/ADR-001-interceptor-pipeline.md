# ADR-001: Interceptor Pipeline Over Decorator Chain

## Status

Accepted — V4.0.1 (decided in the 4.0 line; the pipeline became an
immutable value and the client took its configurations at construction
in the conformance pass, see Amendment)

## Date

2026-03-09 — decided in the 4.0 tarball; recorded in this layout on
2026-11-28.

## Context

Outbound service calls need cross-cutting concerns: retry, auth, circuit
breaking, tracing, rate limiting, logging. Two patterns exist: decorator
wrapping, as in Symfony HttpClient, and an interceptor pipeline, as in
gRPC.

Symfony composes `new RetryableHttpClient(new LoggingHttpClient($base))`:
nested constructors tie the order of the concerns to the order of
construction, and each service with other concerns needs its own client.
gRPC chains `ChainUnaryInterceptor(retry, auth, tracing)`: a flat list in
which each interceptor calls `next()`.

### Prior Art

- gRPC client interceptors (`UnaryClientInterceptor`, `ChainUnaryInterceptor`).
- Guzzle's handler stack and Symfony HttpClient's decorators.
- The router's server-side middleware, which this client mirrors.

## Decision

Concerns are interceptors with `intercept(request, next)` semantics: each
receives the request and a callable that runs the rest of the chain, and
may change the request, change the response, call `next` again (a retry)
or not at all (a short circuit). `InterceptorPipeline` holds the
interceptors in the order they run; adding one returns a new pipeline.
The client runs the global interceptors, then the service's, around the
transport; stream interceptors wrap streaming calls the same way.

## Consequences

### Positive

- Flat configuration, per-service chains, one chain for every protocol.
- The pipeline is an immutable value shared by every call of a worker.

### Negative

- One more abstraction: developers who know Guzzle middleware learn the
  interceptor contract.
- An interceptor that calls `next` twice sends the request twice; the
  contract says so, and RetryInterceptor decides when that is safe
  (ADR-009).

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Decorator chain (Symfony) | order tied to construction; a client per combination of concerns |
| Events (PSR-14) | no control over order, no short circuit, responses changed by mutating events |
| PSR-15 middleware | a server-side contract: the request and response directions are reversed |

## References

- gRPC, "Interceptors": https://grpc.io/docs/guides/interceptors/
- Gamma et al., Design Patterns, "Chain of Responsibility".
- ARFA 1.3 P3 (composition).

## Amendment — 2026-11-28 (Spec V4.3.3 conformance)

- `InterceptorPipeline` is a `final readonly class`: the tarball cloned
  it and assigned the clone's arrays; it now builds a new instance from
  the interceptors it holds.
- `ServiceClient` takes the per-service configurations in its
  constructor and is immutable. The tarball's `configure()` changed a
  live client and documented that doing so after the first call was
  undefined in long-running workers; the factory now passes the
  configurations, and nothing can change them afterwards.
- `ServiceClientFactory::create()` starts the fluent builder.
