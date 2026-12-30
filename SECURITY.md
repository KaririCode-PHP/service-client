# Security Policy — kariricode/service-client

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target
level 2, and KaririCode Specification §20–§24 and §32. `composer.json`
declares both versions (`extra.kariricode`).

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Reporting a vulnerability

E-mail [security@kariricode.org](mailto:security@kariricode.org) with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities.

## Supported Versions

| Version | Status |
|---|---|
| 6.x | Supported |
| < 6.0 | Not supported |

## Threat Model

The client sends the application's requests to other services, with
the application's credentials, and hands their answers back. The
application and its configuration (endpoints, interceptors, credentials)
are trusted; request contents may come from end users; the network and
the remote services are not trusted. The threats are a request that
carries more than the application meant (injected headers or a second
request), credentials sent where they do not belong, secrets copied into
logs, a remote service that exhausts the worker (no answer, an endless
body, a failing dependency), and retries that repeat an effect.

```
application ─► ServiceRequest (validated) ─► interceptors ─► transport ─► network ─► service
                 headers, method, path         auth, retry      HTTP, SSE,         (untrusted)
                 checked here (CWE-113)        breaker, limit   gRPC, WS
                                                      ◄── ServiceResponse / coded exception
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| Header or request injection from user input | `ServiceRequest` rejects header names that are not tokens and values with control characters; `HttpStream` rejects methods that are not tokens and paths with spaces or controls (RequestException 6470–6472) | Header values may still carry text the remote service misreads; the application validates what it puts there | V1 Encoding and Sanitization, V4 API and Web Service |
| Credentials sent to another origin | Redirects are returned, not followed; credentials are added per service by `AuthInterceptor` in its `ServiceConfiguration` | Registering `AuthInterceptor` globally sends the credentials to every service (README) | V9 Self-contained Tokens, V12 Secure Communication |
| Interception of traffic | TLS peers and names are verified (`verify_peer`, `verify_peer_name`); endpoints default to TLS | Plain HTTP is used when an endpoint sets `tls: false`; a gRPC invoker or WebSocket factory chooses its own encryption; a deployment that disables verification in php.ini is outside the package | V12 Secure Communication |
| Secrets in logs and traces | Messages name services, headers, methods and statuses, never header values, payloads, bodies or URLs (PHP's warning, which holds the URL, is not repeated); `LoggingInterceptor` and `ObservabilityBridge` report stable error tokens rather than exception messages, and no headers or bodies; tokens, keys and passwords are `#[\SensitiveParameter]` | The application's own logging of requests and responses | V16 Security Logging and Error Handling |
| A remote service that never answers or streams without end | For HTTP, GraphQL and event streams, a finite positive read timeout comes from the request, service configuration or transport; unary bodies over `maxResponseBytes` (16 MiB) are refused, and so are more than 256 KiB before the body, interim answers included (ADR-015), and an answer that stops or stalls inside its headers, or before its `Content-Length` or last chunk, an event stream included (ADR-014); the configured limit must leave one representable detection byte; an explicitly enabled POST stream also requires a raw-byte ceiling (ADR-013) | The read timeout bounds silence, not total elapsed execution; GET streams have no byte limit | V2 Validation and Business Logic |
| A failing dependency taking callers down | `CircuitBreakerInterceptor` or `CircuitBreakerBridge` reject calls while a service fails; `RateLimitInterceptor` or `RateLimiterBridge` cap the rate | The built-in breaker and limiter live in process memory, per worker | V2 Validation and Business Logic |
| A retry that repeats an effect | `RetryInterceptor` repeats a possibly-processed request (500, 502, 504, timeouts, dropped connections) only for idempotent methods or with an Idempotency-Key header (ADR-009) | A 429 or 503 repeats any request, a POST without a key included, so a proxy that answers 503 after the work was done can repeat an effect (ADR-010); an Idempotency-Key helps only if the remote service honours it | V2 Validation and Business Logic |
| A malformed or hostile response | An answer without an HTTP status, with a malformed header line, or whose length or chunks have no single reading, is refused (6420), and so is an event stream with such a length or chunks; bodies are returned as strings; `json()` decodes with a depth limit and throws ResponseException (6430) on invalid JSON; event framing is parsed; the raw response must contain exactly one unambiguous event-stream Content-Type, checked before header combination | A body or an event stream with neither `Content-Length` nor chunks ends when the connection closes, so a cut there is not detected; the application interprets the data it receives | V1 Encoding and Sanitization |
| An endpoint that changes the URL's authority | `ServiceEndpoint` accepts only host names and IP addresses, ports 1–65535 and plain base paths | Endpoints come from the application's configuration or resolver | V13 Configuration |

