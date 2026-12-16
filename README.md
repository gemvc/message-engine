# GEMVC Message Engine

Native opt-in application communication model for GEMVC, STCMS and GEMVC Mesh. PHP 8.2–8.5.

**1.3.0 Developer Preview:** renamed successor to `gemvc/response-gemvc` 1.2.0; not a production-stable wire standard.

## Architecture

- SemanticEnvelope: immutable structured application response, explicit CodecInterface.
- RawPayload: opaque buffered bytes.
- StreamPayload: single-consumer ordered byte stream with bounded chunks.
- DatagramPayload: bounded opaque datagram; no delivery or ordering guarantee.
- MessageProtection: explicit optional encryption policy and injected EncryptionInterface.
- HelperAes256GcmAdapter: optional gemvc/helper ^1.2 integration.
- Transport/Http: buffered send/receive and streaming emission.
- GemvcResponse, Envelope, Encoder and Decoder: JSON/HTTP v1 compatibility API.

## Installation

```bash
composer require gemvc/message-engine:^1.3
```

Optional authenticated encryption: `composer require gemvc/helper:^1.2` (requires ext-openssl).

Release 1.3.0 continues the repository's version history under the new package name. The package release number is distinct from the draft JSON envelope wire version 1. Historical tags 1.1.0 and 1.2.0 belong to the former Composer package `gemvc/response-gemvc`. To migrate, remove the old package, require the new package, and change imports from `Gemvc\GemvcResponse` to `Gemvc\MessageEngine`. The legacy `GemvcResponse` HTTP profile keeps its class name and wire media type. PHP 8.2 compatibility is for existing deployments; choose a security-supported PHP version for production.

## Usage

```php
use Gemvc\MessageEngine\SemanticEnvelope;
use Gemvc\MessageEngine\Transport\Http\BufferedResponse;

$envelope = SemanticEnvelope::create(200, 'SUCCESS', (object) ['id' => 42]);
$response = BufferedResponse::fromSemantic($envelope, $codec, $mediaType);
```

The host supplies a conforming codec and pins its media type. No default codec or encryption is selected by the neutral core. For the existing JSON/HTTP compatibility profile, use GemvcResponse::ok($data).

```php
use Gemvc\MessageEngine\Payload\StreamPayload;
use Gemvc\MessageEngine\Transport\Http\StreamingResponse;

return new StreamingResponse(new StreamPayload(static function (): Generator {
    yield 'first';
    yield 'second';
}));
```

Classic SAPI and proxies must be configured for streaming without output buffering. Native write failures cancel the producer and close the response. Runtime-specific backpressure and output queue limits remain host responsibilities. No encrypted record stream or network socket implementation is provided.

## Verification

Run composer test, composer phpstan and php benchmarks/protocol.php. CI also runs constrained-memory benchmarks. CI installs stable response-contracts ^1.1 directly. CI targets PHP 8.2, 8.3, 8.4 and 8.5 for unit tests, PHPStan, benchmarks, CLI HTTP and FPM/nginx smoke tests. OpenSwoole qualification is on PHP 8.5. The smoke suite includes a 100 MiB stream under a 32 MiB PHP memory limit. Runtime-only installation is tested separately without Helper. This memory limit is not a process RSS limit.

The rename and PHP 8.2–8.5 matrix passed all nine jobs in the [merged qualification CI](https://github.com/gemvc/message-engine/actions/runs/49798788894).

Historical 1.2.0 qualification baseline on PHP 8.5: 87 PHPUnit tests, 182 assertions, no PHPUnit notices, PHPStan level 9 without errors. See [runtime qualification CI](https://github.com/gemvc/message-engine/actions/runs/49683280616).

## Security and integration

Use HTTPS and existing GEMVC identity/authorization. Optional AEAD does not replace key lifecycle, authenticated context, replay protection or transport security. Never send server secrets to browsers. HTTP clients must bound network reads before buffered decoding. Codec implementations must enforce their own parsing limits and reject ambiguous input.

See docs/PROTOCOL.md, docs/TRANSPORT-INDEPENDENCE.md, docs/STREAMING-ARCHITECTURE.md, docs/ENCRYPTED-TRANSPORT.md and docs/ECOSYSTEM-REUSE.md. Cross-language codec conformance, GEMVC/STCMS/Mesh integration, socket transports, encrypted-stream framing, host replay protection and independent security qualification remain outside this preview.
