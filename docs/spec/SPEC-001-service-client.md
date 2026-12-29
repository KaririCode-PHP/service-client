# SPEC-001: KaririCode\ServiceClient

- **Version:** 6.0.0
- **Declared standards:** KaririCode Specification 4.11.1; ARFA 1.3 level 1 (Core); OWASP ASVS 5.0 level 2
- **Error code block:** SC 6400–6499 (ADR-006)

## 1. Purpose

A protocol-agnostic client for outbound service calls, the mirror of the
KaririCode router: the router resolves an inbound protocol to a handler;
the client resolves a service name to an endpoint, runs an interceptor
chain and sends the call through the transport of the endpoint's
protocol.

## 2. Architecture

```
src/
├── Contract/      9 interfaces (transports, channel, interceptors, resolver, credentials, token source)
├── Core/          ServiceClient, ServiceClientFactory, InterceptorPipeline, TransportRegistry,
│   │              MapServiceResolver, ServiceConfiguration
│   ├── Interceptor/ Retry, CircuitBreaker, Auth, Tracing, RateLimit, Timeout, Logging
│   └── Transport/ Http, Graphql, Grpc, Sse, WebSocket; HttpStream, HttpRequestTarget, HttpRequestBody, HttpResponseHead, HttpResponseBody and SseParser (internal)
├── Enum/          Protocol (pure)
├── Exception/     ScCode, the marker ServiceClientException, three catch groups and 17 final exceptions
├── Integration/   CircuitBreakerBridge, StreamCircuitBreakerBridge, RateLimiterBridge, ObservabilityBridge
└── ValueObject/   ServiceRequest, ServiceResponse, ServiceEndpoint, CallResult, Backoff
```

## 3. Contracts

| Contract | Pattern | Implementations |
|---|---|---|
| Transport | one request, one response | HttpTransport, GraphqlTransport, GrpcTransport |
| StreamingTransport | one request, N responses | SseTransport |
| BidirectionalTransport | a channel | WebSocketTransport |
| Channel | send, receive, listen, close | the application's (from the channel factory) |
| Interceptor | wraps a unary call | the seven interceptors, three bridges |
| StreamInterceptor | wraps a streaming call | the Auth, Tracing, Timeout and Logging interceptors, RateLimiterBridge, StreamCircuitBreakerBridge |
| ServiceResolver | name → endpoint | MapServiceResolver |
| CredentialProvider | endpoint → headers | the application's |
| TokenSource | audience → token, refresh | the application's |

Transports select themselves with `supports(Protocol)`; the registry
returns the first registered transport of the call pattern that supports
the endpoint's protocol.

## 4. Call Patterns

| Pattern | Method | Contract | Notes |
|---|---|---|---|
| Unary | `call()` → `CallResult` | Transport | attempts and trace ID from the response metadata |
| Server stream | `stream()` → `Generator<ServiceResponse>` | StreamingTransport | lazy: nothing is sent before the first iteration |
| Bidirectional | `connect()` → `Channel` | BidirectionalTransport | the unary interceptors see the opening as a 101; an interceptor that answers without opening fails the call (6410) |

Each call: the endpoint comes from the service's `ServiceConfiguration`,
else the resolver; the request receives `_endpoint` (the base URI),
`_host`, `_port` and `_tls` metadata and the service's default timeout
when it has none; the global interceptors run, then the service's.

## 5. Interceptor Pipeline

Execution is left to right: the first interceptor added is the outermost.
The pipeline is an immutable value; adding an interceptor returns a new
pipeline. Unary and stream interceptors are separate lists. ServiceClient
puts the pipeline of each configured service together once, when it is built.

## 6. Values

- `ServiceRequest`: header names are RFC 9110 tokens, values have no
  control character but tab; a timeout is positive and finite. `withHeaders()`
  replaces a name in any case; `header()` looks up without case.
