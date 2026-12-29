# Migration to 6.0.0 and verification of the strict exception shape

To upgrade from 5.x, read *Contract impact* and *Consumer migration* below, and
the breaking changes in the [CHANGELOG](../../CHANGELOG.md). The other sections
record how the change was verified before the release; where they say
"candidate" or "successor", they describe the state on the day they were written.

The maintainer approved the change on 2026-12-27. It starts from the unchanged POST/stream-policy PR #16
candidate `1ac6b0d427e36bacb2b6273d65ed61983139def2`. The 5.2.0 draft
is preserved. ADR-012 deferred these incompatible changes to the next major.
Specification 4.10.3 §8.4 and §29.2 require the strict shape now.
The current candidate uses signed and admitted DevKit 1.14.1, source
`decce333679bd497bd8e916c769007d1a982f56b` and PHAR SHA-256
`1a2d56325b0b4e39a29f942567ea176c87094dc2cbdd945f2d447c1bf269d62b`,
verified against the exact CI workflow attestation. Its bundled manifest
is Specification 4.10.3. The historical package declaration is not elevated
by a toolchain pin alone.

## Contract impact

- Four deprecated public constructors disappear, and eight deprecated
  caller-authored or redundant named factories disappear.
- Fourteen new concrete classes split the three multiple-code groups.
  Each factory binds a single constant SC code in its private constructor.
  The previous group names are retained as marker interfaces, so existing
  catch clauses remain effective; they cannot be constructed. Catch the
  specific class for its typed details. No code is recycled or reassigned.
- `ResponseException` retains its code and name but adopts the Runtime family
  directly. A catch of the legacy Protocol family no longer catches this
  upstream fault. This removes the ADR-011 transitional compatibility.
- Retry now catches the exact final connection-failed and timeout types, not
  arbitrary exceptions claiming their code. Existing retry restrictions and
  status-code handling remain unchanged.

## Consumer migration

6.0.0 requires `kariricode/exception` ^3.0. The tables below name the changes of this
package; what changes in `kariricode/exception` itself is in its
[upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).

| Previously called | Replacement |
| --- | --- |
| `ConfigurationException::serviceNotFound` | `ServiceNotFoundException::serviceNotFound` |
| `ConfigurationException::transportNotFound` | `TransportNotFoundException::transportNotFound` |
| Configuration setting factories | `InvalidConfigurationException`, same named factory |
| Endpoint factories | `InvalidEndpointException`, same named factory |
| `TransportException::timeout` | `TimeoutException::timeout` |
| Connection opening factories | `ConnectionFailedException`, same named factory |
| Transport operation factories | `TransportErrorException`, same named factory |
| `TransportException::streamRejected` | `StreamRejectedException::streamRejected` |
| `TransportException::responseTooLarge` | `ResponseTooLargeException::responseTooLarge` |
| `TransportException::channelClosed` | `ChannelClosedException::channelClosed` |
| Header validation factories | `InvalidHeaderException`, same named factory |
| Method validation factories | `InvalidMethodException`, same named factory |
| Path validation factory | `InvalidPathException::invalidPath` |
| Payload JSON failure factory | `PayloadNotEncodableException::payloadNotJson` |
| `RequestException::payloadNotEncodable` | `PayloadNotEncodableException::payloadNotJson(previous: ...)` |
| `RequestException::invalidHeader` | `InvalidHeaderException::headerNameNotAToken` or `headerValueHasControlCharacters` |
| `RequestException::invalidMethod` | `InvalidMethodException::methodNotAToken` |
| `ResponseException::notDecodable` | `ResponseException::bodyNotJson(previous: ...)` |
| `TransportException::connectionFailed` | `ConnectionFailedException::streamNotOpened($service, previous: ...)` |
| `TransportException::transportError` | the factory of `TransportErrorException` that names the rule, such as `bodyNotRead`; for a rule of your own transport, an exception of your own, which `CircuitBreakerInterceptor` also counts as a failure |
| `ConfigurationException::invalidConfiguration`, `ConfigurationException::invalidEndpoint` | the factory of `InvalidConfigurationException` or `InvalidEndpointException` that names the setting |
| `new ConfigurationException(...)`, `new TransportException(...)`, `new RequestException(...)`, `new ResponseException(...)` | the named factory of the concrete class that carries the same code |
| `$service`, `$protocol`, `$pattern`, `$component`, `$header`, `$seconds`, `$status` or `$limit` read after catching a group | catch the concrete class that declares the property |

