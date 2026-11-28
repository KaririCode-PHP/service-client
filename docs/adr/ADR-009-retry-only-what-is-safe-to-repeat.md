# ADR-009: Retry Only What Is Safe to Repeat

## Status

Accepted — V4.0.1

## Date

2026-11-28

## Context

The tarball's RetryInterceptor repeated, for any method, the statuses
502, 503, 504 and 429, and every `RuntimeException` but a few coded
ones. A POST that timed out at a gateway (504), or whose connection
dropped after the server received it, may have been processed: repeating
it can charge a card twice. Its backoff, documented as the "full jitter"
of the AWS Architecture Blog, multiplied the delay by a factor between
0.5 and 1.5, so it could exceed the configured cap; it ignored the
Retry-After a server sends with 429 and 503; `maxAttempts` of 0 threw a
retries-exhausted exception without sending anything; and the
constructor took six parameters, past the budget of §13.

### Prior Art

- RFC 9110 §9.2.2 (idempotent methods may be retried automatically),
  §10.2.3 (Retry-After), §15.6.4 (503); RFC 6585 §4 (429).
- draft-ietf-httpapi-idempotency-key-header (the Idempotency-Key
  header); Stripe's idempotent requests.
- gRPC retry policy: UNAVAILABLE is retryable.
- Brooker, "Exponential Backoff And Jitter", AWS Architecture Blog
  (2015).

## Decision

1. Repeated for any request: 429 and 503, which say the request was not
   processed.
2. Repeated only for requests safe to repeat — an idempotent method (GET,
   HEAD, PUT, DELETE, OPTIONS, TRACE, QUERY) or an Idempotency-Key
   header: 500, 502 and 504, and `TransportException` with
   ConnectionFailed or Timeout. Any other exception, and any other
   status, returns or rethrows at once.
3. The wait is the response's Retry-After (delta-seconds or an
   HTTP-date), capped at the backoff's maximum, or else the backoff:
   `baseDelayMs × multiplier^(n−1)`, capped at `maxDelayMs`, less a random
   share of up to `jitter` of it (`Backoff`, a value). Jitter 1 is full
   jitter; the cap is never exceeded.
4. `maxAttempts` counts every call and must be at least 1; the final
   response carries `attempts` in its metadata, which `CallResult`
   reports. When the attempts run out, the last response returns or the
   last failure is rethrown.

## Consequences

### Positive

- A retry can no longer duplicate a non-idempotent effect unless the
  caller says it is safe with an Idempotency-Key the server honours.
- Servers that ask for a pause get it; delays respect their cap.

### Negative

- A POST that failed transiently surfaces to the caller instead of being
  repeated, unless it carries an Idempotency-Key.
- gRPC methods have no HTTP method: only 429 and 503 (RESOURCE_EXHAUSTED
  and UNAVAILABLE) are repeated for them, or more with an
  Idempotency-Key.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Repeat 502 and 504 for every method, as the tarball did | the server may have processed the request |
| A list of retryable methods per service | the Idempotency-Key header states it per request, where the caller knows |
| Repeat on any RuntimeException | an exception from outside the package says nothing about whether the request left |
| Ignore Retry-After | the server knows when it can take the request; guessing earlier wastes an attempt |

## References

- RFC 9110 §9.2.2, §10.2.3, §15.6.4; RFC 6585 §4.
- draft-ietf-httpapi-idempotency-key-header.
- Brooker, "Exponential Backoff And Jitter": https://aws.amazon.com/blogs/architecture/exponential-backoff-and-jitter/
- ADR-001, ADR-006, ADR-008.