- `ServiceEndpoint`: a host name or IP address, a port in 1–65535, a base
  path that is empty or starts with "/" and has no query, fragment,
  spaces or controls; `baseUri()` brackets IPv6 hosts and drops default
  ports.
- `ServiceResponse`: `json()` decodes a string body (depth 512) or throws
  ResponseException (6430); `withMetadata()` lets interceptors report.
- `Backoff`: `baseDelayMs × multiplier^(n−1)`, capped at `maxDelayMs`,
  less a random share of up to `jitter`.

## 7. Transports

| Transport | Behaviour |
|---|---|
| HttpTransport | HTTP/1.1 over PHP's stream sockets; JSON for non-string payloads, octet-stream for strings unless Content-Type is set; redirects returned; TLS verified; read timeout from the request or the default (30 s); bodies up to 16 MiB, and up to 256 KiB before the body, interim answers included (6422, ADR-015); an answer without a status, one that stops inside its headers or before the end they state, a malformed header line, or a body without a single end fails (6420, ADR-014); a read that times out fails (6411) |
| GraphqlTransport | POST of the envelope to `path` or /graphql; `data` as the body, `errors` in `graphql_errors`; the HTTP status kept; non-JSON HTTP errors passed through |
| GrpcTransport | invoker(target `host:port`, method, message, metadata) → `[message, status]`; status code mapped to HTTP (google.rpc.Code); a missing status fails (6420); the invoker receives neither the timeout nor the `tls` setting |
| SseTransport | Existing GET with Accept: text/event-stream; explicit POST in §7.1; non-2xx fails (6421), another content type fails (6420); a read that times out, inside a line too, fails (6411); a stream that stops before its `Content-Length` or last chunk fails after its events (6420, ADR-014); events per WHATWG HTML §9.2.6 with `event_type` and `last_event_id` |
| WebSocketTransport | channel factory(request) → Channel; anything else fails (6420) |

### 7.1 Bounded POST event streams (ADR-013)

Accepted on 2026-12-26; available since 6.0.0.

- **SC-POST-01:** `ServiceRequest::ssePost(service: ..., path: ..., payload: ...)`
  MUST select POST. `SseTransport` MUST refuse POST before network I/O unless
  the host sets a positive, finite `maxPostResponseBytes`. Other unsupported
  methods MUST fail with SC_6471 rather than silently send GET.
- **SC-POST-02:** The existing HttpStream and shared HTTP body policy MUST
  carry the supplied body and explicit Content-Type; string and JSON defaults,
  header/path checks, TLS verification, and no redirect behavior are retained.
- **SC-POST-03:** An opening MUST have a 2xx status and exactly one
  case-insensitive `text/event-stream` media type essence. Look-alikes, repeated
  singleton Content-Type, unquoted joined values and unterminated quoted
  parameters MUST be refused. A legal quoted comma is not a joined value.
- **SC-POST-04:** A POST MUST count raw response bytes including event framing
  and comments before parsing, detect at most one byte above the ceiling and
  refuse with SC_6422 without yielding an incomplete over-limit event.
  The host selects a practical ceiling; the byte ceiling is not a global PHP
  memory limit.
- **SC-POST-05:** Iteration MUST remain lazy, and the connection MUST close
  when the stream generator terminates or is released. No automatic redirect,
  reconnect or retry is introduced. Unary retry policy does not apply to a
  stream, and uncertain effects or charges remain uncertain.
- **SC-POST-06:** The established legitimate GET stream entry point retains
  its lifetime semantics. No end-to-end deadline, independent cancellation
  channel, provider terminal state, UTF-8, CR-only line interoperability, token
  limit, accounting or authorization claim follows from this transport.

The concrete compatibility, negative, byte-boundary and actual loopback
acceptance oracles are defined in [ADR-013](../adr/ADR-013-bounded-post-event-stream.md).
All applicable KaririCode gates remain mandatory before release.

## 8. Error Model

