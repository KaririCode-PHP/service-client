# KaririCode\ServiceClient

Protocol-agnostic service client with interceptor pipeline — the outbound mirror of `KaririCode\Router`.

## Why

Every PHP framework has an HTTP client. None has a protocol-agnostic service client. If your Router handles HTTP, gRPC, GraphQL, WebSocket, and SSE inbound with a single middleware chain, why should your outbound calls use five different libraries with five different retry, auth, and observability strategies?

`ServiceClient` is the answer: one interceptor pipeline for all outbound protocols.

## Installation

```bash
composer require kariricode/service-client
```

## Quick Start

```php
use KaririCode\ServiceClient\Core\{ServiceClient, ServiceClientFactory, MapServiceResolver, TransportRegistry};
use KaririCode\ServiceClient\Transport\HttpTransport;
use KaririCode\ServiceClient\Interceptor\{RetryInterceptor, AuthInterceptor, TracingInterceptor};
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\ValueObject\{ServiceEndpoint, ServiceRequest};

// 1. Register services
$resolver = new MapServiceResolver();
$resolver->register('payments', new ServiceEndpoint('api.stripe.com', 443, Protocol::Http));
$resolver->register('inventory', new ServiceEndpoint('grpc.internal', 50051, Protocol::Grpc, tls: false));

// 2. Register transports
$transports = new TransportRegistry();
$transports->registerTransport(new HttpTransport());

// 3. Build client with global interceptors
$client = (new ServiceClientFactory())
    ->withResolver($resolver)
    ->withTransports($transports)
    ->addGlobalInterceptor(TracingInterceptor::w3c())
    ->addGlobalInterceptor(RetryInterceptor::conservative())
    ->addGlobalInterceptor(AuthInterceptor::bearer('sk_live_...'))
    ->build();

// 4. Call services — protocol determined by endpoint
$result = $client->call(ServiceRequest::http('payments', 'POST', '/v1/charges', [
    'amount' => 2000,
    'currency' => 'usd',
]));

echo $result->response->statusCode; // 200
```

## Three Call Patterns

```php
// Unary — HTTP, gRPC, GraphQL
$result = $client->call(ServiceRequest::http('svc', 'GET', '/users'));
$result = $client->call(ServiceRequest::rpc('svc', 'GetUser', $payload));
$result = $client->call(ServiceRequest::graphql('svc', '{ users { id } }'));

// Server Streaming — SSE, gRPC server-stream
foreach ($client->stream(ServiceRequest::sse('svc', '/events')) as $event) {
    echo $event->body;
}

// Bidirectional — WebSocket, gRPC bidi
$channel = $client->connect(ServiceRequest::websocket('svc', '/ws'));
$channel->send(['type' => 'subscribe', 'topic' => 'orders']);
foreach ($channel->listen() as $message) {
    // ...
}
```

## Interceptors

Interceptors wrap every call transparently — the outbound equivalent of server-side middleware.

| Interceptor | Purpose |
|------------|---------|
| `RetryInterceptor` | Exponential backoff with jitter, idempotency-aware |
| `CircuitBreakerInterceptor` | Fail-fast after threshold failures |
| `AuthInterceptor` | Bearer, API key, Basic, or custom credentials |
| `TracingInterceptor` | W3C Trace Context propagation |
| `RateLimitInterceptor` | Client-side token bucket |
| `TimeoutInterceptor` | Default timeout injection |
| `LoggingInterceptor` | Call logging with duration |

## Ecosystem Bridges

| Bridge | Delegates to |
|--------|-------------|
| `CircuitBreakerBridge` | `KaririCode\CircuitBreaker` |
| `RateLimiterBridge` | `KaririCode\RateLimiter` |
| `ObservabilityBridge` | `KaririCode\Observability` |
| `AuthenticatorBridge` | `KaririCode\Authenticator` |

## Error Codes

| Code | Meaning |
|------|---------|
| 6001 | Service not found in resolver |
| 6002 | No transport for protocol |
| 6010 | Connection failed |
| 6011 | Timeout |
| 6020 | Transport error |
| 6030 | Serialization failed |
| 6040 | Circuit breaker open |
| 6050 | Retries exhausted |
| 6060 | Channel closed |
| 6090 | Invalid configuration |

## Architecture

```
Application
    │
    ▼
ServiceClient.call(request)
    │
    ├── ServiceResolver → ServiceEndpoint
    │
    ├── InterceptorPipeline (global + per-service)
    │   ├── TracingInterceptor   ─── W3C headers
    │   ├── AuthInterceptor      ─── Bearer/ApiKey/Basic
    │   ├── RetryInterceptor     ─── Exponential backoff
    │   ├── CircuitBreakerInterceptor
    │   └── LoggingInterceptor
    │
    └── TransportRegistry → Transport.send()
        ├── HttpTransport
        ├── GrpcTransport
        ├── GraphqlTransport
        ├── SseTransport (streaming)
        └── WebSocketTransport (bidirectional)
```

## Metrics

| Metric | Value |
|--------|-------|
| Source files | 36 |
| Test files | 14 |
| Source LoC | ~2,270 |
| Contracts | 8 |
| Transports | 5 |
| Interceptors | 7 |
| Bridges | 4 |
| Error codes | SC-6000–6099 |
| External deps | 0 (only kariricode/contract) |
| ARFA Level | 1 (Structural) |

## Documentation

| Document | Path |
|----------|------|
| ADR-001 | Interceptor pipeline over decorator chain |
| ADR-002 | Protocol enum over string discriminator |
| ADR-003 | Duck-typed bridges over hard dependencies |
| ADR-004 | Immutable request/response value objects |
| SPEC-001 | Full component specification |

## License

MIT © 2025-2026 Walmir Silva
