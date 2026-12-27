# Quality disposition: Service Client 5.2.0 target

This is a candidate evidence record, not an admission certificate. The package
retains its declared Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2
until the applicable independent admission requirements are satisfied.

## Provenance

The runtime under review is commit
`988916797339ffec710f15a5060443f3f1707ade`, tree
`9d2cfc50dadaf80671406f691bf1b9115f02e3ae`.
It includes the stacked POST and stream-policy changes (#15 and #16).
The current review authority is Specification 4.10.3. The signed and attested
DevKit v1.14.0 PHAR, SHA-256
`02abb14ae870e1a0c11c337f031057e48ac8541bba5bc97f5600d2f0f260e86b`,
bundles Specification 4.10.1; no threshold is reduced.

## Runtime evidence

| Control | Result | Evidence |
| --- | --- | --- |
| Quality | PASS | 482 tests, 4560 assertions; style, PHPStan max and Psalm 1 passed on PHP 8.4.29 |
| Mutation | PASS score; anomalies recorded | 1246 mutants, 1222 directly killed, 20 escaped, 2 errors and 2 timeouts; MSI 98.39%, 100% mutation code coverage |
| Line coverage | PASS | PCOV 781/787 lines (99.24%), 205/210 methods |
| Branch/path coverage | BLOCKED | Real Xdebug 3.4.5 instrumentation exited 11, including retry with PCOV unloaded and a 1 GiB memory limit; no branch percentage claimed |
| Complexity | PASS | 228 methods, no breaches; three soft public-method-count warnings |
| Algorithmic audit | PASS | 48 files, no findings |
| Documentation | PASS for automated checks | Verification, lint, references and examples; one runnable and four illustrative examples |
| Fail closed | PASS | 71 tests, 178 assertions |
| Ordinary dependency audits | PASS | Both locked dependency audits; SBOM generated |
| Measured performance | PASS | 86053747 OPcache instructions (+0.2244%); 72944431 JIT instructions (+0.0906%); unchanged 1% tolerance and zero GC |
| Unified G6 | BLOCKED pending hosted exact candidate | Four local providers complete with zero findings; two isolated Composer audits blocked by DNS |
| Remote CI | Pending exact final candidate | Revalidate PHP 8.4 and 8.5 on the final revision |

The measured lane uses the authorized signed v5.1.1 reference recalibration,
not a candidate-derived baseline. Receipt SHA-256:
`2f25ca2ec1035f30f9b01516c6cd3b46d8a01b20df19da16e406a45d57da0510`.
The mutation anomalies are the known Retry response-discard/inverted-loop
memory exhaustion and removed-return timeout cases, not new anomalies.
They are recorded rather than silently reclassified as direct kills.

The earlier hosted G6 proof for commit
`1c570f667c208e0c7da7f634c4bf735c4bbd7627` completed all six providers,
verified against its own source and receipt digest
`658b8be61831376dad20148914d33e29667fda33af8a989808f6b33faeb51974`.
This is evidence of the runner, not admission of a successor. Exact final
candidate hosted G6 and evidence validation remain required.

## Admission disposition

G1 remains incomplete because branch coverage and G6 have not been established
on the final revision. G2 documentation review, G3 independent no-P0 review,
and G4/G5 applicable rule and architecture disposition must be independently
completed; automated checks alone do not replace that review. The current
exception compatibility provisions are disclosed in ADR-012 and require review
against the applicable current rules. No updated conformance declaration,
signed tag or release admission is asserted by this document.

The security policy and ASVS component scope are maintained in [SECURITY](../../SECURITY.md).
A Service Client library does not establish the security of its host application.
Provider-level absolute deadlines, independent cancellation, terminal validation
and accounting are outside ADR-013; see [POST admission boundaries](POST-STREAM-ADMISSION.md).

Evidence in this record describes the exact runtime revision above. Changes to
the documentation following that revision require fresh candidate-bound gates
and independent admission, not automatic transfer of evidence.