A reason that PHP or another library gives belongs in the previous exception, not
in the message.

6.0.0 also refuses what 5.x accepted without doing what it said:

| 5.x | 6.0.0 |
| --- | --- |
| A response body cut before its `Content-Length` or its last chunk was returned as complete | `TransportErrorException` (6420), or `TimeoutException` (6411) when a read took too long |
| A body with two different lengths, a malformed length or a malformed chunk was returned | `TransportErrorException` (6420) |
| A body whose `Transfer-Encoding` repeated `chunked`, or combined it with a parameter or another coding, was returned | `TransportErrorException` (6420), for an event stream too |
| An answer that stopped or stalled inside its headers could be returned with status 200 and an empty or wrong body | `TransportErrorException` (6420), or `TimeoutException` (6411) when a read took too long |
| An answer with a malformed header line was a failed connection (`TransportException` with code 6410), which `RetryInterceptor` may repeat | `TransportErrorException` (6420), which it does not repeat |
| An event stream cut before its last chunk or its `Content-Length` ended like a complete one | the events that arrived, then `TransportErrorException` (6420) |
| Bytes after the stated `Content-Length` were part of the body or event stream | they are not read |
| An answer without an HTTP status was a response with status 0 | `TransportErrorException` (6420) |
| A GET event stream that stalled inside a line gave a shortened event | `TimeoutException` (6411) |
| `SseTransport` sent any other method as GET | `InvalidMethodException` (6471), unless POST is enabled |
| `INF` or `NAN` as a timeout, or as the multiplier or jitter of `Backoff` | `InvalidConfigurationException` (6490) |
| `NAN` as a setting of `CircuitBreakerInterceptor` or `RateLimitInterceptor` | `InvalidConfigurationException` (6490) |
| Over TLS, a body or an event stream without a stated length ended like a complete one when the connection broke with an error | `TransportErrorException` (6420) |
| `null` in place of a `ServiceConfiguration` meant "not configured" | `TypeError` when the client is built: leave the service out |

`RetryInterceptor` does not repeat a call that failed with 6420.

The HTTP, GraphQL and Server-Sent Events transports no longer go through PHP's
`http` stream wrapper. Check that `stream_socket_client()` is not in
`disable_functions`. A tool that replaces the wrapper, such as a test recorder,
does not see the calls: register a double of `Transport` instead.

## Check of other components before the release

All in-package source, tests and tools are migrated. Consumer integration
must be checked on their actual current branches before adoption; no inference
from prior local snapshots or absence of indexed search hits establishes
compatibility. The predecessor's admission evidence does not transfer to this
major candidate; full current DevKit gates and independent authorization remain
required.

### Observed downstream source

AI Platform PR #12 head `a5a8ce0c31b7605fd69893d254c74258d5a6ade5`
has an explicit Service Client test consumer in `tools/p4/probe.php`
(lines 158–164). Its transport catch checks the code and reads nullable
status/limit from the former group class. Before adopting 6.0.0, narrow the
branch to `StreamRejectedException` for status, `ResponseTooLargeException`
for limit, and `TransportErrorException` for transport error; preserve the
existing distinct result classifications and unknown-use accounting.
The ChatCompletions and Anthropic stream adapter classes in that revision
catch Serializer and AI Platform exceptions rather than Service Client
exception classes. Its Composer manifest does not yet make Service Client
a runtime dependency; the probe wires it directly. Revalidate the actual
probe and the downstream P4 behavior, not just the manifest.

