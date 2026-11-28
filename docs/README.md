# KaririCode\ServiceClient — Documentation

## Architecture

```
Application
    │
    ▼
ServiceClient ─── ServiceResolver ─── ServiceEndpoint
    │
    ├── InterceptorPipeline (global + per-service)
    │   ├── TracingInterceptor
    │   ├── AuthInterceptor
    │   ├── RetryInterceptor
    │   ├── CircuitBreakerInterceptor
    │   ├── RateLimitInterceptor
    │   ├── TimeoutInterceptor
    │   └── LoggingInterceptor
    │
    └── TransportRegistry
        ├── HttpTransport       (Unary)
        ├── GraphqlTransport    (Unary)
        ├── GrpcTransport       (Unary)
        ├── SseTransport        (Streaming)
        └── WebSocketTransport  (Bidirectional)
```

## ARFA 1.3 Compliance

| Principle | How |
|-----------|-----|
| P1 Immutable State | readonly VOs, immutable pipeline |
| P4 Protocol Agnostic | Single API, 5 transports |
| P5 Observability | Tracing, logging, metrics bridges |

## Documentation Index

| Document | Description |
|----------|------------|
| [ADR-001](adr/ADR-001-interceptor-pipeline.md) | Interceptor pipeline over decorator chain |
| [ADR-002](adr/ADR-002-protocol-enum.md) | Protocol enum over string discriminator |
| [ADR-003](adr/ADR-003-duck-typed-bridges.md) | Duck-typed bridges over hard dependencies |
| [ADR-004](adr/ADR-004-immutable-request-response.md) | Immutable request/response value objects |
| [SPEC-001](spec/SPEC-001-service-client.md) | Full component specification |
