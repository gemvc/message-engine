<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse\Transport\Http;

use Gemvc\GemvcResponse\Envelope;
use Gemvc\GemvcResponse\Payload\RawPayload;
use Gemvc\GemvcResponse\SemanticEnvelope;
use Gemvc\Response\Contracts\CodecInterface;
use InvalidArgumentException;

/**
 * HTTP receive adapter for already buffered responses.
 * The caller pins the expected media type and codec via trusted configuration.
 * Network reads and their incremental size limits belong to the HTTP client.
 */
final readonly class BufferedDecoder
{
    public function __construct(private int $maxBytes = 1048576)
    {
        if ($maxBytes < 1) {
            throw new InvalidArgumentException('Invalid body limit.');
        }
    }

    public function raw(string $body, int $httpStatus, string $contentType, string $expectedMediaType): RawPayload
    {
        $this->validate($body, $httpStatus, $contentType, $expectedMediaType);
        return new RawPayload($body);
    }

    public function semantic(
        string $body,
        int $httpStatus,
        string $contentType,
        string $expectedMediaType,
        CodecInterface $codec,
    ): SemanticEnvelope {
        $this->validate($body, $httpStatus, $contentType, $expectedMediaType);
        $envelope = SemanticEnvelope::decode($body, $codec);
        if ($envelope->status() !== $httpStatus) {
            throw new InvalidArgumentException('Response status mismatch.');
        }
        return $envelope;
    }

    /** Compatibility profile: retain the exact JSON wire bytes. */
    public function legacyJson(string $body, int $httpStatus, string $contentType): Envelope
    {
        $this->validate($body, $httpStatus, $contentType, 'application/vnd.gemvc+json');
        return Envelope::fromJson($body, $httpStatus, $this->maxBytes);
    }

    private function validate(string $body, int $status, string $actual, string $expected): void
    {
        if (strlen($body) > $this->maxBytes) {
            throw new InvalidArgumentException('Response body exceeds limit.');
        }
        if ($status < 200 || $status > 599 || in_array($status, [204, 205, 304], true)) {
            throw new InvalidArgumentException('Unsupported HTTP body status.');
        }
        if ($this->mediaType($actual) !== $this->mediaType($expected)) {
            throw new InvalidArgumentException('Unsupported media type.');
        }
    }

    private function mediaType(string $value): string
    {
        if (strlen($value) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
            throw new InvalidArgumentException('Invalid HTTP media type.');
        }
        $type = strtolower(trim(explode(';', $value, 2)[0]));
        if (preg_match('~\A[a-z0-9!#$%&\x27+.^_`|*-]+/[a-z0-9!#$%&\x27+.^_`|*-]+\z~D', $type) !== 1) {
            throw new InvalidArgumentException('Invalid HTTP media type.');
        }
        if (str_contains($type, '*')) {
            throw new InvalidArgumentException('Wildcard media types are not supported.');
        }
        return $type;
    }
}
