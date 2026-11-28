# ADR-002: Protocol Enum Over String Discriminator

**Status:** Accepted
**Date:** 2026-03-09

## Context

The ServiceClient must route requests to the correct transport based on protocol. Two approaches: string discriminator (`'http'`, `'grpc'`) or typed enum.

## Decision

Use a pure PHP enum `Protocol` with cases: Http, Grpc, GraphQL, WebSocket, Sse. Pure enum per ARFA 1.3 E-003 — no external contract requires string backing.

## Alternatives Considered

- **String constants:** No exhaustiveness checking, typo-prone, no IDE autocompletion.
- **Backed enum:** Unnecessary — Protocol is not serialized to DB or wire protocol.

## Consequences

**Positive:** Type safety, exhaustive match, IDE support, ARFA 1.3 compliant.

**Negative:** Adding a new protocol requires a code change (intentional — new protocols need new Transport implementations).
