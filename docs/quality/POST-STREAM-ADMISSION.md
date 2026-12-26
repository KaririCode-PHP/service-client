# POST event-stream development admission boundaries

Status: development candidate; full release admission remains incomplete.
This record governs what the updated CI can establish, rather than declaring
additional security or performance conformance.

## Admitted engineering toolchain

The released DevKit 1.12.1 is the current compatible admitted PHAR for the
Service Client's declared Specification 4.8.1 manifest. The later DevKit 1.13.0
source candidate must not be used as a released artifact before its signed
tag and release admission exist.

Both development jobs use the same bootstrap. It refuses an unexpected tag
object or source commit, an unsigned or unverified tag, a checksum mismatch or
a failure of the official build attestation verifier. The release tag is
`v1.12.1`; the attestation binds its main-branch source commit
`c75a510b96f5e487deff481584792ab7a89f9ca4` to the DevKit `ci.yml`
workflow. The release supplies a pinned PHAR and Sigstore bundle checksum;
the workflow pins those bytes rather than trusting a moving release label.
The independent verification step uses the pinned official GitHub CLI 2.108.0 Linux
amd64 release archive, whose SHA-256 is published in the [official release](https://github.com/cli/cli/releases/tag/v2.108.0)
asset metadata. The bootstrap trusts that reviewed archive digest, not the
runner’s ambient CLI, and makes no separate claim of CLI artifact attestation.
The existing `devkit.lock` and component dependency lock stay unchanged.
The [DevKit release provenance documentation](https://github.com/KaririCode-PHP/devkit/blob/c75a510b96f5e487deff481584792ab7a89f9ca4/docs/RELEASES.md)
describes the verification mechanism.

Development CI exercises the locked PHP 8.4 quality and mutation campaign,
documentation verification/lint/references/examples, the declared
architecture/complexity and algorithmic gates, dependency/secret checks,
CycloneDX SBOM, PHP 8.5 lowest-allowed dependencies and dependency review.
It is not an admission verdict. A successful development run must not be
treated as evidence for work it did not perform.

## Outstanding gates

| Gate | Status | Evidence still required |
| --- | --- | --- |
| Measured performance, Specification §13.4 | BLOCKED on reference build | `service-client-call` has committed absolute OPcache/JIT counts for PHP 8.4.28. A run on PHP 8.4.29 is not a passing comparison, even when a same-build A/B diagnostic has no material regression. Use the compatible reference build or a separately reviewed owner-authorized baseline migration; do not change the 1% tolerance. The development workflow does not yet establish this gate. |
| Full security G6, §§24.1–24.5 | BLOCKED on owner-controlled input | Composer dependency checks and secret scanning are narrower than G6. The owner must provide the authenticated provider configuration and policy, their independent digests, and the evidence-bound candidate controls for `kcode security:scan`. No candidate code or agent-created configuration may decide which mandatory security findings block it. Verify the applicable ASVS threat/evidence map and fail-closed tests independently. |
| New provider-level execution semantics | NOT_RUN | ADR-013 deliberately excludes absolute deadlines, independent cancellation, provider terminal validation, usage/accounting reconciliation and authorization. No live provider invocation or release capability is claimed. |
| Newer normative manifest | UNVERIFIED | The component declares Specification 4.8.1 and the currently admitted DevKit checks that manifest. The later normative candidate and source-based DevKit manifest do not by themselves authorize higher declarations. |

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