The current remote main trees of AI Platform, Agent, Knowledge, MCP,
Framework, CLI and Examples and their open PR heads were inventoried.
Indexed code search returned no manifest matches; that absence is not
proof of no nested or unindexed consumers. Further downstream migration and
live integration tests are required before admission.

## Engineering evidence before final admission

The reconciled candidate `8dfbfa3392f835c4f1f7b0c0829506f6bdedfcbc`,
tree `c05ee2f488be7c2a5a599aa545754201bc124c79`, used the verified
DevKit 1.14.1 release. All four quality tools, 231 complexity checks (no
breaches), algorithmic audit (62 files, zero findings), specification
check (historical declaration warning), documentation gates, fail-closed
suite (72 tests, 181 assertions), secret checks and SBOM completed.

The instruction gate remained within the original 1% tolerance:
86,052,419 OPcache instructions (+0.22%) and 72,889,431 JIT instructions
(+0.02%). The recalibrated signed 5.1.1 reference was unchanged.

Genuine Xdebug 3.4.5 coverage across 12 disjoint, passing DevKit test
invocations, retaining all source files, measured 778/784 lines (99.23%)
and 794/867 branches (91.58%) overall. The complete Core, ValueObject and
Exception grouping measured 747/820 branches (91.10%); Core alone,
including transport infrastructure, measured 557/624 (89.26%). The
unfiltered combined Xdebug invocation crashed natively (exit 11); no
coverage was assumed for that execution. Coverage requires a fresh proof
on a successor, not reuse of these counts as an admission verdict.

The identical-tree local validation revision
`9fdbfa45afa930cb1876812d512767dc67d22a8f` generated 1,229 mutants,
of which 1,208 were directly killed, 20 escaped, and one timed out;
mutation code coverage was 100% and MSI 98.37%. The surviving mutations
were in existing interceptor timing, retry, gRPC and observability
behavior, not the strict exception code ownership changes. The timeout
was the existing RetryInterceptor wait-return removal. This result
does not replace exact candidate CI.

Owner-approved unified G6 and independent final review remain required.
No release or updated specification declaration follows solely from a
green development run.

The final review identified a historical KC-PERF-007 array rebuild in
HttpStream::headerLines(): its conditional expression copied the accumulated
list for each non-status response header. The strict successor replaces that
copy with an append and preserves the status-line reset. A loopback regression
checks repeated values separated by an unrelated header; the signed reference
and original instruction-gate tolerance are unchanged. The admitted auditor
missed this conditional form, which has been independently reproduced for
correction at the DevKit owner.

## Current candidate evidence — runtime 6c31989

Runtime commit `6c31989b802d8fce3763ef366b369611b68c82d3`, tree
`8847766dea6745d84b062647662c73605377c31e`, includes the header fix and
two focused successor changes. Commit `b994acb9a4109effbf9cd9844b5a04e6d144bd62`
converted all 59 public API examples to executable fenced PHP; comparison of
each changed file's PHP tokens, excluding comments and whitespace, found no
runtime changes. The final runtime candidate also changes the observability
error attribute to a stable component code or the generic external-failure
token, consistent with SECURITY.md V16.2.5. It retains callback names,
invocation order, labels, return values and original exception propagation.
The two diagnostic regression controls failed before the correction and
passed afterward (11 assertions). Callback failure handling is unchanged.

