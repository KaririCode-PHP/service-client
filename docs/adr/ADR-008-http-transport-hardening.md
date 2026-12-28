# ADR-008: HTTP Transports that Keep Requests and Secrets Where They Belong

## Status

Accepted — V4.0.1

## Date

2026-11-28

## Context

HttpTransport and SseTransport use PHP's http stream wrapper, so the
package needs no ext-curl. The tarball's use of it had these defects:

- Header lines were built from the request's names and values without a
  check, and the method went into the request line as given: a value
  with CR LF taken from user input injected headers or a second request
  (CWE-113).
- The wrapper follows redirects by default and sends the original
  headers to the new location, Authorization included, to any origin and
  from https to http (CWE-200, CWE-601). The tarball even fixed its
  status parsing for redirect chains, which documented the behaviour.
- On a failure the exception carried PHP's warning, which starts with the
  full URL and its query string — tokens included — into logs.
- A timeout was reported as a connection failure, so RetryInterceptor
  could not tell it apart; there was no limit on the size of a body.
- `$http_response_header`, which PHP 8.5 deprecates, gave the status and
  headers; a repeated header kept only its last value.
- SseTransport read only `data: ` with a space, ignored comments and ids,
  parsed any response — a 404 page, an HTML error — as an event stream,
  and set a read timeout of zero when the request had none.
- A string payload was labelled application/json.
- `ServiceEndpoint` accepted any host string, so "user@host" or
  "host/path" changed the URL's authority.

### Prior Art

- RFC 9110 §5.1, §5.5 (field names and values), §9.1 (methods), §15.4
  (redirection); RFC 9112.
- curl drops Authorization on a redirect to another host; Go's
  net/http does the same for sensitive headers.
- WHATWG HTML §9.2.6, "Interpreting an event stream".
- PHP manual, "HTTP context options" (`follow_location`, `timeout`).

## Decision

1. `ServiceRequest` rejects header names that are not tokens and values
   with control characters other than tab (RequestException, SC_6470);
   `HttpStream` rejects a method that is not a token (SC_6471) and a path
   with spaces or control characters (SC_6472). `ServiceEndpoint` accepts
   only host names and IP addresses (IPv6 bracketed in the URI), ports
   1–65535 and base paths without query, fragment, spaces or controls.
2. Redirects are returned, not followed (`follow_location` 0): a service
   client talks to known endpoints, and the caller decides where a 3xx
   may go. TLS peers and names are verified.
3. A failure names its cause — the text after "failed to open stream:" —
   never the URL. A failure that took the whole timeout, or a read that
   timed out, is `TransportException::timeout()` (SC_6411); a body longer
   than `maxResponseBytes` (16 MiB by default) is refused (SC_6422).
4. The status and headers come from the stream's `wrapper_data`, from the
   last status line on; repeated headers are joined with ", ".
5. A string payload is sent as application/octet-stream unless the
   request sets Content-Type; other payloads as JSON, and a payload JSON
   cannot encode is a RequestException (SC_6431).
6. SseTransport sends Accept: text/event-stream, fails on a status
   outside 2xx (SC_6421) or another content type, interprets the stream
   as the standard says (`SseParser`) and reports `last_event_id`; the
   read timeout is the request's, or PHP's default_socket_timeout.

### Accepted extension (2026-12-26)

[ADR-013](ADR-013-bounded-post-event-stream.md) amends the decision for the
future minor release: legitimate GET opening remains, explicitly enabled
bounded POST opening uses the same HttpStream and body encoding policy
(decisions 1–5), and decision 6's media-type rejection requires the exact
essence with no ambiguous singleton. No redirect or automatic reopening is
introduced. This is an accepted requirement, not a statement that the
currently released implementation already supports POST.

### Amended by ADR-014 (2026-12-28)

[ADR-014](ADR-014-a-body-ends-where-its-headers-say.md) replaces PHP's `http`
wrapper with a socket that the package reads itself. It changes how decisions 2–4
are met, not what they require: no code follows a redirect, the failure cause is the
one the socket gives, and the status and headers come from the header section.

## Consequences

### Positive

- Input cannot reach the wire as headers or a request line; credentials
  stay with the origin they were meant for; logs carry no URLs.
- Retries can tell timeouts from refused connections (ADR-009).

### Negative

- A caller that relied on redirects follows them itself, with the
  `Location` header of the response.
- A header name outside the token set, legal nowhere but accepted by some
  servers, is rejected.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Follow redirects, dropping Authorization across origins | the wrapper cannot drop headers per hop; following means re-implementing redirects, for a client of known services |
| Escape CR LF instead of rejecting | a value that needs escaping is an attack or a bug; rejecting says so |
| ext-curl | a hard extension dependency for the default transport; PSR-18 or cURL transports can still be registered |
| Keep the warning in the message | it holds the URL and its query string |

## References

- RFC 9110 §5.1, §5.5, §9.1, §15.4; RFC 9112.
- WHATWG HTML §9.2: https://html.spec.whatwg.org/multipage/server-sent-events.html
- CWE-113, CWE-200, CWE-209, CWE-601.
- PHP manual, "HTTP context options": https://www.php.net/manual/en/context.http.php
- ADR-004, ADR-006, ADR-009.
