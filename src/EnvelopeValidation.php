<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse;

use InvalidArgumentException;
use stdClass;

/** Internal shared v1 envelope semantics. Codec-specific validation stays outside. */
final class EnvelopeValidation
{
    /** Validate shape and application semantics without copying payload data. */
    public static function validate(mixed $value): stdClass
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
        return $value;
    }

    private static function validateCode(string $code): void
    {
        if (!preg_match('/\A[A-Z][A-Z0-9_]{0,63}\z/D', $code)) {
            throw new InvalidArgumentException('Invalid response code.');
        }
    }

    public static function validateNumber(int|float $value): void
    {
        if (!is_finite((float) $value) || (floor((float) $value) === (float) $value && abs($value) > 9007199254740991)) {
            throw new InvalidArgumentException('Unsafe structured number; use a string for large identifiers.');
        }
    }

    /** For values already parsed by a bounded native JSON decoder. */
    public static function validateNumbers(mixed $value): void
    {
        if (is_int($value) || is_float($value)) {
            self::validateNumber($value);
        } elseif (is_array($value) || $value instanceof stdClass) {
            foreach ($value instanceof stdClass ? get_object_vars($value) : $value as $item) {
                self::validateNumbers($item);
            }
        }
    }

}
