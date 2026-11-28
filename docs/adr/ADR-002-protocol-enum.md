# ADR-002: Protocol Enum Over String Discriminator

## Status

Accepted — V4.0.1 (decided in the 4.0 line; transports receive the enum
since the conformance pass, see Amendment)

## Date

2026-03-09 — decided in the 4.0 tarball; recorded in this layout on
2026-11-28.

## Context

The client routes each call to the transport of the endpoint's protocol.
Two ways to name a protocol: a string discriminator (`'http'`, `'grpc'`)
or a typed enum.

### Prior Art

- PHP 8.1 enumerations; ARFA 1.3 E-003 (pure enums unless an external
  contract reads a backing value).

## Decision

A pure enum `Protocol` with the cases Http, Grpc, GraphQL, WebSocket and
Sse names the protocol of an endpoint and of a request. No external
contract reads a backing value, so the enum has none.

## Consequences

### Positive

- Type safety, exhaustive `match`, no typo can select no transport.

### Negative

- A new protocol is a code change, on purpose: it needs a transport too.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| String constants | no exhaustiveness checking, typo-prone |
| Backed enum | nothing serialises the protocol to a database or the wire |

## References

- ARFA 1.3 E-003.
- PHP manual, "Enumerations".

## Amendment — 2026-11-28 (Spec V4.3.3 conformance)

- `Transport::supports()`, `StreamingTransport::supports()` and
  `BidirectionalTransport::supports()` take a `Protocol`, and
  `TransportRegistry` looks transports up by `Protocol`. The tarball
  passed the case's name (`'Http'`) to `supports(string)`, which kept the
  string discriminator this ADR rejected at the boundary every transport
  implements.
- The endpoint's protocol picks the transport, as in the tarball; the
  request's protocol is informative.
