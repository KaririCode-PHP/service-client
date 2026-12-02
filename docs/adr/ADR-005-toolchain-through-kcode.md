# ADR-005: Quality Gates through KaririCode Devkit, with the Root Configs

## Status

Accepted; amended 2026-12-02 (KaririCode Devkit 1.3.1) — V4.0.1

## Date

2026-11-28

## Context

The 4.0.1 tarball did not install: it required `kariricode/contract`
^4.0, a line that was never published (the contract is at 2.x), and used
no type of it. It shipped a PHPUnit config with one suite and no
PHPStan, Psalm, style, mutation or security config; its tests covered
the interceptors and values, not the transports. The repository was
empty.

KaririCode Specification V4.3.3 §29.1 names eight gates: the tests, the
conformance suite, PHPStan at level max, Psalm at error level 1, PER
Coding Style, the §13 complexity budgets (cyclomatic ≤ 10, cognitive ≤
15, nesting ≤ 3, parameters ≤ 4), mutation testing with MSI ≥ 80, and
security. The ecosystem runs them through KaririCode Devkit: kcode 1.2.x
installs the versions pinned in `devkit.php` into `.kcode/`, with a lock
of its own, and runs the configs a component commits when `devkit.php`
sets `'root_configs' => true`.

### Prior Art

- KaririCode Devkit 1.2.2 (`kcode init`, `kcode test`, `kcode run`).
- kariricode/configurator ADR-009, kariricode/runtime ADR-007 and
  kariricode/dotenv ADR-009: the same move, with the shared
  `tools/complexity.php`, `tools/sbom.php` and secret scan.

## Decision

| Item | Before | Now |
|---|---|---|
| Runtime | `kariricode/contract` ^4.0, unpublished and unused | `kariricode/contract` ^2.11 (the bridges' Resilience interfaces, the exception families) and `kariricode/exception` ^2.0.2 (the family bases) |
| Tools | none | `devkit.php`: PHPUnit 11.5.56, PHPStan 2.3.7 with phpstan-strict-rules 2.1.2, phpstan-phpunit 2.1.4 and tomasvotruba/cognitive-complexity 1.2.0, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5 |
| `composer.lock` | none | committed, resolved from Packagist with a clean Composer home; `export-ignore` |
| Suites | one | unit, integration (the transports against PHP's built-in web server, started by the tests) and conformance; warnings, notices, deprecations and risky tests fail |
| Style | none | PER Coding Style 3.0 (`@PER-CS3.0`), the version php-cs-fixer implements of the 3.1 the Spec pins (E-046), on `src`, `tests` and `tools` |
| PHPStan | none | level max on `src` and `tests`, with the strict, PHPUnit and cognitive rules |
| Psalm | none | error level 1 on `src`, no baseline, no suppression, `#[\Override]` required |
| Complexity | none | `kcode complexity` over `src`, with an empty baseline |
| Mutation testing | none | `composer mutation` through kcode: MSI ≥ 80 and covered MSI ≥ 80 |
| `composer security` | none | `composer validate --strict`, the audit of the runtime lock and of `.kcode/composer.lock`, the secret scan and its self-test |
| CI | none | the gates on PHP 8.4 with pcov, kcode pinned by version and SHA-256, actions by commit SHA; the suites on PHP 8.5 with the lowest versions the constraints allow; dependency review on pull requests |
| `extra` | `arfa` with `SC-6000-6099` | `kariricode`: `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` SC 6400–6499 (ADR-006); `branch-alias` `4.x-dev` |

The first measurement of the tarball's code with these configs found 38
PHPStan reports on `src` (14 closure types in docblocks that did not
match their `\Closure` parameters, 9 arguments and returns of the wrong
type), 70 Psalm errors (23 missing `#[\Override]`, 18 untyped values from
request metadata and decoded bodies, 14 of the same docblock
mismatches), 26 of 53 files off PER-CS 3.0 and 4 breaches of §13
(`SseTransport::stream()` at cyclomatic 14 and nesting 4,
`HttpTransport::send()` at 13, `RetryInterceptor::__construct()` with 6
parameters). The rework of ADR-006 to ADR-009 removes them rather than
baselining them: the HTTP stream and the SSE interpretation became their
own classes, the backoff settings a value.

The conformance suite exempts from the named-arguments rule (§30) the
calls of a callable the application supplies — the gRPC invoker, the
span and metric recorders — whose parameter names the package cannot
know.

Amended 2026-12-02: the complexity check, the secret scan and the SBOM
run from KaririCode Devkit 1.3.1 (`kcode complexity`, `kcode secret:scan`,
`kcode sbom`), which ships them since 1.3.0. The copies in `tools/` are
gone, `tools/complexity-baseline.json` lists the accepted breaches, CI
pins kcode 1.3.1 by version and SHA-256, and the tool versions pinned in
`devkit.php` do not change.

## Consequences

### Positive

- The package installs, and runs the same gates, commands and versions
  as the other components; both locks are audited.
- The transports are tested over real HTTP in CI, not only through
  doubles.

### Negative

- `composer install` alone does not bring the tools; contributors
  install kcode once (CONTRIBUTING.md).
- The integration suite starts PHP's built-in web server; it needs a
  free local port and `proc_open`.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Wait for a `kariricode/contract` 4.x | nothing plans it; the published 2.x line has every type the package uses |
| Tools in `require-dev` | their dependencies enter the component's lock and audit surface |
| Test the transports against doubles only | the defects ADR-008 records live in PHP's stream wrapper: redirects, timeouts, headers |
| Baseline the §13 breaches | each split also fixed a defect of the code it touched |

## References

- KaririCode Specification V4.3.3 §13, §19, §24, §25, §29, §30, §31, §32; errata E-045, E-046.
- KaririCode Devkit 1.3.1: https://github.com/KaririCode-PHP/devkit/releases/tag/v1.3.1
- kariricode/configurator ADR-009, kariricode/runtime ADR-007.
- ADR-006, ADR-008, ADR-009.
