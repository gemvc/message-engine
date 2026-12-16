# Ecosystem reuse policy

Use existing GEMVC packages before introducing any new format implementation. Keep optional formats optional; do not install every response package into the semantic core.

## Source audit
- gemvc/response-contracts: existing HTTP emission and documentation interfaces; reuse for HTTP adapters, not as a bidirectional codec contract.
- gemvc/response-json: JsonResponse implements the legacy response_code/message/count/service_message/data envelope. Preserve it as an HTTP compatibility adapter; do not replace the stricter GemvcResponse envelope with it.
- gemvc/response-toon: public ToonEncoder::encode(mixed, int): string; ToonResponse delegates to it. Reuse this encoder upstream. Current encoder operates on arrays, treats objects as JSON text and maps empty arrays to empty output; full lossless mapping and a matching strict decoder are not established.
- gemvc/response-xml: public XmlResponse::encodeXml(mixed, string, string, bool): string using DOM. Reuse or extract this implementation upstream; current scalar mapping loses distinctions (null versus empty string, numeric versus string) and tag sanitization can collide. Not a lossless bidirectional codec yet.
- gemvc/response-csv: tabular export, not a general nested envelope codec.
- gemvc/response-grpc: frames already serialized Protobuf bytes; does not provide an envelope Protobuf schema.
- gemvc/response-ai: SSE/NDJSON streaming, not a general envelope codec.
- response-html, response-file, response-mcp: existing repositories; inspect on demand.

## Integration rule
Extend the owning format package when a missing capability is required, rather than copying format logic into message-engine. A future neutral codec contract may be shared through response-contracts after compatibility review. JSON remains the reference implementation. A format is registered for bidirectional encrypted communication only after lossless mapping, strict decoding, bounded resources, malformed-input handling and cross-codec conformance are proven. Output-only format adapters must not be advertised as reversible codecs.

Composer installation and release compatibility must be verified before pinning optional dependencies. No new required format dependencies in this step.
