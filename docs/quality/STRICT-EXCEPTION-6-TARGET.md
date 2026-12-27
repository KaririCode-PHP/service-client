# Strict exception shape: 6.0.0 release target

Status: approved by the maintainer on 2026-12-27 for implementation and
consumer migration. This candidate is not yet integrated, released or admitted. It starts from the unchanged POST/stream-policy PR #16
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
| `ResponseException::notDecodable` | `ResponseException::bodyNotJson(previous: ...)` |

Use the specific named rule in place of removed generic configuration, endpoint,
connection or transport factories. PHP/dependency details belong in the original
previous exception, not in a caller-authored public message.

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
