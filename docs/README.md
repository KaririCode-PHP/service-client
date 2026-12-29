# KaririCode\ServiceClient — Documentation

The index of the architecture decisions, the specification and the quality
records of kariricode/service-client.

## Architecture

```text
Application
    │
    ▼
ServiceClient ─── ServiceConfiguration or ServiceResolver ─── ServiceEndpoint
    │
    ├── InterceptorPipeline (global, then per service)
    │   ├── TracingInterceptor        W3C traceparent
    │   ├── AuthInterceptor           per-service credentials, token refresh on 401
    │   ├── RetryInterceptor          only what is safe to repeat
    │   ├── CircuitBreakerInterceptor / CircuitBreakerBridge
    │   ├── RateLimitInterceptor / RateLimiterBridge
    │   ├── TimeoutInterceptor
    │   └── LoggingInterceptor / ObservabilityBridge
    │
    └── TransportRegistry (by the endpoint's Protocol)
        ├── HttpTransport       unary
        ├── GraphqlTransport    unary
        ├── GrpcTransport       unary
        ├── SseTransport        streaming
        └── WebSocketTransport  bidirectional
```

## Index

| Document | Subject |
|---|---|
| [ADR-001](adr/ADR-001-interceptor-pipeline.md) | Interceptor pipeline over a decorator chain |
| [ADR-002](adr/ADR-002-protocol-enum.md) | Protocol enum over a string discriminator |
| [ADR-003](adr/ADR-003-duck-typed-bridges.md) | Duck-typed bridges (superseded in part by ADR-007) |
| [ADR-004](adr/ADR-004-immutable-request-response.md) | Immutable request and response values |
| [ADR-005](adr/ADR-005-toolchain-through-kcode.md) | Quality gates through KaririCode Devkit |
| [ADR-006](adr/ADR-006-error-codes-and-exception-families.md) | Error codes SC 6400–6499 on the exception families |
| [ADR-007](adr/ADR-007-resilience-and-auth-on-contracts.md) | Resilience and credentials on contracts |
| [ADR-008](adr/ADR-008-http-transport-hardening.md) | HTTP transports that keep requests and secrets where they belong |
| [ADR-009](adr/ADR-009-retry-only-what-is-safe-to-repeat.md) | Retry only what is safe to repeat |
| [ADR-010](adr/ADR-010-retry-by-category.md) | Retry by category |
| [ADR-011](adr/ADR-011-a-malformed-response-is-a-fault-of-the-server.md) | A malformed response is a fault of the server |
| [ADR-012](adr/ADR-012-specification-4.8.1-failures-and-a-call-lane.md) | Specification 4.8.1: one rule per named constructor, typed failure data, a call lane |
| [ADR-013](adr/ADR-013-bounded-post-event-stream.md) | Bounded explicit POST event streams |
| [ADR-014](adr/ADR-014-a-body-ends-where-its-headers-say.md) | An answer ends where its headers say (amended by ADR-015) |
| [ADR-015](adr/ADR-015-the-headers-of-an-answer-have-a-limit.md) | The headers of an answer have a limit |
| [SPEC-001](spec/SPEC-001-service-client.md) | Component specification |
| [QD-V4111-COMPLIANCE](quality/QD-V4111-COMPLIANCE.md) | Gate results of 6.1.0 against Specification 4.11.1 |
| [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md) | Gate results of 6.0.0 against Specification 4.11.0 |
| [QD-V480-COMPLIANCE](quality/QD-V480-COMPLIANCE.md) | Measured gate results of 5.1.0 against Specification 4.8.1 |
| [QD-V460-COMPLIANCE](quality/QD-V460-COMPLIANCE.md) | Measured gate results of 5.0.0 against Specification 4.6 |
| [QD-V4103-CANDIDATE](quality/QD-V4103-CANDIDATE.md) | Measured evidence of the stream features first planned as 5.2.0 |
| [POST stream admission](quality/POST-STREAM-ADMISSION.md) | How the POST event stream was verified |
| [Migration to 6.0.0](quality/STRICT-EXCEPTION-6-TARGET.md) | What replaces each 5.x exception constructor, what 6.0.0 refuses, and how the change was verified |
| [Call lane recalibration](quality/CALL-LANE-RECALIBRATION.md) | Reference measurement behind the instruction-count gate |
| [QD-V433-COMPLIANCE](quality/QD-V433-COMPLIANCE.md) | Quality record against Spec V4.3.3 |
