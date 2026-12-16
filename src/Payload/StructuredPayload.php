<?php
declare(strict_types=1);

namespace Gemvc\MessageEngine\Payload;

use Gemvc\Response\Contracts\CodecInterface;

/** Explicitly serialized structured value; no implicit default codec. */
final class StructuredPayload
{
    private function __construct(
        public readonly string $codecId,
        public readonly string $bytes,
    ) {
    }

    public static function encode(mixed $value, CodecInterface $codec): self
    {
        $id = $codec->id();
        if ($id === '') {
            throw new \InvalidArgumentException('Empty codec identifier.');
        }
        return new self($id, $codec->encode($value));
    }

    public function decode(CodecInterface $codec): mixed
    {
        if ($codec->id() !== $this->codecId) {
            throw new \InvalidArgumentException('Codec profile mismatch.');
        }
        return $codec->decode($this->bytes);
    }
}
