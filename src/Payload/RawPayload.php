<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse\Payload;

/** Opaque bytes; the transport owns framing and its own limits. */
final readonly class RawPayload
{
    public function __construct(public string $bytes)
    {
    }

    public function size(): int
    {
        return strlen($this->bytes);
    }
}