| Control | Result | Exact runtime evidence |
| --- | --- | --- |
| Quality | PASS | All four DevKit quality tools; 488 tests, 6,028 assertions |
| Complexity | PASS | 232 methods; zero breaches, existing soft warnings disclosed |
| Algorithmic audit | PASS | 62 source files; zero findings, zero baseline acceptances |
| Automated documentation | PASS | Verify, lint and references zero issues; 60 executable examples passed, four pre-existing illustrative blocks not executed |
| Fail closed | PASS | 75 tests, 187 assertions |
| Specification checker and secret controls | PASS with declaration warning | Seven checks passed, one historical version warning; secret scan zero findings and self-test passed |
| Xdebug line coverage | PASS | 785/791 lines (99.24%); domain 714/720 (99.17%) |
| Xdebug branch coverage | PASS | 799/872 branches (91.63%); domain 744/817 (91.06%); Core subset 554/621 (89.21%) disclosed separately |
| Mutation | PASS score, historical timeout disclosed | 1,240 mutants; 1,219 direct kills, 20 old escapes, one old Retry timeout; no errors/skips/uncovered; 100% mutation coverage and MSI 98.39%; all 13 new mutants directly killed |
| Instructions | PASS | OPcache 86,052,419 (+0.22%); JIT 72,890,427 (+0.02%); unchanged signed v5.1.1 reference and 1% tolerance |
| Remote CI | PASS | [Run 52121734836](https://github.com/KaririCode-PHP/service-client/actions/runs/52121734836): PHP 8.4 gates, dependency review and PHP 8.5 lowest-dependency tests |

Coverage was genuinely collected with PHP 8.4.29 and Xdebug 3.4.5 in
three disjoint DevKit suite invocations: unit (399 tests, 1,100 assertions),
integration (50, 130), conformance (39, 4,798). All three passed, and only
their actual branch/path coverage objects were merged; 62 source files were
retained. The combined process hit an instrumentation memory limit and then
a native failure; neither failed execution contributes coverage. Overall
path coverage is 355/836, separately reported without treating it as branch
coverage. Psalm's default parallel mode failed to open a local IPC socket;
the unchanged quality command passed with one allowed CPU.

### Admission disposition

- G1: runtime development checks above pass; exact final hosted unified G6
  and final evidence verification remain pending.
- G2: automated documentation checks now execute every public API example;
  independent human documentation criteria C1–C5 still require disposition.
- G3: the engineering review covered strict exception ownership, transport
  bounds, header collection, diagnostic privacy and the regression controls.
  Independent final review and no-P0 disposition remain open. This record
  does not represent a separate independent approval.
- G4/G5: historical package declarations and the strict exception migration
  remain documented. The current automatic complexity and algorithmic gates
  pass; complete applicable architecture, rules and antipattern dispositions
  require independent review. No elevated declaration is asserted.
- G6: the owner-approved hosted provider configuration must scan the exact
  final candidate and its evidence must validate. Prior successful scans
  are not transferable. Existing policy and enforcement remain unchanged.
- Release: the maintainer approved the strict 6.0.0 target, not a premature
  release. Signed artifact and exact admitted-tree requirements remain.

The release review found no open issues and three related non-obsolete PRs:
#15 (bounded POST streaming), #16 (stream policies), and #17 (strict major
candidate). They form an ancestor chain; none is discarded or silently
merged outside the final admission process. The 5.2.0 predecessor evidence
remains historical. The source commit named above is the runtime proof; this
evidence-record successor changes documentation, so automated gates and
exact candidate CI and G6 must be refreshed rather than assuming transfer.

### Final candidate review follow-up

