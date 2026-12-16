<?php
declare(strict_types=1);

namespace Gemvc\MessageEngine\Payload;

use InvalidArgumentException;

/** One opaque message, not an ordered stream. Limits are chosen by the adapter. */
final readonly class DatagramPayload
{
    public function __construct(public string $bytes, int $maxBytes)
    {
        if ($maxBytes < 1 || strlen($bytes) > $maxBytes) {
            throw new InvalidArgumentException('Invalid datagram size.');
        }
    }

    public function size(): int
    {
        return strlen($this->bytes);
    }
}
