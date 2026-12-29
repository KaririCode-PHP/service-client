# QD-V4110-COMPLIANCE: kariricode/service-client

Quality record of version 6.0.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`c0129155f`](https://github.com/KaririCode-PHP/service-client/commit/c0129155f31226efe6081b5e01407914667c70df),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The next commit adds these results and changes nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 112 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 268 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 65 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | service-client-call: 77,937,749 opcache (-9.23%), 65,749,433 jit (-9.78%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 825 tests, 7,808 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.78% (926 of 928), domain 99.72% (706 of 708); branches: 98.82% (918 of 929), domain 98.76% (794 of 804); counted on a copy of `src/` in which the 43 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 94%, 1,534 mutants, 92 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 232 tests, 6,197 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 354 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 61 run, 4 illustrative | pass |

## Reproduction

[CI run 52435861188](https://github.com/KaririCode-PHP/service-client/actions/runs/52435861188) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`. Xdebug 3.4.5 had one correction there, a bounds check that it lacks when a generator resumes and without which it can end the process.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.29, the build of the baseline.

The same lanes in 5.1.1, counted with the same image:

| Lane | 5.1.1 | 6.0.0 | Change |
|---|---:|---:|---:|
| `service-client-call`, OPcache | 89,120,421 | 77,939,085 | −12.5% |
| `service-client-call`, JIT | 75,192,433 | 65,750,433 | −12.6% |

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`c0129155f31226efe6081b5e01407914667c70df`. The reviewer is an AI agent (Claude) that wrote
none of the source code. It wrote the wording of the corrections that it asked for (commit 9741ea2) and
one test file (commit c012915), and the coordinating agent read both line by line. Another such agent had
reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | This review read the 6.0.0 section of the changelog as a user of 5.1.1 would, and compared it, the README, SECURITY.md, CONTRIBUTING.md, SPEC-001 and the migration record with the code and with what differs from 5.1.1: public types, exceptions and codes, accepted settings, the request on the wire and the answers that are refused. It had the changelog name three small changes of behaviour, the new classes for event streams, the cost of an event stream and what the instruction count covers; the README list the main breaks with 5.x; and the migration record name Exception 3 and the replacements of four removed factories. |
| G3: a manual review for P0 issues | Accepted, no P0 | No critical defect is known at this commit. One source file has changed since the last complete review: the client puts the interceptors of each service together when it is built, and copies a request once. About 6,000 random clients with 48,000 calls, streams and channel openings ran the same interceptors, in the same order, on the same requests, as 5.1.1 did, and so did calls made inside interceptors, streams read in turns and calls in fibers. The strongest probe of the earlier review, 200 answers that are complete, cut, stalled or malformed, over TCP and TLS, gave the same results at this commit. |
| G4: the declared levels have evidence | Accepted | ARFA 1.3 level 1 and ASVS 5.0 level 2 agree in composer.json, README and SPEC-001, and the package runs under PHP-FPM without a runtime of its own. The two rows of the ASVS map that rest on the changed source file, credentials per service and endpoints that a request cannot replace, were checked again and hold; every test that the map names exists, and the 354 tests of the fail-closed group pass. |

This review covers the commits after the last complete review and the list of changes since 5.1.1. It did not repeat mutation testing or the full instruction gate, which run in the pipeline, and it ran on PHP 8.4.21 with servers on the same machine, not against a real service, a gRPC library or a WebSocket library. The reviewer wrote the tests for the part of the last change that no test covered, the order of a service's own interceptors and the complete request that a transport receives; they were committed unchanged, and the reviewer then checked the commit. Five follow-up points, three of them limits that the documents name, are kept in a public issue.
