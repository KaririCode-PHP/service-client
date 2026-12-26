# ADR-013: Explicitly enabled bounded POST event streams

## Status

Accepted by the maintainer on 2026-12-26 — normative target for a future minor
release. This decision does not establish an implemented or released public
API, a release candidate, security certification or production admission.

## Date

2026-12-26

## Context

AI Platform ADR-002 and blueprint D-05 assign POST-opened model response
streams to Service Client, not to a second HTTP implementation in an AI package.
The portfolio requires a compatibility spike first. Service Client SPEC-001 §7
and ADR-008 previously specified GET event streams. This accepted decision
adds the POST target; implementation must follow in a separate pull request
and satisfy the applicable gates before a minor version may admit POST.

The measured baseline is Service Client commit
`e08fdf7fb9e5ee293a27ed136a0e0a5e50654de9`. The full Service Client path
through the real HTTP wrapper sent GET and an empty body when the request
explicitly contained POST and a JSON payload. It accepted the media type
`text/event-stream-invalid` and admitted a 1 MiB event with no size cap. This
spike treats them as concrete compatibility and boundary findings, not provider
integration or application authorization evidence.

## Decision

1. Expose a specific `ServiceRequest::ssePost(service: ..., path: ..., payload: ...)`
   named constructor. The transport must require a host-configured positive
   `maxPostResponseBytes` raw-body ceiling before permitting a POST. The named
   constructor alone confers no authority. Do not silently send GET for POST
   or another unsupported method; reject with SC_6471 before network I/O.
   The existing legitimate `ServiceRequest::sse()` GET path remains available
   with its previous lifetime semantics. POST is deliberately opt-in.
2. Extract the unary HTTP body encoding policy as one internal pure owner
   mechanism. Use it and the existing HttpStream for POST: explicit Content-Type
   is preserved; strings default to octet-stream; non-string payloads default
   to JSON and encoding failures use the existing exception taxonomy. Preserve
   header and path validation, TLS verification, and no redirect behavior.
3. Require a successful HTTP status and an exact case-insensitive
   `text/event-stream` media type essence. Reject ambiguous repeated
   Content-Type (including case-variant header names), unquoted comma-joined
   values and unterminated quoted parameters; do not confuse legal quoted commas
   with joined headers. Do not parse a response of a look-alike media type.
4. Bound streamed POST bytes before the parser, including comments and event
   framing. Read at most one byte beyond the ceiling to detect an excess, fail
   with SC_6422 and never yield an incomplete event that crossed the ceiling.
   Existing parser and Generator semantics provide lazy iteration and consumer
   backpressure. The host must select a practical finite byte ceiling; this is
   not a process-wide memory guarantee. GET retains the legacy unbounded
   contract; no bounded GET claim is made.
5. No automatic reconnect, redirect or retry is introduced. Unary retry policy
   is not a stream policy. An interrupted or refused POST can have external
   effects; the application must retain unknown outcomes/accounting rather than
   assume that no charge occurred. Custom host stream interceptors require
   separate review.
6. Preserve the existing idle timeout behavior. This decision does **not**
   establish an end-to-end monotonic deadline, an independent cancellation
   channel, CR-only line interoperability, UTF-8 validation, provider terminal
   validation, token limits, usage reconciliation or application authorization.
   A generator closes its connection when it terminates or is released; a
   consumer that retains a suspended generator cannot claim immediate
   cancellation, and remote cancellation/charging is not guaranteed.

## Consequences

Positive: one HTTP implementation owns the opening, body encoding, header
checks, bounded byte consumption, and failure taxonomy; the provider-specific
decoder remains in AI Platform. No additional runtime dependency or duplicate
HTTP client.

Compatibility: legitimate GET callers preserve their previous API and
response lifetime. Existing callers that passed unsupported method values and
relied on silently coercing them to GET will fail under the new implementation;
this intentional compatibility boundary is accepted by this decision. Strict
media-type handling will also refuse previously accepted malformed responses.

Negative: adopting POST does not alone satisfy KC-AI-010-R04/R11/R12. Before
admission, verify both PHP versions, full DevKit quality, mutation, security,
ASVS/ARFA, the established 1% instruction lane and the explicit provider-level
deadline/cancellation/accounting boundaries. Do not rebaseline performance to
silence a regression. Local simulated effects and loopback fixtures are not
live-provider evidence.

## Alternatives Considered

| Alternative | Reason not selected |
| --- | --- |
| A new HTTP client in AI Platform | Duplicates TLS, header, resource and error controls; prohibited by ADR-002 |
| Treat any method as an event-stream method | Changes a read into a write implicitly; unsupported methods must be explicit |
| Enable unbounded POST by default | Inappropriate for potentially billable, adversarial model output |
| Impose a new bound on every historical GET | Could interrupt intentionally long-lived existing event consumers |
| Retry an uncertain POST on timeout or EOF | External effects or charges may already exist |
| Claim a read timeout is a deadline | A slow peer can keep producing data and avoid idle timeout |

## References

- [Service Client SPEC-001](../spec/SPEC-001-service-client.md), §§4, 7–9.
- [ADR-008](ADR-008-http-transport-hardening.md), decisions 1–6.
- [ADR-009](ADR-009-retry-only-what-is-safe-to-repeat.md), retry semantics.
- [AI Platform ADR-002](https://github.com/KaririCode-PHP/ai-platform/blob/10bccdc74cc1766bd88ff057afef4946c850c1d7/docs/adr/ADR-002-shared-mechanism-owners.md).
- [AI Platform KC-AI-010](https://github.com/KaririCode-PHP/ai-platform/blob/10bccdc74cc1766bd88ff057afef4946c850c1d7/docs/spec/KC-AI-010.md).
- [RFC 9110](https://www.rfc-editor.org/rfc/rfc9110), §§5, 8.3 and 9.2.2.
- [WHATWG event-stream interpretation](https://html.spec.whatwg.org/multipage/server-sent-events.html#event-stream-interpretation) (GET EventSource framing; not a normative POST EventSource API).
- [PHP HTTP stream context](https://www.php.net/manual/en/context.http.php).
- KaririCode Specification 4.9.0 and current 4.10.0 candidate, §§8.4, 13, 17,
  19, 24 and 30–32; ARFA 1.3. The installed admitted DevKit 1.12.1 checks the
  older 4.8.1 manifest; its actual gates and thresholds remain in force.

The experimental code and proof are independent from implementation review
and release admission. No unsigned tag, release, default transport mutation
on main or provider request is authorized by this record.
