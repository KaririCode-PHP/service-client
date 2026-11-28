# Security Policy — kariricode/service-client

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target
level 2 (`extra.kariricode.asvs` in `composer.json`), KaririCode
Specification V4.3.3 §20–§24 and §32.

## Reporting a vulnerability

E-mail **walmir.silva@kariricode.org** with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities. The fix timeline is agreed per report.

## Supported Versions

| Version | Status |
|---|---|
| 4.0.1 | Supported once tagged; QD-V433 record in `docs/quality/QD-V433-COMPLIANCE.md` |
| < 4.0.1 | Never released |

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
| Credentials sent to another origin | Redirects are returned, not followed (`follow_location` 0); credentials are added per service by `AuthInterceptor` in its `ServiceConfiguration` | Registering `AuthInterceptor` globally sends the credentials to every service (README) | V9 Self-contained Tokens, V12 Secure Communication |
| Interception of traffic | TLS peers and names are verified (`verify_peer`, `verify_peer_name`); endpoints default to TLS | Plain HTTP is used when an endpoint sets `tls: false`; a deployment that disables verification in php.ini is outside the package | V12 Secure Communication |
| Secrets in logs and traces | Messages name services, headers, methods and statuses, never header values, payloads, bodies or URLs (PHP's warning, which holds the URL, is not repeated); `LoggingInterceptor` logs no headers or bodies; tokens, keys and passwords are `#[\SensitiveParameter]` | The application's own logging of requests and responses | V16 Security Logging and Error Handling |
| A remote service that never answers or streams without end | The read timeout comes from the request, the service, `TimeoutInterceptor` or `HttpTransport` (30 s); bodies over `maxResponseBytes` (16 MiB) are refused | The timeout bounds each wait, not the whole call; an SSE stream lasts as long as events keep coming | V2 Validation and Business Logic |
| A failing dependency taking callers down | `CircuitBreakerInterceptor` or `CircuitBreakerBridge` reject calls while a service fails; `RateLimitInterceptor` or `RateLimiterBridge` cap the rate | The built-in breaker and limiter live in process memory, per worker | V2 Validation and Business Logic |
| A retry that repeats an effect | `RetryInterceptor` repeats a possibly-processed request (500, 502, 504, timeouts, dropped connections) only for idempotent methods or with an Idempotency-Key header (ADR-009) | An Idempotency-Key helps only if the remote service honours it | V2 Validation and Business Logic |
| A malformed or hostile response | Bodies are returned as strings; `json()` decodes with a depth limit and throws ResponseException (6430) on invalid JSON; SSE is parsed per the standard, and a non-event-stream response fails | The application interprets the data it receives | V1 Encoding and Sanitization |
| An endpoint that changes the URL's authority | `ServiceEndpoint` accepts only host names and IP addresses, ports 1–65535 and plain base paths | Endpoints come from the application's configuration or resolver | V13 Configuration |

## ASVS 5.0

Level 2 is the target. The controls above map to these requirements, each
with a test:

| Control | Test |
|---|---|
| Header names and values are validated, without echoing the value | `ServiceRequestTest::testRejectsHeadersThatCouldInjectALine`, `AuthInterceptorTest::testACredentialWithALineBreakIsRejectedWithoutBeingEchoed` |
| Methods and paths are validated before connecting | `Unit\Transport\HttpTransportTest` |
| Redirects are returned, not followed | `Integration\HttpTransportTest::testARedirectIsReturnedNotFollowed` |
| Failures do not repeat the URL | `Unit\Transport\HttpTransportTest::testARefusedConnectionNamesTheCauseButNotTheUrl` |
| Timeouts and size limits | `Integration\HttpTransportTest`, `Integration\SseTransportTest` |
| Retries repeat only what is safe | `RetryInterceptorTest::testRepeatsOnlyWhatIsSafeToRepeat` |
| Secrets stay out of stack traces | `AuthInterceptorTest::testSecretsStayOutOfStackTraces` |
| Messages cannot forge log lines | `ExceptionTest::testQuotedNamesCannotForgeALogLine` |
| No secrets committed | `tools/secret-scan.php` and its self-test |

## Supply Chain

- Runtime dependencies are `kariricode/contract`, interfaces only, and
  `kariricode/exception`, which builds on the contract alone; HTTP goes
  through PHP's stream wrapper, so no HTTP library is installed.
- `composer.lock` is committed, resolved from Packagist with a clean
  Composer home, with no path repository.
- `composer security` validates the manifest and the lock, audits the
  runtime lock and the toolchain lock (`.kcode/composer.lock`) for
  advisories, and scans the tree for secrets.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build
  artifact.
- The toolchain is pinned in `devkit.php`; CI installs kcode with a
  verified checksum, pins every action by its full commit SHA and runs
  the dependency review on pull requests.
- Release tags are created by the maintainer (Spec V4.3.3 §32).

## Hardening checklist for applications

- Register credentials per service, never as a global interceptor.
- Keep endpoints on TLS; leave peer verification on.
- Send an `Idempotency-Key` with non-idempotent requests you want
  retried, and only to services that honour it.
- Set timeouts per service; keep `maxResponseBytes` near the largest body
  you expect.
- Do not log request headers, payloads or response bodies that may hold
  personal data or credentials.

## References

- OWASP ASVS 5.0: https://owasp.org/www-project-application-security-verification-standard/
- RFC 9110 (HTTP semantics): https://www.rfc-editor.org/rfc/rfc9110
- CWE-113 (HTTP response splitting / header injection), CWE-200, CWE-209, CWE-601.
- WHATWG HTML §9.2 (server-sent events).