## ASVS 5.0 requirement map

The target is level 2 (`extra.kariricode.asvs`). ASVS verifies applications, so each
row names what the package does toward a requirement and what stays with the
application; the threat model above gives the reasoning. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.3.3 data for a dangerous context | 2 | header names must be tokens and values free of control characters; methods must be tokens and paths free of spaces and controls, all before connecting (6470–6472) | validate what goes into header values | `ServiceRequestTest::rejectsHeadersThatCouldInjectALine`, `AuthInterceptorTest::aCredentialWithALineBreakIsRejectedWithoutBeingEchoed`, `aMethodThatIsNotATokenIsRejectedBeforeConnecting`, `aPathWithControlCharactersOrSpacesIsRejected` |
| V12.3.1, V12.3.3 encrypted outbound connections | 2 | endpoints default to TLS | leave `tls: true` on every endpoint; for gRPC, use TLS channel credentials in the invoker, which does not receive this setting | `ServiceEndpoint` |
| V12.3.2 certificate validation | 2 | the stream context sets `verify_peer` and `verify_peer_name` | keep verification on in php.ini | `HttpTransportTest::rejectsAnUntrustedTlsPeer` and `rejectsATrustedPeerWithAnotherName` (real loopback TLS) |
| V13.2.1 authenticated backend calls | 2 | `AuthInterceptor` adds credentials per service, from a `CredentialProvider` or `TokenSource` | register it per service, never globally | `fromProviderAsksForTheEndpointsCredentials` |
| V13.2.4 outbound allowlist | 2 | requests go to the endpoints the configuration or resolver names; `ServiceEndpoint` accepts host names, IP addresses, ports 1–65535 and plain base paths, and a request path is always joined after a `/`, so it cannot change the authority | build endpoints from configuration, never from request data | `aRequestWithoutAnEndpointMustGoThroughTheClient`, `ServiceClientTest::hostEndpointOverridesCallerSuppliedTransportMetadata`, `ServiceEndpointTest` |
| V15.2.2 resource-demanding functionality | 2 | unary HTTP uses a read timeout (30 s by default) and refuses bodies over `maxResponseBytes` (16 MiB); ADR-013 requires a host-selected raw-byte ceiling for explicit POST streams; at most 256 KiB may come before the body, interim answers included (ADR-015); GET streams have no byte limit | idle timeout inputs must be finite and positive; an idle read timeout is not an end-to-end deadline; choose a practical body/POST byte ceiling, and independently supervise time and cancellation | `aSlowAnswerTimesOut`, `aBodyThatStallsTimesOut`, `aBodyOverTheLimitIsRefused`, `unaryByteCeilingReservesTheOverflowDetectionByte`, `ResponseFramingTest::everyFramingKeepsTheByteLimit`, `headersOverTheirLimitAreRefused` and `aBodyThatStallsIsATimeout`, `HttpResponseHeadTest::aSectionWithoutAnEndIsRefusedAtTheLimit`, `InterruptedAnswerTest`; POST controls `PostEventStreamTest::exactRawByteBudgetIncludesCommentsAndFraming` and `postStreamIdleTimeoutDoesNotAdmitASecondEvent`, `FiniteIdleTimeoutTest` |
| V15.3.2 redirects | 2 | redirects are returned, not followed, so credentials never travel to another origin | follow a redirect only after checking its target | `Integration\HttpTransportTest::aRedirectIsReturnedNotFollowed` |
| V16.2.5 sensitive data in logs | 2 | messages name services, valid header names and statuses, never header values, payloads, bodies, URLs or a rejected value, and the reasons of PHP's JSON and stream functions stay in the previous exception (ADR-012); `LoggingInterceptor` and `ObservabilityBridge` report stable error tokens rather than exception messages, and no headers or bodies; tokens, keys and passwords are `#[\SensitiveParameter]` | do not log request headers, payloads or response bodies | `aRefusedConnectionChainsTheCauseButNotTheUrl`, `secretsStayOutOfStackTraces`, `jsonRejectsAnInvalidBodyWithoutRepeatingIt`, `SmallInterceptorsTest::unaryFailureDiagnosticsNeverIncludeForeignExceptionText` and `unaryFailureDiagnosticsNeverIncludeComponentExceptionText`, `BridgesTest::foreignFailureDiagnosticsAreRedactedWithoutReplacingTheFailure` |
| V16.4.1 log injection | 2 | names in messages are quoted with control characters neutralised | — | `ExceptionTest::quotedNamesCannotForgeALogLine` |
| V16.5.2 external resource failures | 2 | `CircuitBreakerInterceptor` (or the contract bridge) rejects calls while a service fails; retries repeat a possibly processed request only for idempotent methods or with an `Idempotency-Key` | send `Idempotency-Key` only to services that honour it | `aRejectionBecomesCircuitOpenForTheService`, `RetryInterceptorTest::repeatsOnlyWhatIsSafeToRepeat`, `aTimeoutOfAPostIsNotRepeated` |
| V15.1.2 SBOM | 2 | `composer.lock` committed; `composer sbom` writes CycloneDX 1.5; `composer security` audits both locks (see Supply Chain) | keep the application's own inventory | CI, `composer sbom` |

