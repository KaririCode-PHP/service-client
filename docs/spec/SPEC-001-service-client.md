# SPEC-001: KaririCode\ServiceClient V4.0

**ARFA Version:** 1.3
**Conformance Level:** 1 (Structural)
**Error Code Range:** SC-6000–6099

---

## 1. Purpose

Protocol-agnostic outbound service client. The mirror of KaririCode\Router: Router resolves inbound protocol → handler; ServiceClient resolves service name → transport → interceptor chain.

## 2. Architecture

```
ServiceClient
├── Contract/        8 interfaces
├── Core/            5 classes (Client, Factory, Pipeline, Registry, Resolver)
├── Enum/            2 pure enums
├── ValueObject/     4 readonly classes
├── Exception/       1 class, 10 semantic factories
├── Transport/       5 implementations
├── Interceptor/     7 implementations
└── Integration/     4 ecosystem bridges
```

## 3. Contracts

| Contract | Pattern | Used By |
|----------|---------|---------|
| Transport | Unary request/response | HTTP, gRPC, GraphQL |
| StreamingTransport | Server-stream (1:N) | SSE, gRPC server-stream |
| BidirectionalTransport | Persistent channel | WebSocket, gRPC bidi |
| Channel | Bidi I/O | WebSocket connection |
| Interceptor | Unary call wrapping | All 7 interceptors |
| StreamInterceptor | Stream call wrapping | Future stream interceptors |
| ServiceResolver | Name → endpoint | MapServiceResolver |
| CredentialProvider | Endpoint → auth headers | AuthInterceptor |

## 4. Call Patterns

| Pattern | Method | Transport Contract | Example |
|---------|--------|--------------------|---------|
| Unary | `call()` | Transport | HTTP POST, gRPC unary, GraphQL query |
| Server Stream | `stream()` | StreamingTransport | SSE, gRPC server-stream |
| Bidirectional | `connect()` | BidirectionalTransport | WebSocket, gRPC bidi |

## 5. Interceptor Pipeline

Execution: left-to-right (first added = outermost wrapper).

```
Request → Auth → Retry → CircuitBreaker → Tracing → Transport → Response
```

Global interceptors apply to all services. Per-service interceptors are appended after global ones.

Pipeline is immutable: `addInterceptor()` returns a new pipeline instance (P1 compliant).

## 6. Transport Implementations

| Transport | Protocol | Dependencies |
|-----------|----------|-------------|
| HttpTransport | Http, GraphQL | PHP streams (zero deps) |
| GraphqlTransport | GraphQL | Wraps any Transport |
| GrpcTransport | Grpc | Closure injection (ext-grpc optional) |
| SseTransport | Sse | PHP streams |
| WebSocketTransport | WebSocket | Closure injection |

## 7. Error Model

| Code | Factory | HTTP Equiv |
|------|---------|-----------|
| 6001 | serviceNotFound | 404 |
| 6002 | transportNotFound | 501 |
| 6010 | connectionFailed | 502 |
| 6011 | timeout | 504 |
| 6020 | transportError | 502 |
| 6030 | serializationFailed | 400 |
| 6040 | circuitOpen | 503 |
| 6050 | exhaustedRetries | 503 |
| 6060 | channelClosed | 410 |
| 6090 | invalidConfiguration | 500 |

## 8. Ecosystem Integration

| Bridge | KaririCode Package | Duck-typed Method |
|--------|-------------------|-------------------|
| CircuitBreakerBridge | circuit-breaker ^4.0 | execute(callable): mixed |
| RateLimiterBridge | rate-limiter ^4.0 | attempt(string): bool |
| ObservabilityBridge | observability ^4.0 | Closure-based spans + metrics |
| AuthenticatorBridge | authenticator ^4.1 | issueToken(string): string |

## 9. ARFA 1.3 Conformance

| Principle | Compliance |
|-----------|-----------|
| P1: Immutable State | ServiceRequest, ServiceResponse, CallResult are readonly. Pipeline is immutable. |
| P4: Protocol Agnostic | Single API for HTTP, gRPC, GraphQL, WebSocket, SSE |
| P5: Observability | TracingInterceptor (W3C), LoggingInterceptor, ObservabilityBridge |

## 10. Errata Compliance

| Errata | Status |
|--------|--------|
| E-001: No jsonSerialize | ✅ Zero occurrences |
| E-002: No property hooks on readonly | ✅ N/A |
| E-003: Backed enums justified | ✅ All enums are pure |
| E-005: No padding docs | ✅ Docs are substance-only |

## 11. File Inventory

| Directory | Files | LoC |
|-----------|-------|-----|
| src/Contract | 8 | ~160 |
| src/Core | 5 | ~350 |
| src/Enum | 1 | ~20 |
| src/ValueObject | 4 | ~260 |
| src/Exception | 1 | ~90 |
| src/Transport | 5 | ~340 |
| src/Interceptor | 7 | ~430 |
| src/Integration | 4 | ~180 |
| tests/Unit | 14 | ~1,020 |
| **Total** | **61** | **~3,290** |
