# GEMVC Message Engine — protocol v1 draft

Status: implementation baseline, not a released wire standard.

## Scope
Opt-in application response envelope for GEMVC, STCMS and GEMVC Mesh. Existing response formats remain unchanged. PHP 8.2+, namespace Gemvc\MessageEngine. Reuse gemvc/response-contracts for HTTP emission and documentation. No dependency on GEMVC library, STCMS or Mesh in this package.

## Architectural direction
The accepted [transport and codec independence decision](TRANSPORT-INDEPENDENCE.md) governs future development. The JSON/HTTP representation below remains the current compatibility profile, not a mandatory dependency of the future semantic core.

## JSON/HTTP v1 compatibility profile
Media type: application/vnd.gemvc+json. UTF-8 JSON object, maximum nesting depth 64. Default decoder body limit 1 MiB, configurable by the host. Required fields:
- version: integer 1
- status: integer HTTP status, 200–599, excluding 204, 205, 304 (no-body statuses)
- code: stable machine-readable uppercase ASCII identifier, 1–64 characters, matching ^[A-Z][A-Z0-9_]*$
- data: JSON value; null permitted
- errors: array of objects with code, message and optional field; public-safe messages only
- meta: JSON object; optional count, pagination and correlation identifiers

Success is derived from status 200–299, not duplicated in the wire format. Successful responses have no errors. Error responses (400–599) have at least one error and null data. HTTP status must equal envelope status. Unknown versions fail closed. Unknown top-level fields are rejected in v1. Metadata is never trusted identity or authorization. JSON numbers must be interoperable with JavaScript; identifiers beyond safe integer range must be strings. Redirects require explicit host policy; clients must not follow arbitrary redirect targets or forward credentials across origins.

## Trust boundary — approved direction
Message Engine does not implement a second identity or signing system. Its optional AES-256-GCM primitive protects opaque encoded bytes; see [encrypted transport draft](ENCRYPTED-TRANSPORT.md). Host integration owns trust, keys, replay and authorization. For trusted server-to-server family calls reuse GEMVC InternalTrust and ServiceCall::withInternalTrust(), with HTTPS and certificate validation. Browser never receives family secrets. User authentication and authorization remain independent. Mesh retains existing workload identity, delegation and ingress policies; it may carry the envelope as opaque application bytes.

GEMVC 5.22.6 InternalTrust binds method, path (without query), timestamp and raw body hash with HMAC-SHA256. Default skew is 60 seconds. Current/previous secrets support rotation. This is NOT encryption, unique replay prevention, query integrity, per-service identity or response authentication. Do not claim those guarantees. Until upgraded, do not rely on the legacy signature to protect query-dependent operations or replay-sensitive mutations. Sensitive deployments require appropriate additional controls.

## GEMVC 6 security qualification
Upgrade the existing trust policy in GEMVC, rather than duplicating it in this response package: versioned request binding (including query, destination and relevant headers), atomic nonce replay prevention across replicas, response-to-request binding, scoped credentials, explicit downgrade policy and rotation. Use established primitives; independently review canonicalization and failure behavior. Preserve legacy compatibility only under explicit policy. HTTPS remains mandatory. Never use a global secret across unrelated customer installations.

## Implementation gates
1. Immutable envelope, strict decoder and deterministic encoder, machine-readable schema and fixtures.
2. Native response implementing published ResponseInterface and DocumentableResponseInterface across runtimes.
3. PHP and TypeScript decoder conformance, malformed/oversize input tests and benchmarks.
4. Integration with GEMVC ServiceCall and STCMS, preserving HTTP status and authentication failures; Mesh pass-through.
5. Qualification on PHP 8.2–8.5 with PHPStan level 9, unit/integration/security tests and runtime tests before release.

No production claim until these gates pass.
