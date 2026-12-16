# GemvcResponse

Native opt-in application communication model for GEMVC, STCMS and GEMVC Mesh. PHP 8.5+.

**1.2.0 Developer Preview:** initial opt-in API, not a production-stable wire standard.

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
composer require gemvc/response-gemvc:^1.2
```

Optional authenticated encryption: `composer require gemvc/helper:^1.2` (requires ext-openssl).

The package release number 1.2.0 is distinct from the draft JSON envelope wire version 1. The earlier 1.1.0 tag points to the initial scaffold and should not be used as an implementation release.

## Usage

```php
use Gemvc\GemvcResponse\SemanticEnvelope;
use Gemvc\GemvcResponse\Transport\Http\BufferedResponse;

$envelope = SemanticEnvelope::create(200, 'SUCCESS', (object) ['id' => 42]);
$response = BufferedResponse::fromSemantic($envelope, $codec, $mediaType);
```

The host supplies a conforming codec and pins its media type. No default codec or encryption is selected by the neutral core. For the existing JSON/HTTP compatibility profile, use GemvcResponse::ok($data).

```php
use Gemvc\GemvcResponse\Payload\StreamPayload;
use Gemvc\GemvcResponse\Transport\Http\StreamingResponse;

return new StreamingResponse(new StreamPayload(static function (): Generator {
    yield 'first';
    yield 'second';
}));
```

Classic SAPI and proxies must be configured for streaming without output buffering. Native write failures cancel the producer and close the response. Runtime-specific backpressure and output queue limits remain host responsibilities. No encrypted record stream or network socket implementation is provided.

## Verification

Run composer test, composer phpstan and php benchmarks/protocol.php. CI also runs constrained-memory benchmarks. CI installs stable response-contracts ^1.1 directly. The shared HTTP smoke suite passes on PHP 8.5 built-in HTTP server, PHP 8.5-FPM behind nginx, and OpenSwoole 26.11.1, including a 100 MiB stream under a 32 MiB PHP memory limit. Runtime-only installation is tested separately without Helper. This memory limit is not a process RSS limit.

Qualification baseline: 87 PHPUnit tests, 182 assertions, no PHPUnit notices, PHPStan level 9 without errors. See [runtime qualification CI](https://github.com/gemvc/response-gemvc/actions/runs/49683280616).

## Security and integration

Use HTTPS and existing GEMVC identity/authorization. Optional AEAD does not replace key lifecycle, authenticated context, replay protection or transport security. Never send server secrets to browsers. HTTP clients must bound network reads before buffered decoding. Codec implementations must enforce their own parsing limits and reject ambiguous input.

See docs/PROTOCOL.md, docs/TRANSPORT-INDEPENDENCE.md, docs/STREAMING-ARCHITECTURE.md, docs/ENCRYPTED-TRANSPORT.md and docs/ECOSYSTEM-REUSE.md. Cross-language codec conformance, GEMVC/STCMS/Mesh integration, socket transports, encrypted-stream framing, host replay protection and independent security qualification remain outside this preview.