The `fail-closed` test group explicitly selects request and credential injection,
endpoints that cannot form a URL, invalid timeout and byte budgets,
unsupported stream methods, malformed or ambiguous media headers, oversize
responses, answers cut short at any byte or without one readable end, answers
without a status, timeouts, redirect refusal, unsafe replay controls, and calls
refused by the built-in circuit breaker and by the circuit breaker and rate
limiter bridges. Execute
`kcode test --group=fail-closed`. The same controls also run in the full
suites. The group is one of the checks of a release, not all of them.

No secrets are committed: `kcode secret:scan` and its self-test run in CI.

## Supply Chain

- Runtime dependencies are `kariricode/contract`, interfaces only, and
  `kariricode/exception`, which builds on the contract alone; HTTP goes
  through PHP's stream functions, so no HTTP library is installed.
- `composer.lock` is committed, resolved from Packagist with a clean
  Composer home, with no path repository.
- `composer security` validates the manifest and the lock, audits the
  runtime lock and the toolchain lock (`.kcode/composer.lock`) for
  advisories, scans the tree for secrets and runs the `fail-closed` tests.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build
  artifact.
- The toolchain is pinned in `devkit.php`; CI is configured to install kcode only after verifying the pinned signed tag,
  PHAR checksum and its pinned build-attestation bundle; it pins every action by its full commit SHA and runs
  the dependency review on pull requests.
- Release tags are signed by the maintainer (Specification §32).

## Dependency vulnerability and update remediation

The maintainer approved these risk-based targets for third-party component
vulnerabilities and dependency maintenance:

| Severity | Remediation target (calendar days) |
|---|---|
| Critical or actively exploited | Immediate triage; remediation within 7 days |
| High | 30 days |
| Medium | 90 days |
| Low | 180 days |

The owner records the affected version, discovery date, severity and risk,
mitigation, remediation plan, and expiry for any time-limited exception.
An exception requires explicit owner approval, compensating controls and a
review before expiry; it cannot waive a mandatory release gate. Dependency
versions and updates are reviewed against these targets through both locked
dependency audits and the quality record of the release. The stricter applicable
release policy and Specification §24.6 vulnerability handling take precedence;
no blocking G6 finding is waived by an unexpired remediation target.

This policy serves ASVS V15.1.1 and V15.2.1. The ordinary and unified Composer
audits provide advisory evidence, not automatic evidence that every remediation
deadline has been met. Record any outstanding advisory and its owner-governed
deadline; an unresolved finding of a mandatory gate, or an incomplete report,
still blocks a release.

## POST event-stream limits

[How the POST stream was verified](docs/quality/POST-STREAM-ADMISSION.md)
records its checks. ADR-013's scope does not establish absolute deadlines, cancellation while a
generator is retained, or remote charge cancellation. A partial or failed
POST stream does not authorize a retry or prove that no charge occurred.

## Hardening checklist for applications

- Register credentials per service, never as a global interceptor.
- Keep endpoints on TLS; leave peer verification on.
- Send an `Idempotency-Key` with non-idempotent requests you want
  retried, and only to services that honour it.
- Set idle timeouts per service; keep `maxResponseBytes` and an explicit POST
  stream ceiling near the largest body you expect. Independent execution
  deadlines and cancellation are separate from an idle timeout.
- Do not log raw exception messages, request headers, payloads or response bodies that may hold
  personal data or credentials.

## References

- OWASP ASVS 5.0: https://owasp.org/www-project-application-security-verification-standard/
- RFC 9110 (HTTP semantics): https://www.rfc-editor.org/rfc/rfc9110
- CWE-113 (HTTP response splitting / header injection), CWE-200, CWE-209, CWE-601.
- WHATWG HTML §9.2 (server-sent events).