| Code | Class | Family | Meaning |
|---|---|---|---|
| 6401 | ServiceNotFoundException | Configuration | service not registered |
| 6402 | TransportNotFoundException | Configuration | no transport of the pattern supports the protocol |
| 6410 | ConnectionFailedException | Runtime | connection failed |
| 6411 | TimeoutException | Runtime | timeout |
| 6420 | TransportErrorException | Runtime | transport error |
| 6421 | StreamRejectedException | Runtime | stream rejected (status) |
| 6422 | ResponseTooLargeException | Runtime | response too large |
| 6423 | UpstreamErrorException | Runtime | a 5xx carried through a contract circuit breaker |
| 6430 | ResponseException | Runtime (ADR-011) | body not valid JSON |
| 6431 | PayloadNotEncodableException | Validation | payload JSON cannot encode |
| 6440 | CircuitOpenException | Runtime (CallNotPermittedException) | circuit open, with Retry-After |
| 6460 | ChannelClosedException | Runtime | channel closed |
| 6470 | InvalidHeaderException | Validation | invalid header |
| 6471 | InvalidMethodException | Validation | invalid method |
| 6472 | InvalidPathException | Validation | invalid path |
| 6490 | InvalidConfigurationException | Configuration | setting out of range |
| 6491 | InvalidEndpointException | Configuration | invalid endpoint |

Messages start with `[SC_<code>]` and carry no header value, payload,
body or URL, no rejected port, method or header name, and no message of
PHP's JSON or stream functions: those reasons are in the previous
exception. Each named constructor states one rule (ADR-012); a handler
reads the typed properties (`$service`, `$protocol`, `$pattern`,
`$component`, `$header`, `$seconds`, `$status`, `$limit`).
`invalidConfiguration()`, `invalidEndpoint()`, `connectionFailed()`,
`transportError()`, `invalidHeader()`, `invalidMethod()`,
`payloadNotEncodable()` and `notDecodable()` are removed in 6.0.0. Group interfaces remain catch-only; each concrete exception carries one code.

## 9. Resilience

- RetryInterceptor, by category (ADR-010): ResourceExhausted (429) and
  Runtime (503) for any request; a fault of the server (500, 502),
  DeadlineExceeded (504), ConnectionFailed and Timeout only for idempotent
  methods or an Idempotency-Key header; never a Conflict (409); Retry-After
  or the backoff between attempts (ADR-009).
- CircuitBreakerInterceptor: per service, opens at the threshold of
  consecutive failures (5xx, TransportException, ResponseException,
  exceptions from outside the package), rejects with the seconds left,
  admits one trial after the open duration; monotonic clock.
- RateLimitInterceptor: a token bucket per instance; waits for a token;
  monotonic clock.
- CircuitBreakerBridge, RateLimiterBridge: the contract's breaker and
  limiter (ADR-007). StreamCircuitBreakerBridge holds one permit of the
  breaker for the life of a stream.

## 10. ARFA 1.3 and specification controls

| Rule | How |
|---|---|
| P2 immutable values | the values and the pipeline are readonly; the client is immutable |
| P3 composition | interceptors and bridges compose around transports |
| P4 protocol-agnostic core | one API for five protocols |
| P5 coded failures, observability | ScCode, the exception families, tracing, logging and the observability bridge |
| E-003 pure enums | Protocol is pure; ScCode is backed because `getCode()` reads it |
| §13, §17, §29, §30, §32 | checked by the conformance suite and the gates (ADR-005) |

## 11. File Inventory

| Directory | Files |
|---|---|
| src/Contract | 9 |
| src/Core | 6 |
| src/Enum | 1 |
| src/Exception | 22 |
| src/Integration | 4 |
| src/Core/Interceptor | 7 |
| src/Core/Transport | 11 |
| src/ValueObject | 5 |
| tests/Unit | 30, of which 8 are doubles |
| tests/Integration | 7, with the servers they start in tests/Fixture |
| tests/Conformance | 7 |
