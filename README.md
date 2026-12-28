# KaririCode Service Client

[![CI](https://github.com/KaririCode-PHP/service-client/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/service-client/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/service-client)](https://packagist.org/packages/kariricode/service-client)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Outbound service calls over HTTP, GraphQL, gRPC, SSE and WebSocket, through an interceptor pipeline.

A protocol-agnostic client for outbound service calls, the mirror of the
KaririCode router: code names a service ("payments"), a resolver finds
where it lives, one interceptor pipeline adds retries, circuit breaking,
credentials, tracing and logging, and the endpoint's protocol picks the
transport — HTTP, GraphQL, gRPC, Server-Sent Events or WebSocket.

This document describes the 6.0.0 release target, which is not yet admitted.
At candidate review the latest published tag is
[5.1.1](https://github.com/KaririCode-PHP/service-client/releases/tag/v5.1.1).
The 6.x target's availability and conformance depend on admission and its
verified signed release; see the [current evidence](docs/quality/STRICT-EXCEPTION-6-TARGET.md).

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Call patterns](#call-patterns)
- [Interceptors](#interceptors)
- [Transports](#transports)
- [Bridges](#bridges)
- [Limits](#limits)
- [Architecture](#architecture)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Features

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

## Requirements

PHP 8.4 or later. Runtime dependencies: `kariricode/contract` (interfaces
only) and `kariricode/exception` (compatible with versions 2.x and 3.x;
the committed lock retains the tested lowest dependency lane).

## Installation

```bash
composer require kariricode/service-client
```

This command selects the available published package, not an unadmitted
candidate. For development against the 6.0.0 candidate, use its reviewed
source checkout and locked dependencies.

## Usage

With Composer's autoloader loaded, this first example uses a deterministic
transport to make a real call through the client without requiring network
access, credentials or any additional package.

```php
use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Core\{ServiceClientFactory, ServiceConfiguration, TransportRegistry};
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\ValueObject\{ServiceEndpoint, ServiceRequest, ServiceResponse};

$transport = new class implements Transport {
    public function supports(Protocol $protocol): bool
    {
        return $protocol === Protocol::Http;
    }

    public function send(ServiceRequest $request): ServiceResponse
    {
        return new ServiceResponse(200, 'available');
    }
};

$transports = new TransportRegistry();
$transports->registerTransport($transport);
$client = ServiceClientFactory::create()
    ->withTransports($transports)
    ->configureService('catalog', new ServiceConfiguration(
        new ServiceEndpoint('catalog.example', 443, Protocol::Http),
    ))
    ->build();

$result = $client->call(ServiceRequest::http('catalog', 'GET', '/items'));
assert($result->response->statusCode === 200);
assert($result->response->body === 'available');
assert($result->attemptCount === 1);
```

The following sketch shows the corresponding composition with real services.
Provide the service endpoints, credentials and idempotency key in your
application's trusted configuration.

```php
// illustrative — calls the payments and catalog services over the network
use KaririCode\ServiceClient\Core\{MapServiceResolver, ServiceClientFactory, ServiceConfiguration, TransportRegistry};
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Core\Interceptor\{AuthInterceptor, RetryInterceptor, TimeoutInterceptor, TracingInterceptor};
use KaririCode\ServiceClient\Core\Transport\{HttpTransport, SseTransport};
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

## Call patterns

```php
// illustrative — needs a client wired to live services, as above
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

## Interceptors

Global interceptors run first, in the order they were added, then the
service's; each wraps the rest of the chain.

| Interceptor | What it does |
|---|---|
| `RetryInterceptor` | Decides by category (ADR-010): repeats ResourceExhausted (429) and Runtime (503) for any request, and a fault of the server (500, 502), DeadlineExceeded (504), connection failures and timeouts only for idempotent methods or requests with an `Idempotency-Key` header; never a Conflict (409); waits the `Backoff` delay or the server's Retry-After (ADR-009) |
| `CircuitBreakerInterceptor` | Opens a service's circuit after consecutive failures (5xx, transport and protocol failures), rejects calls with `CircuitOpenException` and its Retry-After, then admits one trial |
| `AuthInterceptor` | Bearer token, API key, Basic, a `CredentialProvider`, or a `TokenSource` refreshed once on a 401 |
| `TracingInterceptor` | Sends a W3C `traceparent` and reports the trace ID |
| `RateLimitInterceptor` | A token bucket in the process; waits for a token |
| `TimeoutInterceptor` | Gives requests without a timeout a default one |
| `LoggingInterceptor` | Logs service, method, protocol, status or stable error token, and duration; never exception messages, headers, bodies or URLs |

Retry delays come from a `Backoff` value: `baseDelayMs × multiplier^(n−1)`,
capped at `maxDelayMs`, less a random share of up to `jitter` of it.
Multiplier and jitter must be finite; an overflowing exponential saturates
at the integer cap without wrapping. Configure practical retry intervals
for the native microsecond sleep, or supply the existing sleep callback for
a different waiting strategy.

```php
// illustrative — an interceptor to pass to configureService()
new RetryInterceptor(maxAttempts: 4, backoff: new Backoff(baseDelayMs: 100, maxDelayMs: 2_000, jitter: 1.0));
```

## Transports

| Transport | Protocol | Notes |
|---|---|---|
| `HttpTransport` | Http | PHP streams; read timeout from the request or `defaultTimeoutSeconds`; bodies up to `maxResponseBytes` (16 MiB) |
| `GraphqlTransport` | GraphQL | POSTs the query envelope through an HTTP transport; `data` becomes the body, errors go to `graphql_errors` metadata, the HTTP status is kept |
| `GrpcTransport` | Grpc | Calls your invoker with the target (`host:port`), method, message and metadata; maps the gRPC status to HTTP |
| `SseTransport` | Sse | Fails on a status outside 2xx or a content type other than `text/event-stream`; events carry `event_type` and `last_event_id` |
| `WebSocketTransport` | WebSocket | Opens channels through your factory (Amp, Ratchet, Swoole) |

The owner-approved 6.0.0 target includes [ADR-013](docs/adr/ADR-013-bounded-post-event-stream.md):
an explicit `ServiceRequest::ssePost()` requires a transport instantiated with
a host-selected positive `maxPostResponseBytes`. The POST opening reuses the
HTTP body and header policy. The byte limit covers framing and comments; the
existing GET entry point retains its lifetime semantics. The target is release-bound: the
verified signed tag and admitted revision establish availability. Neither
provider-level cancellation nor an end-to-end deadline is guaranteed. The stream does not automatically reopen or retry.


```php
// illustrative — needs your gRPC stubs
$transports->registerTransport(new GraphqlTransport(new HttpTransport()));
$transports->registerTransport(new GrpcTransport(
    static fn(string $target, string $method, mixed $message, array $metadata): array
        => $stubs->for($target)->unary($method, $message, $metadata)->wait(),
));
```

## Bridges

| Bridge | Takes | Behaviour |
|---|---|---|
| `CircuitBreakerBridge` | `KaririCode\Contract\Resilience\CircuitBreaker` (kariricode/circuit-breaker) | runs the call inside the breaker; a 5xx counts as a failure and is still returned; a rejection becomes `CircuitOpenException` |
| `RateLimiterBridge` | `KaririCode\Contract\Resilience\RateLimiter` (kariricode/rate-limiter) | a denied call is not sent: the caller gets a 429 with Retry-After |
| `ObservabilityBridge` | two callbacks | reports a span per call and the duration or error metrics |

## Limits

- The finite read timeout bounds silence, not total request duration.
  POST SSE requires an explicit raw-byte ceiling, while legacy GET SSE
  retains its lifetime semantics. End-to-end deadlines and independent
  cancellation require caller-side supervision; a stream is never
  automatically reopened or retried ([ADR-013](docs/adr/ADR-013-bounded-post-event-stream.md)
  and [POST stream admission boundaries](docs/quality/POST-STREAM-ADMISSION.md)).
- Retries decide by category: ResourceExhausted (429) and Runtime (503) are repeated for any request, a fault of the server (500, 502), DeadlineExceeded (504) and connection failures only for idempotent methods or requests with an Idempotency-Key; anything else fails at once ([ADR-009](docs/adr/ADR-009-retry-only-what-is-safe-to-repeat.md), [ADR-010](docs/adr/ADR-010-retry-by-category.md)).
- Tracing sends `traceparent` only: `tracestate` is not propagated ([ADR-007](docs/adr/ADR-007-resilience-and-auth-on-contracts.md)).
- No interceptor caches responses ([ADR-004](docs/adr/ADR-004-immutable-request-response.md)).
- A call the rate limiter denies is not sent and does not wait: the caller gets a 429 at once ([ADR-007](docs/adr/ADR-007-resilience-and-auth-on-contracts.md)).

## Architecture

```
ServiceClient::call(request)
  ├── ServiceConfiguration endpoint, or ServiceResolver → ServiceEndpoint
  ├── InterceptorPipeline: global interceptors, then the service's
  └── TransportRegistry → the transport of the endpoint's protocol
```

ADRs in [docs/adr](docs/adr), the component specification in
[docs/spec/SPEC-001-service-client.md](docs/spec/SPEC-001-service-client.md).

## Errors

Every exception implements `ServiceClientException` and carries an
`ScCode`; messages start with `[SC_<code>]` and never hold header
values, payloads, bodies, URLs or a rejected value; the reasons PHP's
JSON functions and stream wrapper give are in the previous exception.
Each named constructor states one rule and sets typed data that a
handler reads instead of the message: `$service`, `$component`,
`$header`, `$seconds`, `$status`, `$limit`… (ADR-012).

| Catch group | Concrete classes | Family |
|---|---|---|
| `ConfigurationException` (marker) | `ServiceNotFoundException` (6401), `TransportNotFoundException` (6402), `InvalidConfigurationException` (6490), `InvalidEndpointException` (6491) | Configuration |
| `TransportException` (marker) | `ConnectionFailedException` (6410), `TimeoutException` (6411), `TransportErrorException` (6420), `StreamRejectedException` (6421), `ResponseTooLargeException` (6422), `ChannelClosedException` (6460) | Runtime |
| `CircuitOpenException` | `CircuitOpenException` (6440) | Runtime (`CallNotPermittedException`) |
| `ResponseException` | `ResponseException` (6430) | Runtime |
| `RequestException` (marker) | `PayloadNotEncodableException` (6431), `InvalidHeaderException` (6470), `InvalidMethodException` (6471), `InvalidPathException` (6472) | Validation |

The group names retain their catch behavior but no longer construct failures.
Use the code-specific class for its typed properties and named constructors.
The former Protocol classification of malformed responses is removed.
See the [strict exception migration](docs/quality/STRICT-EXCEPTION-6-TARGET.md).

`UpstreamErrorException` (6423) only travels inside `CircuitBreakerBridge`.

## Conformance

The current 6.0.0 release candidate retains the historical declarations in
`composer.json` (`extra.kariricode`). It is reviewed against KaririCode
Specification 4.10.3 with the signed DevKit 1.14.1; this does not elevate the
declared conformance or establish admission. The current candidate's evidence
and outstanding admission obligations are in the [strict 6.0.0 quality record](docs/quality/STRICT-EXCEPTION-6-TARGET.md).
[QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md) records the historical
5.1.0 measurement, not the current candidate. Earlier records remain in
[docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | SC 6400–6499 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 6.0.0 candidate contains 59 public types tagged `@api`,
three implementation types tagged `@internal`, and no `@experimental` types
(counted from the tier docblocks under `src/`). This major version removes
the deprecated construction APIs and changes the malformed-response failure
family; see the [migration and typed replacements](docs/quality/STRICT-EXCEPTION-6-TARGET.md).
These are breaking changes from 5.x. Once the 6.0.0 release is admitted,
the `@api` surface is covered by the 6.x compatibility promise: no removal
or rename of a public type, method, property, constant or enum case, and no
signature change that breaks a caller (KaririCode Specification §32.3).
Internal types are not supported consumer APIs and may change in any release.
Message texts, performance and cache or serialized formats are not part of
the promise.

## Development

The candidate gates of KaririCode Specification 4.10.3 §29.1 run through
KaririCode Devkit (`composer check`, `composer security`): PHPStan level
max, Psalm level 1, PER-CS 3.0, the complexity budgets, three suites
(unit, integration against PHP's built-in web server, conformance) and
mutation testing; CI also runs `kcode spec:check`, `kcode perf:audit` and
`kcode docs:examples:run`; `composer perf-cachegrind` counts the
instructions of a call where Valgrind is installed. The measured results
are in the [strict 6.0.0 quality record](docs/quality/STRICT-EXCEPTION-6-TARGET.md);
[CONTRIBUTING.md](CONTRIBUTING.md) explains how to run them.

```bash
composer install     # the runtime dependencies, from composer.lock
kcode init           # KaririCode DevKit 1.14.1: the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer perf-cachegrind  # the instructions of a call through the interceptors (ADR-012)
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
```

## Documentation

Every public API type includes a runnable source example. Examples using the
repository test doubles or the local HTTP fixture are intended to run from a
source checkout with development autoloading enabled; applications supply their
own dependencies at the corresponding interfaces. Run `kcode docs:examples:run`
from the checkout to verify all examples without external services.

- [SPEC-001: KaririCode\ServiceClient](docs/spec/SPEC-001-service-client.md)
- [Architecture decision records](docs/adr)
- [Current 6.0.0 candidate quality and migration record](docs/quality/STRICT-EXCEPTION-6-TARGET.md)
- [Predecessor 5.2.0 candidate quality record](docs/quality/QD-V4103-CANDIDATE.md)
- [POST stream admission boundaries](docs/quality/POST-STREAM-ADMISSION.md)
- [QD-V480-COMPLIANCE: kariricode/service-client](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/service-client](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/service-client 4.0.1](docs/quality/QD-V433-COMPLIANCE.md)
- [KaririCode\ServiceClient — Documentation](docs/README.md)

## Security

Header names and values, methods and paths are validated, so input
cannot inject a header or a request line; redirects are not followed,
so credentials never reach another origin; TLS peers are verified;
secrets are `#[\SensitiveParameter]`. See [SECURITY.md](SECURITY.md) for
the threat model.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/service-client/issues); pull
requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework

### Opt-in stream controls

Register policies with `addGlobalStreamInterceptor()` in this order.
The unary pipeline stays separate. Use a dedicated client per trusted
credential audience and breaker scope.

```php
use KaririCode\ServiceClient\Core\ServiceClientFactory;

// The application supplies these dependencies at its composition root.
$configure = static fn(
    ServiceClientFactory $factory,
    Closure $log,
    \KaririCode\Contract\Resilience\RateLimiter $limiter,
    \KaririCode\ServiceClient\Contract\TokenSource $source,
    string $audience,
    \KaririCode\Contract\Resilience\ManualCircuitBreaker $breaker,
) => $factory
    ->addGlobalStreamInterceptor(new \KaririCode\ServiceClient\Core\Interceptor\LoggingInterceptor($log))
    ->addGlobalStreamInterceptor(new \KaririCode\ServiceClient\Integration\RateLimiterBridge($limiter))
    ->addGlobalStreamInterceptor(\KaririCode\ServiceClient\Core\Interceptor\AuthInterceptor::fromTokenSource($source, $audience))
    ->addGlobalStreamInterceptor(new \KaririCode\ServiceClient\Core\Interceptor\TimeoutInterceptor(5.0))
    ->addGlobalStreamInterceptor(\KaririCode\ServiceClient\Core\Interceptor\TracingInterceptor::w3c())
    ->addGlobalStreamInterceptor(new \KaririCode\ServiceClient\Integration\StreamCircuitBreakerBridge($breaker))
    ->build();
```

Admission runs on first iteration. A local refusal yields one 429 response
with Retry-After and rate_limited metadata. Check status before parsing data.
Credentials are resolved once. No refresh or replay occurs on 401.
The timeout fills a missing idle timeout, preserving explicit values.
Each event carries the stream trace ID. Logging records service, lifecycle
outcome and elapsed time only. Completed means normal generator exhaustion,
including a locally generated response. It does not certify provider success.

Place the breaker immediately around a transport such as SSE that throws
on opening failure. It holds one permit through iteration and reports
exceptions to the breaker. To cancel locally, drop all generator references
in a finally block. Breaking a loop alone may leave the stream open.
An abandoned active generator reports ChannelClosed to the breaker.
Configure its failure classifier accordingly. No independent interruption
of a blocked read, remote cancellation or billing outcome is guaranteed.
