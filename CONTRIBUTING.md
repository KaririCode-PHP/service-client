# Contributing to KaririCode Service Client

Part of the KaririCode Framework. Contributions follow **ARFA 1.3 (Level 1)**
and the **KaririCode Specification V4.11.1**. A pull request is mergeable only
when `composer check` passes.

## Requirements

- PHP 8.4+ and Composer 2; `proc_open` and a free local port for the
  integration suite, which starts PHP's built-in web server
- [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`), the
  release that `.github/workflows/ci.yml` pins by version and SHA-256; pcov or
  Xdebug for mutation testing

```bash
git clone https://github.com/KaririCode-PHP/service-client.git
cd service-client
composer install     # the runtime dependencies, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/ (ADR-005)
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
```

## Quality Gates

| Gate | Command | Must report |
|---|---|---|
| Tests | `composer test` (`kcode test --testsuite=unit` for one suite) | OK, no warnings, notices, risky tests or deprecations |
| Conformance | `composer test-conformance` | OK |
| PHPStan, level max, strict and PHPUnit rules, cognitive complexity ≤ 15, `src` and `tests` | `composer phpstan` | `[OK] No errors` |
| Psalm, error level 1 | `composer psalm` | `No errors found!` |
| PER Coding Style | `composer cs-check` (`composer cs-fix` to apply) | 0 files to fix |
| Complexity (§13) | `composer complexity` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4; `tools/complexity-baseline.json` may only shrink |
| Mutation testing | `composer mutation` | MSI ≥ 80 and covered MSI ≥ 80 |
| Security | `composer security` | valid manifest and lock, no advisories in either lock, no secrets, the `fail-closed` tests OK |
| SBOM | `composer sbom` | CycloneDX 1.5 written to `sbom.cdx.json` |

A surviving mutant is either killed with a test or documented as equivalent
in the quality record of the version ([docs/quality](docs/quality)).

## Code Standards

1. `declare(strict_types=1)` in every file; one class, interface, enum or
   trait per file.
2. Concrete classes are `final`; values are `final readonly`.
3. No `toArray()`/`fromArray()`/`jsonSerialize()`, no getters without logic
   (public readonly properties instead), no Manager/Helper/Util names.
4. No global or static mutable state: a long-running worker builds its
   client once and serves many requests with it. State that must live
   across calls (a circuit, a token bucket) lives in the interceptor
   instance and reads a monotonic clock.
5. Nothing from a request reaches the wire unchecked: header names are
   tokens, values carry no control characters, methods are tokens, paths
   carry no spaces or controls (ADR-008).
6. A transport never follows a redirect and verifies TLS peers.
7. Every exception extends a family base of `kariricode/exception`,
   implements `Exception\ServiceClientException` and carries a code from
   block 6400–6499 (ADR-006); `src` throws no SPL exception.
8. No secret leaves the process in a message: an exception names
   services, headers, methods and statuses, never a header value, a
   payload, a body or a URL.
9. A retry repeats only what is safe to repeat (ADR-009).

### Documentation

- Every type has a docblock with its role, preconditions, thread safety,
  side effects, an example and references (Spec V4.11.1 §17).
- No tautological docs ("Gets the…", "Executes the…", "Represents a…") and
  no `{@inheritDoc}`.

### Testing

- Every behaviour change comes with a test; every bug fix with a regression
  test that fails on the previous code.
- Unit tests isolate one class with the doubles in `tests/Unit/Double`;
  integration tests run the transports against PHP's built-in web server
  (`tests/Fixture/server.php`); the conformance suite checks the ARFA 1.3
  and Spec rules a tool can check.
- Build exceptions inside a test, not in a data provider, so mutation
  testing attributes their messages to it.

## Architecture Decisions

Read `docs/adr/` before structural changes. New decisions get an ADR named
`ADR-NNN-title.md` with the sections Status, Date, Context (with Prior
Art), Decision, Consequences (Positive, Negative), Alternatives Considered
and References.

## Pull Request Process

1. Branch from `main`.
2. Write the failing test first.
3. Implement, then run `composer check`.
4. Add an entry under `[Unreleased]` in `CHANGELOG.md`.
5. Reference the ADRs and SPEC sections your change touches.
