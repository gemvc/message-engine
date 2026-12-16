<?php
declare(strict_types=1);

namespace Gemvc\MessageEngine;

use Gemvc\MessageEngine\Transport\Http\BufferedDecoder;

/** Compatibility facade for the JSON/HTTP v1 profile. */
final readonly class Decoder
{
    private BufferedDecoder $adapter;

    public function __construct(int $maxBytes = 1048576)
    {
        $this->adapter = new BufferedDecoder($maxBytes);
    }

    public function decode(string $body, int $httpStatus, string $contentType): Envelope
    {
        return $this->adapter->legacyJson($body, $httpStatus, $contentType);
    }
}
