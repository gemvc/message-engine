# Encrypted transport v1 — draft

Optional server-to-server protection for GEMVC Message Engine. Not a replacement for HTTPS, authorization, mesh identity or GEMVC InternalTrust. No browser secrets. The optional gemvc/helper ^1.2 package owns the AEAD primitive. HelperAes256GcmAdapter implements the shared EncryptionInterface; the legacy Aes256Gcm facade delegates to it. Host integration owns identity, replay and policy. Message encryption is not required for raw payloads or streams.

## Wire proposal
- AES-256-GCM via PHP OpenSSL, exactly 32 raw key bytes.
- Raw ciphertext HTTP body, default maximum 1048576 bytes.
- Content-Type: application/vnd.gemvc+encrypted (provisional).
- X-Gemvc-Nonce: canonical padded standard Base64 of 12 bytes.
- X-Gemvc-Tag: canonical padded standard Base64 of 16 bytes.
- X-Gemvc-Key-Id: host-resolved scoped key identifier.
- No Base64 of ciphertext. No compression in v1.
- Reject missing, duplicated, malformed or conflicting security headers before decryption.
- No plaintext fallback after authentication failure.

## Context and keys
The host must construct unambiguous authenticated associated data (AAD) binding protocol version, algorithm, direction, sender, intended recipient, key ID, request correlation, method, exact target including query, response status and media type. Canonical encoding is a separate integration gate; callers cannot accept arbitrary peer-supplied AAD as authority.
Keys must be independently generated or derived for AEAD with domain separation from HMAC, scoped to communicating services and installations. Never reuse a nonce under a key. The initial primitive uses random 96-bit nonces; host must enforce a conservative per-key encryption budget across replicas, rotate keys, and document collision risk before deployment. Receivers must atomically reject replay across replicas after authenticating the message and before application side effects. Rotation must not permit unbounded old-key acceptance.
AEAD proves possession of a key, not individual identity where a key is shared. Use existing host identity and authorization policies.

## Decode policy
Authenticated plaintext still goes through the full strict Decoder. AEAD does not guarantee unique JSON keys, safe numbers, or trusted business data. The faster native benchmark is experimental and not an exposed production bypass.

## Release gates
1. Primitive round-trip and negative tests, PHPStan 9.
2. Versioned AAD, strict HTTP adapter and scoped key resolver.
3. Atomic replay and key lifecycle integration with GEMVC.
4. Cross-runtime tests and memory-constrained benchmarks.
5. Security review and explicit opt-in deployment. No production transport claim before gates pass.