The independent review confirmed that #15, #16 and #17 form an ancestor
chain. Retain the complete chain when integrating the approved 6.0.0 target;
no intermediate version or discarded feature is implied. The AI Platform
work branches now use strict exception catches in the P4 probe at
9a502d3be73b748a45bc8215d0fb1e2d517fa895 (PR #12),
ee939fc83b17a6e7dd0282a43367eb8ee78018be (PR #13), and
af136cb01ecfec5c9d131cfe06032d5a3f67c75f (PR #14). Source migration was
reviewed; live provider and downstream integration validation remain separate.

The follow-up fixes non-finite multiplier/jitter acceptance and integer
wraparound at the retry delay cap. Regression controls include the integer
maximum, full jitter at that limit, zero base with an overflowing exponential,
non-finite configuration and exact retry callback delivery. The strict error
code and existing public signatures are preserved. Historical runtime and
admission evidence above is not asserted for this changed candidate.

The follow-up was checked with PHP 8.4.29 and admitted DevKit 1.14.2:
498 tests / 6,054 assertions; fail-closed 86 / 209; PHPStan and Psalm pass;
233 methods, no complexity breaches; 62 performance-audited files, no
findings; 61 executable documentation examples pass, 4 illustrative;
strict Composer validation and secret scan pass. Specification verification
retains the historical declaration warning (4.8.1 versus current 4.10.3).
Mutation on the explicit-cast source: 1,258 generated, 1,234 direct kills,
21 escapes, 2 errors, 1 timeout, 100% mutation coverage and 98.33% MSI.
The single Backoff survivor (CastFloat at the exponential multiplication)
removes an explicit float cast on an integer multiplied by an already-float
exponential; PHP does the same numeric promotion. Psalm strict binary
operand mode requires the explicit cast: removing it caused CI 52217639714
to fail. The cast is retained without suppressing or excluding the mutant.
The unchanged performance reference passes: OPcache 86,052,419 (+0.2228%),
JIT 72,890,431 (+0.0165%), tolerance 1%. Exact independent G6 remains pending.

### Final runtime coverage

Commit `be19e7af79409ec4e7f0ef1197ad9e01faad0d07` (tree
`78a86f35d06e77cf638c0b18e7ec4e2779e20197`) passed 28 disjoint DevKit
1.14.2 PHPUnit invocations on PHP 8.4.29 with Xdebug 3.4.5, PCOV disabled
and branch/path instrumentation enabled. All 498 tests / 6,054 assertions
passed. The actual PHPUnit coverage objects were merged, not averaged.
Across 62 source files, 787/793 lines (99.24%) and 811/853 branches
(95.08%) executed; the domain subset (excluding Integration) measured
716/722 lines (99.17%) and 756/798 branches (94.74%). Core alone measured
499/505 lines (98.81%) and 555/593 branches (93.59%). The 363/860
executed paths are reported separately. All §19.5 coverage floors pass.
An earlier combined unit-only invocation stopped with exit code 7; no
coverage from that incomplete invocation contributes to these results.
The coverage record successor changes documentation only and must obtain
its own exact hosted CI and independent security receipt.

### Released dependency compatibility

6.0.0 requires `kariricode/exception` ^3.0 and is locked to Exception 3.0.1 and
Contract 2.17.4. The text below is about an earlier commit, which still permitted 2.x.

The runtime and coverage record above passed the exact hosted PR CI
[52222297459](https://github.com/KaririCode-PHP/service-client/actions/runs/52222297459)
at `99a64e910d6740a5994100b5f0356cb5c4f5f3be`. Exception 3.0.0 and
Contract 2.17.3 are now released. The former `^2.1` constraint would prevent
applications adopting Exception 3.0.0 from resolving Service Client 6.0.0.
The successor permitted `^2.1 || ^3.0` without removing the previous lane.
Composer 2.11.4 resolved these exact published versions in an offline
cached-metadata dry run. The dependency lock refresh changes only the
content hash, retaining Exception 2.1.10 and Contract 2.16.0.

In an isolated copy of the same tracked Service Client source, the complete
released Exception v3.0.0 (`23537b11467fea7427a03f821bc7e99fbe394862`)
and Contract v2.17.3 (`164b0efea7bbc49ad2a3996403176c5dca50af55`)
dist source trees replaced the two installed dependency directories. The
real DevKit 1.14.2 test suite on PHP 8.4.29 passed 498 tests and 6,072
assertions; PHPStan max and Psalm level 1 passed. This is a separate
source compatibility experiment, not a claim that the original lock
contains the new versions or that final G6 has passed. The previous
locked lane and exact hosted checks were still required for the successor.
