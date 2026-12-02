# KaririCode Service Client

[![CI](https://github.com/KaririCode-PHP/service-client/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/service-client/actions/workflows/ci.yml)
![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777BB4)
![ARFA 1.3 level 1](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)
![License MIT](https://img.shields.io/badge/license-MIT-green)

A protocol-agnostic client for outbound service calls, the mirror of the
KaririCode router: code names a service ("payments"), a resolver finds
where it lives, one interceptor pipeline adds retries, circuit breaking,
credentials, tracing and logging, and the endpoint's protocol picks the
transport — HTTP, GraphQL, gRPC, Server-Sent Events or WebSocket.
Part of the KaririCode Framework; Spec V4.3.3, ARFA 1.3 level 1.

## 1. Features

- Three call patterns: `call()` (unary), `stream()` (server streaming),
  `connect()` (a bidirectional channel).
- Transports: HTTP/1.1 over PHP streams (no ext-curl), GraphQL over HTTP,
  unary gRPC through an invoker you supply, Server-Sent Events read as
  the WHATWG standard says, WebSocket through a channel factory you
  supply.
- Interceptors: retry with backoff that repeats only what is safe to
  repeat, a per-service circuit breaker, credentials with token refresh,
  W3C Trace Context, a token-bucket rate limit, default timeouts, call
  logging.
- Bridges to the ecosystem's circuit breaker and rate limiter through
  `kariricode/contract`, and to any tracer through callbacks.
- Requests that cannot inject headers, redirects that never carry your
  credentials to another origin, error messages without URLs, coded
  exceptions (SC 6400–6499).

## 2. Installation

```bash
composer require kariricode/service-client
```

PHP 8.4 or later. Runtime dependencies: `kariricode/contract` (interfaces
only) and `kariricode/exception`.

## 3. Quick Start

```php
use KaririCode\ServiceClient\Core\{MapServiceResolver, ServiceClientFactory, ServiceConfiguration, TransportRegistry};
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Interceptor\{AuthInterceptor, RetryInterceptor, TimeoutInterceptor, TracingInterceptor};
use KaririCode\ServiceClient\Transport\{HttpTransport, SseTransport};
use KaririCode\ServiceClient\ValueObject\{ServiceEndpoint, ServiceRequest};

$transports = new TransportRegistry();
$transports->registerTransport(new HttpTransport());
$transports->registerStreamingTransport(new SseTransport());

$resolver = new MapServiceResolver();
$resolver->register('catalog', new ServiceEndpoint(host: 'catalog.internal', port: 443, protocol: Protocol::Http));

$client = ServiceClientFactory::create()
    ->withResolver($resolver)
    ->withTransports($transports)
    ->addGlobalInterceptor(new TracingInterceptor())
    ->addGlobalInterceptor(new TimeoutInterceptor(5.0))
    ->configureService('payments', new ServiceConfiguration(
        endpoint: new ServiceEndpoint(host: 'payments.internal', port: 8443, protocol: Protocol::Http),
        interceptors: [AuthInterceptor::bearer($paymentsToken), RetryInterceptor::conservative()],
        defaultTimeoutSeconds: 2.0,
    ))
    ->build();

$result = $client->call(
    ServiceRequest::http('payments', 'POST', '/v1/charges', ['amount' => 1999, 'currency' => 'BRL'])
        ->withHeaders(['Idempotency-Key' => $orderId]),
);

$result->response->statusCode; // 201
$result->response->json();      // the decoded body
$result->attemptCount;          // 1, or more after retries
$result->traceId;               // the trace TracingInterceptor propagated
```

Credentials belong to the service they authenticate: register
`AuthInterceptor` in that service's `ServiceConfiguration`, not as a
global interceptor, or every service receives them.

## 4. Call Patterns

```php
// Unary: HTTP, GraphQL, gRPC
$client->call(ServiceRequest::http('catalog', 'GET', '/products?page=2'));
$client->call(ServiceRequest::graphql('catalog', 'query($id: ID!) { product(id: $id) { name } }', ['id' => '42']));
$client->call(ServiceRequest::rpc('users', '/users.UserService/Get', $message));

// Server streaming: SSE (nothing is sent until you iterate)
foreach ($client->stream(ServiceRequest::sse('prices', '/stream')) as $event) {
    $board->update($event->metadata['event_type'], $event->body);
}

// Bidirectional: WebSocket
$channel = $client->connect(ServiceRequest::websocket('quotes', '/live'));
try {
    $channel->send(['subscribe' => 'BRL']);
    foreach ($channel->listen() as $message) {
        $board->update('quote', $message->body);
    }
} finally {
    $channel->close();
}
```

The endpoint's protocol picks the transport. 4xx and 5xx statuses are
responses, not exceptions; a 3xx is returned, never followed.

## 5. Interceptors

Global interceptors run first, in the order they were added, then the
service's; each wraps the rest of the chain.

| Interceptor | What it does |
|---|---|
| `RetryInterceptor` | Repeats 429 and 503 for any request, and 500, 502, 504, connection failures and timeouts only for idempotent methods or requests with an `Idempotency-Key` header; waits the `Backoff` delay or the server's Retry-After (ADR-009) |
| `CircuitBreakerInterceptor` | Opens a service's circuit after consecutive failures (5xx, transport and protocol failures), rejects calls with `CircuitOpenException` and its Retry-After, then admits one trial |
| `AuthInterceptor` | Bearer token, API key, Basic, a `CredentialProvider`, or a `TokenSource` refreshed once on a 401 |
| `TracingInterceptor` | Sends a W3C `traceparent` and reports the trace ID |
| `RateLimitInterceptor` | A token bucket in the process; waits for a token |
| `TimeoutInterceptor` | Gives requests without a timeout a default one |
| `LoggingInterceptor` | Logs service, method, protocol, status or error, and duration; never headers, bodies or URLs |

Retry delays come from a `Backoff` value: `baseDelayMs × multiplier^(n−1)`,
capped at `maxDelayMs`, less a random share of up to `jitter` of it.

```php
new RetryInterceptor(maxAttempts: 4, backoff: new Backoff(baseDelayMs: 100, maxDelayMs: 2_000, jitter: 1.0));
```

## 6. Transports

| Transport | Protocol | Notes |
|---|---|---|
| `HttpTransport` | Http | PHP streams; read timeout from the request or `defaultTimeoutSeconds`; bodies up to `maxResponseBytes` (16 MiB) |
| `GraphqlTransport` | GraphQL | POSTs the query envelope through an HTTP transport; `data` becomes the body, errors go to `graphql_errors` metadata, the HTTP status is kept |
| `GrpcTransport` | Grpc | Calls your invoker with the target (`host:port`), method, message and metadata; maps the gRPC status to HTTP |
| `SseTransport` | Sse | Fails on a status outside 2xx or a content type other than `text/event-stream`; events carry `event_type` and `last_event_id` |
| `WebSocketTransport` | WebSocket | Opens channels through your factory (Amp, Ratchet, Swoole) |

```php
$transports->registerTransport(new GraphqlTransport(new HttpTransport()));
$transports->registerTransport(new GrpcTransport(
    static fn(string $target, string $method, mixed $message, array $metadata): array
        => $stubs->for($target)->unary($method, $message, $metadata)->wait(),
));
```

## 7. Bridges

| Bridge | Takes | Behaviour |
|---|---|---|
| `CircuitBreakerBridge` | `KaririCode\Contract\Resilience\CircuitBreaker` (kariricode/circuit-breaker) | runs the call inside the breaker; a 5xx counts as a failure and is still returned; a rejection becomes `CircuitOpenException` |
| `RateLimiterBridge` | `KaririCode\Contract\Resilience\RateLimiter` (kariricode/rate-limiter) | a denied call is not sent: the caller gets a 429 with Retry-After |
| `ObservabilityBridge` | two callbacks | reports a span per call and the duration or error metrics |

## 8. Errors

Every exception implements `ServiceClientException` and carries an
`ScCode`; messages start with `[SC_<code>]` and never hold header
values, payloads, bodies or URLs.

| Class | Family | Codes |
|---|---|---|
| `ConfigurationException` | Configuration | 6401 service not found, 6402 transport not found, 6490 invalid configuration, 6491 invalid endpoint |
| `TransportException` | Runtime | 6410 connection failed, 6411 timeout, 6420 transport error, 6421 stream rejected, 6422 response too large, 6460 channel closed |
| `CircuitOpenException` | Runtime (`CallNotPermittedException`) | 6440 circuit open, with `retryAfterSeconds` |
| `ResponseException` | Protocol | 6430 response not decodable |
| `RequestException` | Validation | 6431 payload not encodable, 6470 invalid header, 6471 invalid method, 6472 invalid path |

`UpstreamErrorException` (6423) only travels inside `CircuitBreakerBridge`.

## 9. Security

Header names and values, methods and paths are validated, so input
cannot inject a header or a request line; redirects are not followed,
so credentials never reach another origin; TLS peers are verified;
secrets are `#[\SensitiveParameter]`. See [SECURITY.md](SECURITY.md) for
the threat model.

## 10. Architecture

```
ServiceClient::call(request)
  ├── ServiceConfiguration endpoint, or ServiceResolver → ServiceEndpoint
  ├── InterceptorPipeline: global interceptors, then the service's
  └── TransportRegistry → the transport of the endpoint's protocol
```

ADRs in [docs/adr](docs/adr), the component specification in
[docs/spec/SPEC-001-service-client.md](docs/spec/SPEC-001-service-client.md).

## 11. Quality

The gates of KaririCode Specification V4.3.3 §29.1 run through
KaririCode Devkit (`composer check`, `composer security`): PHPStan level
max, Psalm level 1, PER-CS 3.0, the complexity budgets, three suites
(unit, integration against PHP's built-in web server, conformance) and
mutation testing. The measured results are in
[docs/quality/QD-V433-COMPLIANCE.md](docs/quality/QD-V433-COMPLIANCE.md);
[CONTRIBUTING.md](CONTRIBUTING.md) explains how to run them.

```bash
composer install     # the runtime dependencies, from composer.lock
kcode init           # KaririCode Devkit 1.3.1: the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
```

## 12. License

MIT © Walmir Silva. See [LICENSE](LICENSE).
