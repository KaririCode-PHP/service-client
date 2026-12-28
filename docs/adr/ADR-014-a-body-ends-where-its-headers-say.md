# ADR-014: A Unary Body Ends Where Its Headers Say

## Status

Accepted — 6.0.0

## Date

2026-12-28

## Context

HttpTransport read a body until the connection closed and returned what had
arrived. A connection that broke after half of the body gave a 200 with half
of the body: no exception, and a success for the circuit breaker. RFC 9112 §8
tells a client to treat such a message as incomplete.

PHP's stream wrapper does not help. It ignores `Content-Length`, and the
`dechunk` filter it puts on a chunked body ends a cut body without a word and
passes a malformed chunk through as content.

### Prior Art

- RFC 9112 §6.3 (message body length), §7.1 (chunked), §8 (incomplete
  messages); RFC 9110 §8.6 (Content-Length).
- curl fails with "transfer closed with outstanding read data remaining"; Go's
  net/http gives `io.ErrUnexpectedEOF`.

## Decision

1. `HttpStream` turns the wrapper's own decoding off (`auto_decode` false), and
   `HttpResponseBody` reads a unary body to the end that RFC 9112 §6.3 gives:
   none for a HEAD, 204 or 304; the chunk of size zero; the bytes of
   `Content-Length`; otherwise the end of the connection.
2. A body that stops before that end is a `TransportErrorException` (SC_6420),
   or a `TimeoutException` (SC_6411) when a read took too long.
3. A body whose end has no single reading is refused with SC_6420: different or
   malformed lengths, a malformed chunk, another coding under the chunks.
4. An answer without an HTTP status is refused with SC_6420, not returned with
   status 0.
5. An event stream keeps PHP's `dechunk` filter: it has no end to check, and
   its events arrive one by one.

## Consequences

### Positive

- A response is complete, or it is a failure.
- A complete body returns at once, even when the server keeps the connection.

### Negative

- A server that states a wrong length now fails, where a short body passed.
- RetryInterceptor does not repeat a cut body: only connection failures and
  timeouts are repeated ([ADR-009](ADR-009-retry-only-what-is-safe-to-repeat.md)).

### What stays out of reach

- A body with neither field ends when the connection closes, so a cut there
  cannot be seen. The same holds for an event stream.
- The wrapper reads every response header before the package sees the first
  one, and has no option to limit them. Only PHP's `memory_limit` bounds them.
  A transport that reads the socket itself would be needed.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Check `Content-Length` only | leaves a cut chunked body, the usual form of a generated answer, undetected |
| Name the defect in the limits | the caller cannot see a cut body in every format, and the package can |
| Read the socket without the wrapper | it would also limit the headers, but it replaces TLS, proxy and header handling; too much for this release |

## References

- [ADR-008](ADR-008-http-transport-hardening.md),
  [ADR-009](ADR-009-retry-only-what-is-safe-to-repeat.md),
  [ADR-013](ADR-013-bounded-post-event-stream.md).
- RFC 9112: https://www.rfc-editor.org/rfc/rfc9112#section-6.3
