<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse;

use InvalidArgumentException;

final readonly class Decoder
{
    public function __construct(private int $maxBytes = 1048576)
    {
        if ($maxBytes < 1) {
            throw new InvalidArgumentException('Invalid body limit.');
        }
    }

    public function decode(string $body, int $httpStatus, string $contentType): Envelope
    {
        if (strlen($body) > $this->maxBytes) {
            throw new InvalidArgumentException('Response body exceeds limit.');
        }
        if (strtolower(trim(explode(';', $contentType, 2)[0])) !== 'application/vnd.gemvc+json') {
            throw new InvalidArgumentException('Unsupported media type.');
        }
        return Envelope::fromJson($body, $httpStatus, $this->maxBytes);
    }
}
