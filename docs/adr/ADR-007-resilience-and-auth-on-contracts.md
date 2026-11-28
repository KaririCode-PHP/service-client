# ADR-007: Resilience and Credentials on Contracts

## Status

Accepted — V4.0.1 (supersedes ADR-003 for the circuit breaker, rate
limiter and authenticator bridges)

## Date

2026-11-28

## Context

The tarball's bridges duck-typed their targets (ADR-003), and none
matched the package it named:

- CircuitBreakerBridge called `execute()`, which kariricode/circuit-
  breaker has, but recognised a rejection by searching the exception
  message for "circuit" or "open" and wrapped every other exception in a
  transport error, so the caller lost the original. A 5xx response was a
  success to the breaker, which only counts exceptions.
- RateLimiterBridge expected `attempt(string): bool`; the contract's
  limiter returns a `RateLimitDecision`, an object, which is always
  truthy, so no call was ever limited. A denial, had one been seen,
  blocked the worker for 100 ms before asking again.
- AuthenticatorBridge called `issueToken()`; kariricode/authenticator
  validates tokens and issues none.

The built-in interceptors had their own defects: CircuitBreakerInterceptor
counted every exception, including the caller's invalid requests, and
read the wall clock, which jumps; RateLimitInterceptor read the wall
clock too and accepted a refill rate of zero (a division by zero);
TracingInterceptor put whatever the provider returned into the
`traceparent` header and documented a `tracestate` it never sent.

### Prior Art

- kariricode/contract 2.11: `Resilience\CircuitBreaker` (`execute()`,
  `CallNotPermittedException`), `Resilience\RateLimiter` (`attempt()`,
  `RateLimitDecision`).
- kariricode/event-dispatcher's bridges, typed on the same interfaces.
- RFC 6750 §3 (a 401 for an expired token); W3C Trace Context §3.2.

## Decision

1. CircuitBreakerBridge takes a `Resilience\CircuitBreaker`. A 5xx
   response leaves `execute()` as `UpstreamErrorException`, so the
   breaker counts it, and comes back out as the response. A
   `CallNotPermittedException` becomes `CircuitOpenException` for the
   service, with the breaker's Retry-After; other exceptions pass
   unchanged.
2. RateLimiterBridge takes a `Resilience\RateLimiter`, keyed by service. A
   denied call is not sent and does not block: the caller gets a 429 with
   the decision's Retry-After header and `rate_limited` metadata, which
   RetryInterceptor can wait out (ADR-009).
3. AuthenticatorBridge is removed. Its useful part — send a token, and on
   a 401 refresh it once and send again — is
   `AuthInterceptor::fromTokenSource()`, over a new package contract,
   `Contract\TokenSource` (`token()`, `refresh()`). A 401 means the server
   did not process the request, so the second attempt is safe for any
   method.
4. CircuitBreakerInterceptor counts as failures the 5xx responses,
   TransportException, ResponseException and exceptions from outside the
   package, not RequestException or ConfigurationException; it reports
   the seconds left and admits one trial after the open duration. Both
   built-in interceptors read a monotonic clock (`hrtime()`) through an
   injectable closure, and reject settings out of range.
5. TracingInterceptor uses the provider's trace ID only when it is 32
   lower-case hex digits and not all zeros, and starts a new trace
   otherwise, as the specification requires; it reports the trace ID on
   the response. The package does not propagate `tracestate`.
6. ObservabilityBridge keeps its callbacks: the contract defines no tracer
   or metrics interface (ADR-003).

## Consequences

### Positive

- The bridges work with the ecosystem's real packages, and a type error
  replaces a bridge that silently did nothing.
- Credentials can be refreshed without a bridge to a package that does not
  issue them.

### Negative

- kariricode/contract is a runtime dependency (interfaces only).
- A circuit breaker of the contract never sees the response itself, only
  the carrier exception; implementations that inspect exceptions see
  `UpstreamErrorException` with code 6423.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep duck typing | ADR-003's targets did not match the packages; the contract now defines the shapes |
| Throw on a rate-limit denial | a local denial is a normal outcome for the contract; a 429 lets RetryInterceptor wait it out |
| Keep AuthenticatorBridge typed on a local interface | its name promised an integration that does not exist; the interceptor already owns credentials |
| Count every exception in the breaker | a caller's invalid request would open the circuit for everyone |

## References

- kariricode/contract `Resilience\CircuitBreaker`, `Resilience\RateLimiter`.
- RFC 6585 §4; RFC 6750 §3; RFC 9110 §10.2.3, §15.5.2.
- W3C Trace Context Level 1 §3.2: https://www.w3.org/TR/trace-context/
- Nygard, Release It! (2nd ed.), ch. 5.
- ADR-003, ADR-006, ADR-009.
