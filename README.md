# KaririCode Service Client

[![CI](https://github.com/KaririCode-PHP/service-client/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/service-client/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/service-client)](https://packagist.org/packages/kariricode/service-client)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.1)

Outbound service calls over HTTP, GraphQL, gRPC, SSE and WebSocket, through an interceptor pipeline.

An application that calls other services needs more than a request function:
timeouts, retries that do not charge a card twice, credentials that reach only
their own service, and one place to log and trace every call. This library
gives the calls to all your services one client with those policies. Use it to
call a payment API safely, read a live event feed such as prices or model
output, query a GraphQL catalog, or connect microservices by name.

It needs no framework, no server of its own and no ext-curl: HTTP, GraphQL and
Server-Sent Events work with PHP alone. For gRPC and WebSocket you plug in the
client library you already use.

## Contents

- [Overview](#overview)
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

## Overview

Your code names a service ("payments") and describes a request. A configuration
or a resolver says where the service lives, a chain of interceptors applies the
policies, and the endpoint's protocol picks the transport. The calling code
stays the same when a service moves or its policies change.

| You want to | Use | See |
|---|---|---|
| retry a charge without charging twice | the retry policy, with an `Idempotency-Key` that the payment service honours | [Interceptors](#interceptors), [Limits](#limits) |
| stop calling a service that keeps failing | a circuit breaker, per process or shared | [Interceptors](#interceptors), [Bridges](#bridges) |
| renew an access token when the service answers 401 | a token source | [Interceptors](#interceptors) |
| read live prices or a streamed model answer | `stream()` over Server-Sent Events | [Call patterns](#call-patterns) |
| query GraphQL and keep its partial errors | the GraphQL transport | [Transports](#transports) |
| follow one request across services | W3C trace headers | [Interceptors](#interceptors) |
| respect a partner's quota from every worker | the rate limiter bridge | [Bridges](#bridges) |
| test code that calls a service, without a network | your own `Transport` | [Usage](#usage) |

**Boundaries.** The application supplies the endpoints, the credentials, the
idempotency keys and the business meaning of each status. It also supplies the
gRPC stubs and the WebSocket client. Incoming requests are the work of
[`kariricode/http`](https://github.com/KaririCode-PHP/http) and
[`kariricode/router`](https://github.com/KaririCode-PHP/router). Limits and
circuits shared between workers come from
[`kariricode/rate-limiter`](https://github.com/KaririCode-PHP/rate-limiter) and
[`kariricode/circuit-breaker`](https://github.com/KaririCode-PHP/circuit-breaker).

## Features

**Call patterns and protocols**

| Protocol | Pattern | Works with |
|---|---|---|
| HTTP/1.1 | request and response | PHP streams, no extra package |
| GraphQL | request and response | the HTTP transport |
| Server-Sent Events | server stream, by GET or by POST with a byte limit | PHP streams, no extra package |
| gRPC | request and response | a function that calls your gRPC stubs |
| WebSocket | two-way channel | a function that opens your WebSocket client |

Another protocol library implements `Transport`, `StreamingTransport` or
`BidirectionalTransport`. Details: [Call patterns](#call-patterns) and
[Transports](#transports).

**Policies around a call**

- **Retry.** Exponential waits with jitter, or the server's `Retry-After`. After
  a timeout, a failed connection or a 500, 502 or 504, a request is repeated only
  when its method is idempotent or it carries an `Idempotency-Key`. A 429 or a 503
  repeats any request, a POST included ([Limits](#limits)).
  [ADR-009](docs/adr/ADR-009-retry-only-what-is-safe-to-repeat.md)
- **Circuit breaker.** Kept per service in the process, or shared between
  workers through a bridge. [Bridges](#bridges)
- **Rate limit.** A local token bucket waits for its turn; the shared limiter
  answers 429 at once. [Interceptors](#interceptors), [Bridges](#bridges)
- **Credentials.** Bearer, API key, Basic, a provider for vaults and rotation,
  or a token source that is refreshed once on a 401.
  [ADR-007](docs/adr/ADR-007-resilience-and-auth-on-contracts.md)
- **Timeouts.** Per request, per service, or a default for all, applied by the
  HTTP, GraphQL and Server-Sent Events transports ([Limits](#limits)).
  [Interceptors](#interceptors)
- **Policies for streams.** Credentials, tracing, timeout, logging, rate limit
  and circuit breaker also exist for event streams, in a chain of their own.
  [Interceptors for streams](#interceptors-for-streams)
- **Your own policy.** One method that wraps the call, for one service or all.
  [ADR-001](docs/adr/ADR-001-interceptor-pipeline.md)

**Finding a service**

- **Service names.** Endpoints registered at boot, settings per service, or a
  `ServiceResolver` of yours over DNS, the environment or a registry.
  [Usage](#usage)

**Seeing what happens**

- **Logging and metrics.** Service, status and duration of each call through
  your own callbacks, without headers, bodies or URLs.
  [Interceptors](#interceptors), [Bridges](#bridges)
- **Tracing.** A W3C `traceparent` on every call, and the trace ID in the result.
  [Interceptors](#interceptors)

**Safe defaults**

- **Requests and responses.** Headers, methods and paths are checked against
  injection, TLS peers are verified, and redirects are returned instead of
  followed. A response body is refused when the server cuts it short or when it
  passes 16 MiB, a limit you can change.
  [Security](#security)
- **Failures.** Each failure is a class with a code; statuses such as 404 and 500
  are responses, not exceptions. [Errors](#errors)

## Requirements

- PHP 8.4 or later, with `stream_socket_client()` enabled for the HTTP, GraphQL and
  Server-Sent Events transports, and ext-openssl for TLS endpoints.
- `kariricode/contract` (interfaces only) and `kariricode/exception` 3.x.
  Composer installs both.
- Optional: `kariricode/circuit-breaker` and `kariricode/rate-limiter`, for
  circuits and quotas shared between workers.

## Installation

```bash
composer require kariricode/service-client
```

## Usage

This example is a complete file. A small transport written in place answers the
call, so it runs without a network, credentials or another package. The same
technique tests your own code.

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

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

echo $result->response->body, PHP_EOL; // available
```

The next one shows the same composition with real services: a resolver, global
policies, and a payment service with its own credentials and retries. The
endpoints, credentials and idempotency key come from your application.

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

### Interceptors for streams

`stream()` runs a chain of its own: an interceptor added for calls does not wrap
streams. Register the stream policies with `addGlobalStreamInterceptor()`, in
this order, or per service in `ServiceConfiguration`. Use one client for each
credential audience and each breaker.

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

Nothing runs before the first iteration. A refusal of the local limiter yields one
429 response with Retry-After and `rate_limited` metadata. Check status before parsing data.
Credentials are resolved once. No refresh or replay occurs on 401.
The timeout fills a missing idle timeout, preserving explicit values.
Each event carries the stream trace ID. Logging records service, lifecycle
outcome and elapsed time only. Completed means normal generator exhaustion,
including a locally generated response; it does not say that the service succeeded.

Place the breaker immediately around a transport such as SSE that throws
on opening failure. It holds one permit through iteration and reports
exceptions to the breaker. To cancel locally, drop all generator references
in a finally block. Breaking a loop alone may leave the stream open.
An abandoned active generator reports ChannelClosed to the breaker.
Configure its failure classifier accordingly.

## Transports

| Transport | Protocol | Notes |
|---|---|---|
| `HttpTransport` | Http | PHP streams; read timeout from the request or `defaultTimeoutSeconds`; bodies up to `maxResponseBytes` (16 MiB), headers up to 256 KiB; an answer that stops inside its headers, or before its `Content-Length` or last chunk, fails |
| `GraphqlTransport` | GraphQL | POSTs the query envelope through an HTTP transport; `data` becomes the body, errors go to `graphql_errors` metadata, the HTTP status is kept |
| `GrpcTransport` | Grpc | Calls your invoker with the target (`host:port`), method, message and metadata; maps the gRPC status to HTTP; the invoker sets its own deadline and channel credentials |
| `SseTransport` | Sse | Fails on a status outside 2xx or a content type other than `text/event-stream`; events carry `event_type` and `last_event_id`; a stream that stops before its `Content-Length` or last chunk fails after the events that arrived |
| `WebSocketTransport` | WebSocket | Opens channels through your factory (Amp, Ratchet, Swoole) |

`SseTransport` opens a stream by GET. A POST, for APIs that stream the answer to a
prompt, uses `ServiceRequest::ssePost()` and a transport built with a
`maxPostResponseBytes`; the limit counts every byte received, comments included
([ADR-013](docs/adr/ADR-013-bounded-post-event-stream.md)). No stream reopens or
retries by itself: to resume one, send the `Last-Event-ID` header with the last
`last_event_id` you received.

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
| `StreamCircuitBreakerBridge` | `KaririCode\Contract\Resilience\ManualCircuitBreaker` (kariricode/circuit-breaker) | holds one permit of the breaker for the life of an event stream |
| `ObservabilityBridge` | two callbacks | reports a span per call and the duration or error metrics |

## Limits

- A read timeout bounds silence, not the total time of a call or a stream. There is no end-to-end deadline and no way to interrupt a blocked read: supervise long work from the caller ([ADR-013](docs/adr/ADR-013-bounded-post-event-stream.md)).
- An event stream opened by GET has no byte limit; only the POST form has one ([ADR-013](docs/adr/ADR-013-bounded-post-event-stream.md)).
- The headers of an answer, with the interim answers before it, may take 256 KiB. More is refused with SC_6422, and the number cannot be changed ([ADR-015](docs/adr/ADR-015-the-headers-of-an-answer-have-a-limit.md)).
- A body or an event stream with neither `Content-Length` nor chunks ends when the server closes the connection. When the server cuts one short, you get the part that arrived and no error. Check the format, a checksum or the last event the service promises when that matters ([ADR-014](docs/adr/ADR-014-a-body-ends-where-its-headers-say.md)).
- The HTTP transport speaks HTTP/1.1 and opens a connection for each call. It has no connection reuse, no HTTP/2 and no parallel calls. For those, wrap another HTTP client in a `Transport` ([ADR-008](docs/adr/ADR-008-http-transport-hardening.md)).
- gRPC is unary only, and the package contains no WebSocket handshake or framing: both come from the library you plug in ([ADR-002](docs/adr/ADR-002-protocol-enum.md)). Your gRPC function receives neither the timeout nor the endpoint's `tls` setting: set the deadline and the channel credentials in it. Your WebSocket factory receives both with the request, in `timeoutSeconds` and the `_tls` metadata, and applies them itself.
- `CircuitBreakerInterceptor` and `RateLimitInterceptor` keep their state in one process. Under PHP-FPM that is one request, so use the bridges there ([ADR-007](docs/adr/ADR-007-resilience-and-auth-on-contracts.md)).
- Retries decide by category: ResourceExhausted (429) and Runtime (503) are repeated for any request, a fault of the server (500, 502), DeadlineExceeded (504) and connection failures only for idempotent methods or requests with an Idempotency-Key; anything else fails at once. A 429 or 503 is read as "not processed": if a proxy in front of the service can answer 503 after the work was done, a repeated POST runs twice unless the service honours an Idempotency-Key ([ADR-009](docs/adr/ADR-009-retry-only-what-is-safe-to-repeat.md), [ADR-010](docs/adr/ADR-010-retry-by-category.md)).
- Tracing sends `traceparent` only: `tracestate` is not propagated ([ADR-007](docs/adr/ADR-007-resilience-and-auth-on-contracts.md)).
- No interceptor caches responses ([ADR-004](docs/adr/ADR-004-immutable-request-response.md)).
- A call that `RateLimiterBridge` denies is not sent and does not wait: the caller gets a 429 at once ([ADR-007](docs/adr/ADR-007-resilience-and-auth-on-contracts.md)).

## Architecture

```text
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
JSON and stream functions give are in the previous exception.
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

Catch a group by its marker, or one failure by its class to read its typed
properties. The [migration record](docs/quality/STRICT-EXCEPTION-6-TARGET.md)
lists what replaces each 5.x constructor.

`UpstreamErrorException` (6423) only travels inside `CircuitBreakerBridge`.

## Conformance

This revision declares KaririCode Specification 4.11.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4111-COMPLIANCE](docs/quality/QD-V4111-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | SC 6400–6499 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 59 public types tagged `@api` are covered: within 6.x, a release does not
remove or rename a public type, method, property, constant or enum case, and
does not change a signature in a way that breaks a caller (KaririCode
Specification §32.3). The six `@internal` types may change in any release.
Message texts, performance and cache or serialized formats are not part of the
promise.

6.1 makes one exception, for security: an answer with more than 256 KiB of headers,
which 6.0.0 returned, fails with `ResponseTooLargeException`
([ADR-015](docs/adr/ADR-015-the-headers-of-an-answer-have-a-limit.md)).

6.0 breaks with 5.x in these points. The [CHANGELOG](CHANGELOG.md) describes each
one, and the [migration record](docs/quality/STRICT-EXCEPTION-6-TARGET.md) lists
the replacements.

- It requires `kariricode/exception` 3.x.
- Each code has its own exception class, the group names are interfaces to catch,
  and a malformed response is a Runtime failure.
- It refuses answers and settings that 5.x accepted, such as a body cut short or an
  infinite timeout.
- Of the exceptions a transport throws, `RetryInterceptor` repeats a call only for
  `ConnectionFailedException` and `TimeoutException`.
- Logs and spans carry the code of a failure, such as `SC_6411`, not its message.
- The HTTP, GraphQL and Server-Sent Events transports open the socket themselves, so
  a tool that replaces PHP's `http` wrapper no longer sees the calls.

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`), which installs the versions that `devkit.php` pins and runs them with
the configs at the root of this repository
([ADR-005](docs/adr/ADR-005-toolchain-through-kcode.md)). Install once the
`kcode` release that [ci.yml](.github/workflows/ci.yml) pins by version and
SHA-256, then:

```bash
composer install     # the runtime dependencies, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
composer perf-cachegrind  # the instructions of a call through the interceptors (ADR-012)
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
```

The integration suite starts PHP's built-in web server; `composer
perf-cachegrind` needs Valgrind. [CONTRIBUTING.md](CONTRIBUTING.md) describes
each gate.

## Documentation

Every public API type includes a runnable source example. Examples using the
repository test doubles or the local HTTP fixture are intended to run from a
source checkout with development autoloading enabled; applications supply their
own dependencies at the corresponding interfaces. Run `kcode docs:examples:run`
from the checkout to verify all examples without external services.

- [SPEC-001: KaririCode\ServiceClient](docs/spec/SPEC-001-service-client.md)
- [Architecture decision records](docs/adr)
- [Quality and migration record of 6.0.0](docs/quality/STRICT-EXCEPTION-6-TARGET.md)
- [QD-V4111-COMPLIANCE: kariricode/service-client 6.1.0](docs/quality/QD-V4111-COMPLIANCE.md)
- [QD-V4110-COMPLIANCE: kariricode/service-client 6.0.0](docs/quality/QD-V4110-COMPLIANCE.md)
- [Quality record of the stream features](docs/quality/QD-V4103-CANDIDATE.md)
- [How the POST stream was verified](docs/quality/POST-STREAM-ADMISSION.md)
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
