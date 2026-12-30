# ADR-015: The Headers of an Answer Have a Limit

## Status

Accepted — 6.1.0

## Date

2026-12-29

## Context

`maxResponseBytes` counts the body alone. Since 6.0.0 the package reads the
header section itself ([ADR-014](ADR-014-a-body-ends-where-its-headers-say.md)),
and that record left the section without a limit: only PHP's `memory_limit`
stopped it, with a fatal error that no `catch` sees. A service, or whoever
answers in its place, could end a worker with one header line that never ends.
Interim answers (1xx) could follow each other without an end too.

## Decision

- `HttpResponseHead` counts every byte before the body: the interim answers, the
  status line and the header lines. Over 262,144 bytes (256 KiB) the call fails
  with `ResponseTooLargeException` (SC_6422), whose `$limit` holds that number.
- The limit is fixed. Services send a few KiB. curl 8.5 refuses more than 300 KiB
  and has no option to change it either.
- The rule holds for every transport that reads through `HttpStream`: HTTP,
  GraphQL and event streams.

## Consequences

- An endless header section ends as a failure of the call. The largest section
  that is accepted took at most 0.16 s of CPU time and 8 MB of memory when measured,
  with one line as well as with 131,000 (PHP 8.4.21, local loopback).
- An answer with more than 256 KiB of headers, which 6.0.0 returned, fails now.
- `RetryInterceptor` does not repeat it, as it does not repeat a body over its limit.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Count the headers in `maxResponseBytes` | a body of exactly the limit would fail, and 16 MiB of headers is far too much |
| A constructor option of each transport | no service is known to need another number, and an option can be added later |
| A limit for each line and for the number of lines | two numbers to know, and their product is the one that matters |

## References

- [ADR-008](ADR-008-http-transport-hardening.md) (the body limit),
  [ADR-014](ADR-014-a-body-ends-where-its-headers-say.md) (which this record amends).
- RFC 9112 §2.2 and §5; RFC 9110 §15.2.
- CWE-770, Allocation of Resources Without Limits or Throttling.
