# ADR-010: Retry by Category

## Status

Accepted — V4.1.0

## Date

2026-12-12

## Context

[KaririCode Specification ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md)
classifies a failure once and, in its decision 4, asks service-client, the
queue and the circuit breaker to decide retries by category, not by status
number. Its context names this package's `RetryInterceptor`, which read
status numbers (ADR-009).

Every transport of this package already reports an HTTP status: the gRPC
transport maps its code to one (UNAVAILABLE to 503, ABORTED to 409,
RESOURCE_EXHAUSTED to 429, DEADLINE_EXCEEDED to 504) and keeps the code in
the `grpc_status` metadata. ADR-009's rule was right for HTTP: 429 and 503
say the request was not processed, while after a 500, 502 or 504 it may
have been.

## Decision

- `RetryInterceptor` reads the category of the response's status, as the
  HTTP column of Specification ADR-001 gives it, and decides by category:

  | Category | Status | Repeated |
  |---|---|---|
  | ResourceExhausted | 429 | for any request |
  | Runtime | 503 | for any request |
  | a fault of the server | 500, 502 | when safe to repeat |
  | DeadlineExceeded | 504 | when safe to repeat |
  | any other | any other | no |

- A Conflict (409, gRPC ABORTED) is not repeated: following gRPC's guidance,
  the caller reads again and retries at a higher level.
- The decisions of ADR-009 do not change: what is safe to repeat, the waits,
  Retry-After and the attempt budget.
- kariricode/exception `^2.1`.

## Consequences

- No response is repeated that was not repeated before, and none is returned
  that was repeated before: the table is ADR-009's, named by category.
- The rule reads the same as the queue's and the circuit breaker's, which
  also decide by kariricode/exception's `Category`.

## Alternatives Considered

- **Keep the status lists.** Rejected: the rule would stay in a vocabulary
  that no other package of the ecosystem shares.
- **Map every status to a category.** Rejected: a status this interceptor
  never repeats needs no category, and a mapping it does not use would only
  add rows that no test can tell apart.

## References

- KaririCode Specification ADR-001, decision 4 and the HTTP column of its
  matrix; kariricode/exception ADR-005 (`Category`).
- gRPC, "Status codes and their use in gRPC" (UNAVAILABLE, ABORTED).
- ADR-009 (retry only what is safe to repeat).
