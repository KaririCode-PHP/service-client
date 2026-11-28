# Changelog

## [4.0.1] — 2026-03-09

### Fixed
- **P0 HttpTransport.supports()** falsely claimed GraphQL support, causing GraphqlTransport to be bypassed depending on registration order
- **P0 HttpTransport.parseStatusCode()** returned first HTTP status line instead of last — redirect chains (301→200) reported the redirect status instead of the final response
- **P0 CircuitBreakerInterceptor HALF_OPEN** state never properly reset failure counter — single failure after cooldown immediately re-opened without giving the probe a fair chance
- **P0 ServiceClient.connect()** bypassed the entire interceptor pipeline — auth, tracing, and logging were not applied to bidirectional connections

### Changed
- RetryInterceptor now catches `\Throwable` instead of only `ServiceClientException`, with transient error filtering (`isTransientException()`)
- `ServiceConfiguration.defaultTimeoutSeconds` is now consumed by `ServiceClient.enrichRequest()` — previously it was a dead property
- `ServiceClient.configure()` docblock warns boot-time-only usage for long-running workers

### Removed
- Unused `CallPattern` enum (YAGNI — never referenced by any class)
- Unused `$halfOpenSuccessRatio` constructor parameter from `CircuitBreakerInterceptor`
- Unused `$buffer` variable in `SseTransport`

## [4.0.0] — 2026-03-09

### Breaking
- Initial release. No prior API to break.

### Added
- Protocol-agnostic ServiceClient with three call patterns: unary, streaming, bidirectional
- 8 contracts: Transport, StreamingTransport, BidirectionalTransport, Channel, Interceptor, StreamInterceptor, ServiceResolver, CredentialProvider
- 5 transport implementations: HTTP, GraphQL, gRPC, SSE, WebSocket
- 7 interceptors: Retry, CircuitBreaker, Auth, Tracing, RateLimit, Timeout, Logging
- 4 ecosystem bridges: CircuitBreakerBridge, RateLimiterBridge, ObservabilityBridge, AuthenticatorBridge
- InterceptorPipeline with immutable left-to-right chain execution
- ServiceClientFactory with fluent builder API
- MapServiceResolver for static endpoint configuration
