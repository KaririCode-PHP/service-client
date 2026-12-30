# QD-V4111-COMPLIANCE: kariricode/service-client

Quality record of version 6.1.0 against KaririCode Specification 4.11.1 (§29.4).
The gates ran on 2026-12-29 on revision [`fcdfbdd3e`](https://github.com/KaririCode-PHP/service-client/commit/fcdfbdd3e627f597a571ab694fa976a026aeac0d),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 112 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 269 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 65 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | service-client-call: 77,937,749 opcache (-9.23%), 65,749,433 jit (-9.78%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 835 tests, 7,850 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.79% (937 of 939), domain 99.72% (713 of 715); branches: 95.59% (996 of 1,042), domain 95.20% (872 of 916) (a lower bound: 8 tests that Xdebug cannot follow in a useful time left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 94%, 1,556 mutants, 90 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 232 tests, 6,214 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 361 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 61 run, 4 illustrative | pass |

The one warning of `kcode spec:check` says that this DevKit carries the rules of Specification 4.11.0. Version 4.11.1
changes no rule for this library: it adds the transition to Contract 3.0 (§32.4) and says how that package proves that
mutation does not apply to it.

## Reproduction

[CI run 52599626756](https://github.com/KaririCode-PHP/service-client/actions/runs/52599626756) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.29, the build of the baseline.

The same lanes in 5.1.1, counted with the same image:

| Lane | 5.1.1 | 6.1.0 | Change |
|---|---:|---:|---:|
| `service-client-call`, OPcache | 89,120,421 | 77,939,085 | −12.5% |
| `service-client-call`, JIT | 75,192,433 | 65,750,433 | −12.6% |

## Not automated

An independent reviewer decided these gates on 2026-12-29, on revision
`fcdfbdd3e627f597a571ab694fa976a026aeac0d`. The reviewer is an AI agent (Claude) that wrote
none of the changes, apart from the wording of the corrections it asked for. Another such agent had
reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | The sentences under Compatibility in the README and in the changelog were checked with runs of 6.0.0 and of this commit: an answer with more than 256 KiB before its body was returned by 6.0.0 and is refused here with SC_6422. A minor version that names this exception fits section 32.3 of the Specification. The decision holds with the corrected cost in ADR-015 that this review handed in. |
| G3: a manual review for P0 issues | Accepted, no P0 | Every class that reads a socket was read completely. A status line, a header line, header lines, folded lines and interim answers without an end were each refused with SC_6422 after 262,144 bytes. GET, POST, HEAD, GraphQL and both kinds of event stream failed in this way against such a server, after one connection and without a repeat. For 6,000 random header sections under the limit, and in 20 cases of pauses and cuts, this commit and 6.0.0 gave the same results. |
| G4: the declared levels have evidence | Accepted | ARFA level 1 and ASVS level 2 still fit, because the change adds a refusal and no dependency or shared state. Row V15.2.2 of the ASVS map still said that response headers have no limit; the decision holds with the corrected row that this review handed in. |

The decision covers the commits after that revision as well: they add 5 corrections of documents in the reviewer's own words and this record,
and change nothing else.

The review ran on PHP 8.4.21 for Linux with servers on the same machine and plain HTTP; TLS was not tried again. It did not repeat the whole test suite, the mutation tests or the benchmarks. The new limit counts bytes and not time: as the README says, a read timeout bounds silence and not the length of a call, so a caller still supervises long calls. The limit has no option.
