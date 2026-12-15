<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse;

use Gemvc\Response\Contracts\CodecInterface;
use InvalidArgumentException;
use stdClass;

/**
 * Bounded structured application response, independent of HTTP and JSON.
 * Raw bytes, ordered streams and datagrams use their separate payload models.
 */
final readonly class SemanticEnvelope
{
    private stdClass $snapshot;

    private function __construct(stdClass $snapshot)
    {
        $this->snapshot = $snapshot;
    }

    /** @param list<stdClass> $errors */
    public static function create(
        int $status,
        string $code,
        mixed $data = null,
        array $errors = [],
        ?stdClass $meta = null,
    ): self {
        return self::fromValue((object) [
            'version' => 1, 'status' => $status, 'code' => $code,
            'data' => $data, 'errors' => $errors, 'meta' => $meta ?? new stdClass(),
        ]);
    }

    public static function fromValue(mixed $value): self
    {
        if (!$value instanceof stdClass) {
            throw new InvalidArgumentException('Expected an envelope object.');
        }
        $keys = array_keys(get_object_vars($value));
        sort($keys);
        if ($keys !== ['code', 'data', 'errors', 'meta', 'status', 'version']
            || $value->version !== 1 || !is_int($value->status)
            || !is_string($value->code) || !is_array($value->errors)
            || !array_is_list($value->errors) || !$value->meta instanceof stdClass) {
            throw new InvalidArgumentException('Invalid protocol envelope.');
        }
        // Preserve the v1 application status vocabulary, without HTTP I/O.
        $status = $value->status;
        if ($status < 200 || $status > 599 || in_array($status, [204, 205, 304], true)) {
            throw new InvalidArgumentException('Unsupported application status.');
        }
        self::validateCode($value->code);
        if (($status < 300 && $value->errors !== [])
            || ($status >= 400 && ($value->errors === [] || $value->data !== null))) {
            throw new InvalidArgumentException('Status and payload are inconsistent.');
        }
        foreach ($value->errors as $error) {
            if (!$error instanceof stdClass) {
                throw new InvalidArgumentException('Error must be an object.');
            }
            $fields = get_object_vars($error);
            if (array_diff(array_keys($fields), ['code', 'message', 'field']) !== []
                || !is_string($fields['code'] ?? null)
                || !is_string($fields['message'] ?? null)
                || $fields['message'] === ''
                || (array_key_exists('field', $fields) && (!is_string($fields['field']) || $fields['field'] === ''))) {
                throw new InvalidArgumentException('Invalid error object.');
            }
            self::validateCode($fields['code']);
        }
        $snapshot = self::copyValue($value, 0);
        if (!$snapshot instanceof stdClass) {
            throw new \LogicException('Invalid envelope snapshot.');
        }
        return new self($snapshot);
    }

    public function value(): stdClass
    {
        $copy = self::copyValue($this->snapshot, 0);
        if (!$copy instanceof stdClass) {
            throw new \LogicException('Invalid envelope snapshot.');
        }
        return $copy;
    }

    public function encode(CodecInterface $codec): string
    {
        return $codec->encode($this->value());
    }

    public static function decode(string $bytes, CodecInterface $codec): self
    {
        return self::fromValue($codec->decode($bytes));
    }

    private static function validateCode(string $code): void
    {
        if (!preg_match('/\A[A-Z][A-Z0-9_]{0,63}\z/D', $code)) {
            throw new InvalidArgumentException('Invalid response code.');
        }
    }

    private static function copyValue(mixed $value, int $depth): mixed
    {
        if ($depth >= 64) {
            throw new InvalidArgumentException('Structured value exceeds depth limit.');
        }
        if ($value === null || is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            if (preg_match('//u', $value) !== 1) {
                throw new InvalidArgumentException('Invalid UTF-8 string.');
            }
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            if (!is_finite((float) $value) || (floor((float) $value) === (float) $value && abs($value) > 9007199254740991)) {
                throw new InvalidArgumentException('Unsafe structured number.');
            }
            return $value;
        }
        if (is_array($value) && array_is_list($value)) {
            $result = [];
            foreach ($value as $item) {
                $result[] = self::copyValue($item, $depth + 1);
            }
            return $result;
        }
        if ($value instanceof stdClass && get_class($value) === stdClass::class) {
            $result = new stdClass();
            foreach (get_object_vars($value) as $key => $item) {
                $key = (string) $key;
                if (preg_match('//u', $key) !== 1 || str_contains($key, "\0")) {
                    throw new InvalidArgumentException('Invalid map key.');
                }
                $result->{$key} = self::copyValue($item, $depth + 1);
            }
            return $result;
        }
        throw new InvalidArgumentException('Unsupported structured value.');
    }
}
