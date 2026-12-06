# QD-V433-COMPLIANCE: kariricode/service-client 4.0.1

- **Status: PASS** (automated gates)
- **Date:** 2026-11-28
- **Component:** kariricode/service-client 4.0.1; kariricode/contract ^2.11 (2.12.1 locked); kariricode/exception ^2.0.3 (2.0.3 locked)
- **Standards:** KaririCode Spec V4.3.3 §29 (gates) and §32 (supply chain); ARFA 1.3 level 1 (Structural); OWASP ASVS 5.0 level 2
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

Every automated gate of §29.1 passes, locally (§1) and in CI: run
[46138223167](https://github.com/KaririCode-PHP/service-client/actions/runs/46138223167)
passed the gates on PHP 8.4.28 and the suites on PHP 8.5.13 with the lowest
dependencies (kariricode/contract 2.11.0, kariricode/exception 2.0.2), at
`cc745bd`. The run before it, at `ef7f073`, failed the suites on PHP 8.5:
`DATE_RFC7231`, read by RetryInterceptor, is deprecated in 8.5, and
`cc745bd` replaced it with its own format. The status turns FAIL if a
gate fails. PASS covers the automated gates (G1, G4, G5, G6); G3 needs a
second reviewer (§8). No score is
assigned (E-006). This is the first quality record of the package: the
4.0.1 tarball shipped 57 unit tests and no other gate.

Toolchain amended 2026-12-02: the complexity check, the secret scan and
the SBOM run from KaririCode Devkit 1.3.1 (`kcode complexity`,
`kcode secret:scan` with its self-test, `kcode sbom`), and CI pins kcode
1.3.1 by version and SHA-256. The copies in `tools/` are gone; the tool
versions pinned in `devkit.php` do not change.

## 1. Gates (Spec V4.3.3 §29.1)

Measured locally on 2026-11-28 (§2). CI reported the same tests (343,
3,757 assertions) and the same mutation run (968 mutants: 947 killed,
1 timed out, 20 escaped).

| Gate | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Tests | `composer test` | all pass, no warning, notice, deprecation or risky test | 343 tests: unit 296, integration 20 (the transports and a whole client against PHP's built-in web server), conformance 27 | pass |
| Conformance | `composer test-conformance` | all pass | 27 tests: `ArfaConformanceTest` 24 (22 rules and 2 documentation checks, §3), `CodeBlockRegistryTest` 3 | pass |
| PHPStan | `composer phpstan` | level max on `src` and `tests`, strict and PHPUnit rules, cognitive complexity ≤ 15 | 0 errors | pass |
| Psalm | `composer psalm` | level 1 on `src`, no baseline | 0 errors, no suppression; `#[\Override]` required | pass |
| Coding standard | `composer cs-check` | PER-CS (E-045, E-046) | 0 of 79 files to fix | pass |
| Complexity | `composer complexity`, `composer phpstan` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 per method of `src`; cognitive ≤ 15 (§13) | 170 methods; no accepted breach (empty baseline) | pass |
| Mutation | `composer mutation` | MSI ≥ 80 and covered-code MSI ≥ 80 (§19.4) | 968 mutants: 947 killed, 1 timed out, 20 escaped; MSI 97.93 %, covered-code MSI 97.93 %; mutation code coverage 100 % (§7) | pass |
| Security | `composer security` | valid manifest and lock, no advisory, no secret | manifest and lock valid; no advisories in the runtime lock or in `.kcode/composer.lock`; secret scan 0 findings (self-test ok) | pass |

Line coverage of `src` by the unit and integration suites is 99.47 % (562
of 565 statements; PCOV, `phpunit --coverage-clover`); §29.1 sets no
coverage budget, mutation testing is the gate (§7). The three statements
left are defensive branches for input PHP's http wrapper does not
produce: a `wrapper_data` entry that is not a string, a response header
line without a colon, and `stream_get_contents()` returning false.

`composer sbom` writes a CycloneDX 1.5 document with 2 runtime components
(kariricode/contract 2.12.1, kariricode/exception 2.0.2).

## 2. Environment and Metadata

| Item | Value |
|---|---|
| Runtime | PHP 8.4.28 CLI, PCOV |
| Toolchain | KaririCode Devkit 1.2.2 with the root configs (ADR-005): PHPUnit 11.5.56, PHPStan 2.3.7 with phpstan-strict-rules 2.1.2 and phpstan-phpunit 2.1.4, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5, tomasvotruba/cognitive-complexity 1.2.0 |
| Lock | `composer.lock` resolved from Packagist with a clean Composer home; no path repository |
| `extra.kariricode` (gate G4, errata E-044) | `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` SC 6400–6499 |
| Error codes | `ScCode`, 17 codes in 6401–6491, prefix SC; the installed kariricode/exception 2.0.3, the lowest version allowed, lists the block as claimed, with its codes (§8) |

## 3. Conformance Rules (§29.2)

`tests/Conformance/ArfaConformanceTest.php`; all 24 pass.

| Rule | Reference |
|---|---|
| Every source file is strict and declares exactly one named type | §25, PSR-4 |
| Docblocks meet the five comment criteria (C1 summary; Preconditions, Thread-safety, Side effects, Example, References) | §17 |
| Section markers are 72 columns wide (sources and tests) | §25 |
| Concrete classes are final | §5 |
| Values (`ValueObject/`) are final readonly | §5.2 |
| Readonly classes declare no property hooks, nor `readonly` again inside | E-040 |
| Class constants are typed | §25 |
| Inheritance inside the package is at most two levels deep | §18 |
| No type keeps mutable static state | §5 |
| Names and methods avoid the forbidden patterns (Interface suffix, Manager/Helper/Util, toArray/fromArray/jsonSerialize, magic accessors) | §18, E-001 |
| Public methods are not bare getters (no parameter) or setters (one parameter) | §18 |
| Regular expressions anchor the end with `\z`, never `$` | §24 |
| Call sites with three or more arguments name them (the printf family and calls of a callable the application supplies are exempt, §6) | §30 |
| Contracts are interfaces | §5, §31 |
| Enums are pure unless an external contract reads the value (`ScCode`), with the justification written down | E-003 |
| Every directory is a namespace segment | PSR-4 |
| Error codes are unique and inside the reserved block | §8 |
| Exceptions are built only by their named constructors; nothing throws an uncoded exception | §8 |
| Every concrete exception belongs to exactly one contract family, implements the package marker and extends a kariricode/exception base | §8.4 |
| `composer.json` declares the ARFA, ASVS and Spec versions and the code range; runtime dependencies are PHP, kariricode/contract and kariricode/exception | §29.3 G4, E-044, §31 |
| `composer.json` exposes the eight quality gates | §29.1 |
| Supply chain is pinned: lock committed, CI actions by commit SHA | §32 |

Two further tests check the documentation: 9 ADRs with the seven
canonical sections, this record's status line, the SECURITY.md sections
and the CHANGELOG headings; and that the README, SECURITY.md,
CONTRIBUTING.md, the ADRs, the SPEC, this record and the sources cite
Spec V4.3.3. CHANGELOG.md keeps the record of the tarball's own review.

`CodeBlockRegistryTest` checks that `ScCode` is a valid code table, that
the installed CODE-BLOCKS.md leaves 6400–6499 and the prefix SC to this
package (and, where it lists the block, that the row matches), and the
documented sub-ranges.

## 4. Error Model (§8)

Every exception implements the marker `ServiceClientException`, which
declares `$errorCode`, and extends the kariricode/exception base of its
family (ADR-006): `ConfigurationException` (Configuration; 6401, 6402,
6490, 6491), `TransportException` (Runtime; 6410, 6411, 6420–6422, 6460),
`UpstreamErrorException` (Runtime; 6423, internal to
CircuitBreakerBridge), `CircuitOpenException` (Runtime and the contract's
`CallNotPermittedException`; 6440), `ResponseException` (Protocol; 6430)
and `RequestException` (Validation; 6431, 6470–6472). `getCode()` is the
`ScCode` number; messages start with `[SC_<code>]`, quote service and
header names, and carry no header value, payload, body or URL. The
tarball's 6000–6099 belong to kariricode/database; no release threw
them, so the codes moved before the first coded release.

## 5. Security Controls (ASVS 5.0, level 2 declared)

| Control | Test |
|---|---|
| Header names and values are validated; values are not echoed | `ServiceRequestTest::testRejectsHeadersThatCouldInjectALine`, `AuthInterceptorTest::testACredentialWithALineBreakIsRejectedWithoutBeingEchoed` |
| Methods and paths are validated before connecting | `Unit\Transport\HttpTransportTest` |
| Redirects are returned, not followed | `Integration\HttpTransportTest::testARedirectIsReturnedNotFollowed` |
| Failures name the cause, not the URL | `Unit\Transport\HttpTransportTest::testARefusedConnectionNamesTheCauseButNotTheUrl` |
| Timeouts on headers and bodies; a size limit | `Integration\HttpTransportTest`, `Integration\SseTransportTest` |
| Retries repeat only what is safe | `RetryInterceptorTest::testRepeatsOnlyWhatIsSafeToRepeat`, `testATimeoutOfAPostIsNotRepeated` |
| Secrets stay out of stack traces | `AuthInterceptorTest::testSecretsStayOutOfStackTraces` |
| Messages cannot forge log lines | `ExceptionTest::testQuotedNamesCannotForgeALogLine` |
| Endpoints cannot change the URL's authority | `ServiceEndpointTest::testRejectsWhatCannotFormAUrl` |
| No secrets committed | `kcode secret:scan` and its self-test |

SECURITY.md keeps the threat model, the residual risks and the
supply-chain controls.

## 6. Judgment Calls

| Topic | Decision | Reason |
|---|---|---|
| Exception families | Configuration for unknown services and settings; Runtime for transport failures and open circuits; Protocol for undecodable responses; Validation for requests that cannot be sent | an unknown service is a deployment error (500, no retry); a bad header is the caller's input (ADR-006) |
| Code block | 6400–6499, the registry's proposal (codes shifted by 400) | the tarball's block belongs to kariricode/database |
| Redirects | returned, not followed | the stream wrapper sends the original headers to any origin (ADR-008) |
| Retries | 429 and 503 for any request; 500, 502, 504, connection failures and timeouts only for idempotent methods or an Idempotency-Key | a POST that timed out may have been processed (ADR-009) |
| Timeout detection | a stream that failed after at least 95 % of its timeout, or whose read timed out, is a timeout | the wrapper reports a header timeout as "HTTP request failed" |
| Response size | refused above 16 MiB by default | an unbounded body exhausts the worker; the limit is a constructor option |
| String payloads | application/octet-stream unless the request sets Content-Type | the tarball labelled any string JSON |
| AuthenticatorBridge | removed; `AuthInterceptor::fromTokenSource()` refreshes on 401 | kariricode/authenticator issues no tokens (ADR-007) |
| §30 and callables | calls of a callable the application supplies are exempt | the package cannot know their parameter names |
| PER-CS 3.1 | checked with `@PER-CS3.0` | PHP-CS-Fixer 3.95 implements 3.0 (E-046) |

## 7. Mutation Testing

Infection 0.35.5 with `infection.json5`: every default mutator on `src`,
the unit and integration suites, only the test cases that cover each
mutant, a 5 s time-out.

| Run | Since the previous run | Mutants | Escaped | MSI | Covered-code MSI |
|---|---|---|---|---|---|
| 1 | first measurement, after the rework of ADR-006 to ADR-009 | 967 | 68 | 92.97 % | 92.97 % |
| 2 | exceptions built inside the tests instead of the data providers; tests of defaults, durations and rounding | 967 | 20 | 97.93 % | 97.93 % |
| 3 | a body that stalls, an event stream without a content type, per-service stream interceptors | 968 | 20 | 97.93 % | 97.93 % |

Run 3 is this record's: 947 killed, 1 timed out, 20 escaped; every
mutant is covered by a test. The time-out removes the `return` after a
custom sleep, so the real `usleep()` runs as well. The escaped mutants,
by file:

| File | Escaped | What they change, and why no test sees it |
|---|---|---|
| `Interceptor/LoggingInterceptor.php` | 5 | the millisecond divisor off by one and the rounding of the duration (floor, ceil, one decimal): the logged duration of a real call cannot be predicted to that precision |
| `Interceptor/RetryInterceptor.php` | 5 | the base delays of `conservative()` and `aggressive()` off by one (a test would wait real, jittered time), and the `(int)` cast of a Retry-After of digits, which PHP converts the same way (equivalent) |
| `Interceptor/CircuitBreakerInterceptor.php` | 4 | the `(float)` cast of `hrtime()` before a float division (equivalent), `max(0, …)` for the seconds left, which are above zero whenever it runs (equivalent), and the half-open count set one higher or lower, which reaches the threshold on the next failure either way (equivalent) |
| `Integration/ObservabilityBridge.php` | 2 | the millisecond divisor off by one |
| `Transport/GrpcTransport.php` | 2 | the millisecond divisor off by one |
| `Interceptor/RateLimitInterceptor.php` | 2 | the `(float)` cast of `hrtime()` (equivalent) and the refill after a wait, which the next refill makes up with the same elapsed time (equivalent) |

## 8. Open Items

| # | Item | Closes when |
|---|---|---|
| 1 | G3: independent review for P0 findings | a second reviewer signs off |
| 2 | Closed 2026-12-06: kariricode/exception 2.0.3 lists SC 6400–6499 as claimed, with its codes; `composer.json` requires ^2.0.3, the lock holds 2.0.3, and `CodeBlockRegistryTest` requires the claim (the runs cited above used 2.0.2) | closed |
| 3 | gRPC streaming and bidirectional transports, and a WebSocket implementation, are left to the application (GrpcTransport is unary; WebSocketTransport takes a factory) | a transport package provides them |
| 4 | Escaped mutants (§7) | each is killed by a test or stays documented as equivalent |
