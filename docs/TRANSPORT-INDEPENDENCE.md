# Architecture decision — transport and codec independence

Status: accepted architectural direction; implementation migration pending.

Message Engine defines application response semantics, not a network protocol or a serialization format. HTTP and JSON remain supported v1 adapters, not mandatory architectural dependencies.

## Layer ownership

- Semantic envelope: version, status, code, data, errors, metadata. No transport headers or encoded bytes in the future core model. Preserve existing status semantics for compatibility until an explicit versioned migration defines transport-independent status mapping.
- Codec: encodes/decodes the semantic envelope. JSON v1 is the reference codec. TOON, XML and binary codecs are optional future implementations, each with a versioned identifier, conformance fixtures, lossless semantic mapping, limits and security validation. Do not silently coerce types or fall back to another codec.
- Security: optional authenticated encryption of opaque encoded bytes with AES-256-GCM. Detached nonce and tag are generic metadata, not intrinsically HTTP headers. Bind codec ID, protocol version and authenticated communication context in AAD. Host owns identity, authorization, key lifecycle and replay protection.
- Transport adapter: moves encoded bytes and metadata over HTTP, TCP sockets, Unix sockets, WebSocket, queues or other channels. Each adapter owns its framing, size limits and transport-specific context binding. No network I/O in the envelope or codec.
- HTTP compatibility: existing GemvcResponse, Decoder and response-contracts integration remain available during migration. HTTP status and Content-Type verification belong to the HTTP adapter. Detached HTTP headers remain the optimized HTTP representation.

## Migration order

1. Introduce transport-independent codec contract and JSON reference implementation while retaining existing public APIs.
2. Extract HTTP-specific validation and metadata mapping into HTTP adapters; preserve compatibility through delegation.
3. Separate semantic data from encoded snapshots without weakening immutable snapshots or validation.
4. Define canonical authenticated metadata independently of transport; bind transport-specific context through adapters.
5. Demonstrate a second transport using socket framing in tests; no new network stack in this package.
6. Qualify TOON/XML only after versioned mapping and malformed-input tests. XML must prohibit external entity resolution and DTD processing. All codecs must enforce depth, size, duplicate-member/field semantics and numeric interoperability as appropriate.
7. Run conformance, security and constrained-memory benchmarks before release.

No automatic trusted-decoder bypass. Encryption does not establish semantic validity. Do not expose family secrets to browsers. No claim that non-JSON codecs or non-HTTP adapters already exist.

## Neutral semantic model implementation

SemanticEnvelope provides an immutable structured value snapshot and explicit CodecInterface encode/decode. It preserves the v1 numeric status vocabulary for compatibility, but does not emit HTTP or invoke JSON. Lists are PHP list arrays; maps are plain stdClass objects. RawPayload, StreamPayload and DatagramPayload do not require a semantic envelope. The original Envelope/Encoder/Decoder/GemvcResponse remain the legacy JSON/HTTP compatibility profile; consolidation of shared validation and migration of the JSON codec to response-json remain pending. No new transport implementation is implied.
