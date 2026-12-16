# Architecture decision: optional transformations and native streaming

Status: accepted design direction; implementation and conformance pending. This supersedes any requirement for mandatory JSON encoding or message encryption in the future neutral core. Existing JSON/HTTP v1 remains a compatibility adapter.

## Payload models

- Structured values: explicit CodecInterface when serialization is needed.
- Opaque bytes: pass through without a codec.
- Ordered byte or record streams: lazy, bounded incremental consumption; never concatenate the entire stream.
- Datagram messages: preserve message boundaries; do not model UDP as an ordered reliable byte stream.

Only response-contracts is a mandatory package dependency of the future neutral orchestration core. Format, security and transport implementations are opt-in. Existing HTTP response emission remains separate. Do not equate transport chunks with application records.

## Security policy

Trusted service configuration selects DISABLED, OPTIONAL or REQUIRED message encryption. OPTIONAL does not permit fallback after authentication failure; selection must obey authenticated negotiation or a locally pinned profile. REQUIRED rejects missing/incompatible protection before delivering data. Transport security and message encryption are separate policies; disabling message encryption does not disable authentication or authorization. Use Helper 1.2.0 for bounded AEAD messages, not as a streaming protocol. No new cryptographic implementation in response-gemvc.

Ordered encrypted streams require an explicitly selected, reviewed record protocol, unique nonces, authenticated sequence/context and completion semantics, bounded records, and cancellation handling. Independently authenticated datagrams need a separate profile with replay windows and loss/reordering tolerance; do not require stream completion or consecutive sequence numbers for lossy traffic. Prefer established transport security (TLS, DTLS, QUIC or application-appropriate protocols) rather than inventing a secure transport. Never silently downgrade or expose keys to browsers.

## Existing package source audit

- response-ai AiStreamResponse consumes iterable chunks lazily, emits SSE/NDJSON via classic flush or OpenSwoole write/end. Reuse its framing and HTTP emission; no neutral byte-source interface currently exposed. Its formatting is JSON-dependent for nonstrings; NDJSON strings are not validated; write failures/cancellation and malformed SSE event names need separate review.
- response-file FileResponse reads 8192-byte chunks in classic PHP and uses OpenSwoole sendfile. Preserve native sendfile for untransformed files; do not force buffering or encryption wrappers. Read failures and disconnects require explicit handling. Documentation isStreaming=false describes a download rather than event streaming; it cannot determine runtime capability.
- response-grpc GrpcResponse currently holds one buffered frame; packFrame/unpackFrame are framing helpers, not a streaming implementation or a strict parser. Review truncation, invalid compression flags, empty messages and trailers before reuse as a secure decoder.
- response-contracts ResponseInterface is HTTP-specific (status, headers, show, showSwoole). ResponseDocSpec flags are documentation hints, not transport capabilities. CodecInterface and EncryptionInterface describe bounded whole-message operations; do not overload them with streaming behavior.

## Migration gates

1. Preserve existing ResponseInterface, CodecInterface and EncryptionInterface unchanged.
2. Define minimal additive neutral payload/source contracts only after specifying ownership, one-shot consumption, cancellation, bounded chunk size, failure and backpressure. Distinguish ordered streams from datagram boundaries; no universal stream interface that hides transport semantics.
3. Prove raw bytes and lazy unencrypted streams without JSON or Helper installed. Integrate existing HTTP packages via optional adapters; keep zero-copy path.
4. Move bounded strict JSON implementation into response-json as an optional codec, not a mandatory dependency. Move AEAD to Helper adapter and remove duplicate production crypto after parity tests.
5. Test policy rejection, no downgrade, binary transparency, bounded memory, lazy generation, cleanup, partial writes and transport-specific loss/reordering behavior. No encrypted streaming claim until the selected record profile passes independent security review and conformance tests.

No production streaming or UDP implementation is introduced by this document.
