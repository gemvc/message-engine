<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse;

use InvalidArgumentException;
use stdClass;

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
        $value = json_decode($body, false, 64, JSON_THROW_ON_ERROR);
        JsonMemberGuard::enforce($body);
        if (!$value instanceof stdClass) {
            throw new InvalidArgumentException('Expected an envelope object.');
        }
        $keys = array_keys(get_object_vars($value));
        sort($keys);
        if ($keys !== ['code', 'data', 'errors', 'meta', 'status', 'version']
            || $value->version !== 1
            || !is_int($value->status)
            || $value->status !== $httpStatus
            || !is_string($value->code)
            || !is_array($value->errors)
            || !$value->meta instanceof stdClass) {
            throw new InvalidArgumentException('Invalid protocol envelope.');
        }
        return new Envelope($value->status, $value->code, $value->data, $value->errors, $value->meta);
    }
}
