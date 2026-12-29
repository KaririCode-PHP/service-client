# ADR-014: An Answer Ends Where Its Headers Say

## Status

Accepted — 6.0.0; amended by [ADR-015](ADR-015-the-headers-of-an-answer-have-a-limit.md),
which limits the header section

## Date

2026-12-28

## Context

HttpTransport read a body until the connection closed and returned what had
arrived. A connection that broke after half of the body gave a 200 with half
of the body: no exception, and a success for the circuit breaker. RFC 9112 §8
tells a client to treat such a message as incomplete.

PHP's `http` stream wrapper cannot tell the two apart:

- It ignores `Content-Length`. The `dechunk` filter it puts on a chunked body
  ends a cut body without a word, and passes a malformed chunk through as content.
- It reads the headers before it returns, and goes on after a read that timed out.
  When the rest arrives before a second timeout, the two parts of a line become two
  header lines, or the rest of the headers becomes the body. Over plain TCP the
  stream's `timed_out` flag is false again by then, so nothing shows it: with a pause
  between `Content-Length: 5` and its line break, the caller got a 200 with five
  bytes of the next header as the body.
- It returns a stream when the connection closes inside the headers.

### Prior Art

- RFC 9112 §6.3 (message body length), §7.1 (chunked), §8 (incomplete
  messages); RFC 9110 §8.6 (Content-Length).
- curl fails with "transfer closed with outstanding read data remaining"; Go's
  net/http gives `io.ErrUnexpectedEOF`.

## Decision

1. `HttpStream` opens the socket with `stream_socket_client()` and sends the
   request that the wrapper sent. TLS stays with PHP: peer and name are
   verified as before.
2. `HttpResponseHead` reads the header section line by line. A line counts only when
   its line break arrived. It accepts what the wrapper accepted: line feeds alone,
   folded lines, interim answers. A line that is not a header is refused.
3. `HttpResponseBody` reads the body to the end that RFC 9112 §6.3 gives: none for a
   HEAD, 204 or 304; the chunk of size zero; the bytes of `Content-Length`;
   otherwise the end of the connection. An event stream goes through the same rules,
   line by line, and gives its events before it fails.
4. An answer that stops before that end is a `TransportErrorException` (SC_6420),
   or a `TimeoutException` (SC_6411) when a read took too long. A connection that
   closes before the first byte is still a `ConnectionFailedException` (SC_6410).
5. A body whose end has no single reading is refused with SC_6420: different or
   malformed lengths, a malformed chunk, `chunked` repeated or combined with anything
   else.
6. An answer without an HTTP status is refused with SC_6420, not returned with
   status 0.

## Consequences

### Positive

- A response is complete, or it is a failure, with the one exception below.
- A complete body returns at once, even when the server keeps the connection, and an
  event in a chunk is delivered when it arrives.
- `allow_url_fopen` can be off.

### Negative

- A server that states a wrong length now fails, where a short body passed.
- RetryInterceptor does not repeat a cut answer: only connection failures and
  timeouts are repeated ([ADR-009](ADR-009-retry-only-what-is-safe-to-repeat.md)).
- The package owns the request line and the header parser. A tool that replaces the
  `http` wrapper no longer sees the calls.

### What stays out of reach

- A body or an event stream with neither field ends when the connection closes, so a
  cut there cannot be seen.
- Response headers have no size limit of their own; only PHP's `memory_limit` bounds
  them. The package could now set one, but 6.0.0 does not: it would refuse answers
  that 5.x returned.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Check `Content-Length` only | leaves a cut chunked body, the usual form of a generated answer, undetected |
| Name the defect in the limits | the caller cannot see a cut body in every format, and the package can |
| Keep the wrapper and check `timed_out` and `eof` after it returns | misses a pause inside a line over plain TCP, where the flag is false again |
| Keep the wrapper and treat a slow header section as a timeout | refuses complete answers whose short pauses add up to more than one timeout |

## References

- [ADR-008](ADR-008-http-transport-hardening.md),
  [ADR-009](ADR-009-retry-only-what-is-safe-to-repeat.md),
  [ADR-013](ADR-013-bounded-post-event-stream.md).
- RFC 9112: https://www.rfc-editor.org/rfc/rfc9112#section-6.3
