# POST event-stream development admission boundaries

Status: 5.2.0 release target; this record does not establish release admission.
This record governs what the updated CI can establish, rather than declaring
additional security or performance conformance.

## Admitted engineering toolchain (POST-only PR #15)

The signed and admitted DevKit 1.13.0 PHAR was the pinned
development toolchain. Its bundled manifest is Specification 4.10.0
(revision `2e04f0f1a913da6c5cb54253953eaa80fae3eb3e`). This update
does not establish conformance to that version: Service Client retains
its historical Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2
declarations pending candidate-bound admission. The accepted ADR-013
records the older 1.12.1 engineering context; that record is unchanged.

Both development jobs use the same bootstrap. It refuses an unexpected tag
object or source commit, an unsigned or unverified tag, a checksum mismatch or
a failure of the official build attestation verifier. The release tag is
`v1.13.0`; the workflow pins the signed annotated tag object
`dc82b211ad8c33d96e0dd60007defe4b4eb35d28` and the attestation binds its
main-branch source commit `bc3bd674e5ec4aa685ead489cbe4174bf8d12015` to the DevKit `ci.yml`
workflow. The release supplies a pinned PHAR and Sigstore bundle checksum;
the workflow pins those bytes rather than trusting a moving release label.
The independent verification step uses the pinned official GitHub CLI 2.108.0 Linux
amd64 release archive, whose SHA-256 is published in the [official release](https://github.com/cli/cli/releases/tag/v2.108.0)
asset metadata. The bootstrap trusts that reviewed archive digest, not the
runner’s ambient CLI, and makes no separate claim of CLI artifact attestation.
The existing `devkit.lock` and component dependency lock stay unchanged.
The [DevKit release provenance documentation](https://github.com/KaririCode-PHP/devkit/blob/bc3bd674e5ec4aa685ead489cbe4174bf8d12015/docs/RELEASES.md)
describes the verification mechanism.
The bootstrap uses a step-local read-only GitHub token solely for the two
fixed HTTPS tag metadata queries. It rejects redirects, never forwards the token
to artifact downloads or attestation verification, and runs an offline boundary
test before installation. No unauthenticated fallback weakens provenance.

Development CI exercises the locked PHP 8.4 quality and mutation campaign,
documentation verification/lint/references/examples, the declared
architecture/complexity and algorithmic gates, dependency/secret checks,
CycloneDX SBOM, PHP 8.5 lowest-allowed dependencies and dependency review.
It is not an admission verdict. A successful development run must not be
treated as evidence for work it did not perform.

## Stacked stream-policy candidate (PR #16)

The next candidate includes the POST-only history plus explicitly selected
stream policies. Its CI pins signed and attested DevKit 1.14.0, source
`8ab8b17bcc5dc1743bbe0b530f7453cef08c33a6`, PHAR SHA-256
`02abb14ae870e1a0c11c337f031057e48ac8541bba5bc97f5600d2f0f260e86b`.
It uses the bundled Specification 4.10.1 and first-party 1.3.0 numerical
cognitive reference. The separately verified current Specification 4.10.3
does not change these Service Client controls; no newer package conformance
is declared yet.

Independent review reproduced two refusals that were missing: a raw repeated
Content-Type can hide behind a quote spanning the combined header values,
and non-finite idle timeouts can pass a simple non-positive comparison.
Tests now exercise repeated raw singletons, including case variants, valid
quoted commas and all non-finite inputs at request, service, interceptor and
transport boundaries. The finite positive invariant remains an idle timeout,
not an absolute deadline. Request header replacement visits the existing
map directly, preserving all unrelated header order. The instruction lane,
reference, modes and 1% tolerance remain unchanged.

The owner approved a six-provider G6 scan selecting both OpenGrep rulesets,
both Composer audits, Psalm taint and Gitleaks under the medium blocking
policy. The local isolated Composer reports remain incomplete due to DNS; ordinary
dependency audits do not replace them. The hosted scan of predecessor
1c570f667c208e0c7da7f634c4bf735c4bbd7627 passed all six providers;
that evidence does not transfer to a successor. Successful partial scan results or CI cannot
admit the component. The explicit fail-closed group includes the streaming
fault controls and is run independently of the complete test suites.

## Outstanding gates

| Gate | Status | Evidence still required |
| --- | --- | --- |
| Measured performance, Specification §13.4 | Recalibrated reference; exact candidate gate required | The maintainer-authorized [reference recalibration](CALL-LANE-RECALIBRATION.md) records the signed v5.1.1 source on PHP 8.4.29 without changing the workload, OPcache/JIT modes or 1% tolerance. Only the candidate-bound `kcode perf:cachegrind` result may establish this gate. No performance or release admission follows from refreshing the reference alone. |
| Full security G6, §§24.1–24.5 | BLOCKED pending exact hosted evidence | The owner has approved the authenticated configuration and policy digests. Local isolated Composer audits remain DNS-blocked; the predecessor was verified on the hosted runner. No ordinary audit or predecessor result substitutes for the final candidate scan. Verify the applicable ASVS threat/evidence map and fail-closed tests independently. |
| New provider-level execution semantics | NOT_RUN | ADR-013 deliberately excludes absolute deadlines, independent cancellation, provider terminal validation, usage/accounting reconciliation and authorization. No live provider invocation or release capability is claimed. |
| Newer normative manifest | NOT_RUN (full conformance) | The component declares Specification 4.8.1; the admitted DevKit 1.14.0 checks its bundled 4.10.1 manifest, while Specification 4.10.3 is the current review authority. Record declaration drift separately from the checks executed. The new manifest adds a documentation portal profile and component ASVS minima, without changing the existing quality or performance budgets. Service Client is a library, not a documentation portal, and its existing ASVS level 2 is unchanged. No new Specification, ARFA or ASVS conformance claim is made by the toolchain pin change. |

## Execution boundary

The host supplies a practical raw-byte limit for an explicitly enabled POST
stream. The existing read timeout limits periods of silence, not total elapsed
execution of connect, headers and body. A peer producing frequent bytes can
avoid the read timeout. A generator releases its connection when it terminates
or is destroyed; retaining a suspended generator is not cancellation.
Neither connection close nor a timeout proves the absence of a remote effect
or model charge.

The next execution/deadline requirements require a separate accepted decision
and behavioral proof of the actual opening, reading and cancellation
mechanisms. Do not duplicate the HTTP implementation or claim a deadline from
checking only completed or yielded events.

References: [ADR-013](../adr/ADR-013-bounded-post-event-stream.md),
[ADR-008](../adr/ADR-008-http-transport-hardening.md),
[Specification §13.4 and §24](https://github.com/KaririCode-PHP/specification/tree/d65c082fabee0f950452ce92a07cff472a04cc9e),
and [AI Platform KC-AI-010](https://github.com/KaririCode-PHP/ai-platform/blob/10bccdc74cc1766bd88ff057afef4946c850c1d7/docs/spec/KC-AI-010.md).
