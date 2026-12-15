<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse;

use InvalidArgumentException;
use stdClass;

/** Immutable snapshot of a validated v1 JSON envelope. */
final readonly class Envelope
{
    private string $json;
    private stdClass $wire;
    public int $status;
    public string $code;

    /** @param array<mixed> $errors */
    public function __construct(
        int $status,
        string $code,
        mixed $data = null,
        array $errors = [],
        ?stdClass $meta = null,
        ?string $rawJson = null,
        int $maxBytes = 1048576,
    ) {
        $json = $rawJson ?? json_encode((object) [
            'version' => 1, 'status' => $status, 'code' => $code,
            'data' => $data, 'errors' => $errors, 'meta' => $meta ?? new stdClass(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION, 64);
        if ($rawJson !== null && ($maxBytes < 1 || strlen($json) > $maxBytes)) {
            throw new InvalidArgumentException('Response body exceeds limit.');
        }
        $wire = self::validate($json, $status, $rawJson !== null);
        $this->status = $status;
        $validatedCode = $wire->code;
        if (!is_string($validatedCode)) {
            throw new \LogicException('Invalid internal response code.');
        }
        $this->code = $validatedCode;
        $this->json = $json;
        $this->wire = $wire;
    }

    /** Decode once, validate and retain the original wire bytes. */
    public static function fromJson(string $json, int $httpStatus, int $maxBytes = 1048576): self
    {
        if ($maxBytes < 1 || strlen($json) > $maxBytes) {
            throw new InvalidArgumentException('Response body exceeds limit.');
        }
        return new self($httpStatus, 'SUCCESS', rawJson: $json, maxBytes: $maxBytes);
    }

    private static function validate(string $json, int $httpStatus, bool $checkMembers): stdClass
    {
        $wire = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        if ($checkMembers) {
            JsonMemberGuard::enforce($json);
        }
        if (!$wire instanceof stdClass) {
            throw new InvalidArgumentException('Expected an envelope object.');
        }
        $keys = array_keys(get_object_vars($wire));
        sort($keys);
        if ($keys !== ['code', 'data', 'errors', 'meta', 'status', 'version']
            || $wire->version !== 1 || !is_int($wire->status)
            || $wire->status !== $httpStatus || !is_string($wire->code)
            || !is_array($wire->errors) || !$wire->meta instanceof stdClass) {
            throw new InvalidArgumentException('Invalid protocol envelope.');
        }
        $status = $wire->status;
        $code = $wire->code;
        $data = $wire->data;
        $errors = $wire->errors;
        if ($status < 200 || $status > 599 || in_array($status, [204, 205, 304], true)) {
            throw new InvalidArgumentException('Unsupported response status.');
        }
        self::validateCode($code);
        if (!array_is_list($errors)) {
            throw new InvalidArgumentException('Errors must be a list.');
        }
        if (($status < 300 && $errors !== []) || ($status >= 400 && ($errors === [] || $data !== null))) {
            throw new InvalidArgumentException('Status and payload are inconsistent.');
        }
        foreach ($errors as $error) {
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
        self::validateNumbers($wire);
        return $wire;
    }

    private static function validateCode(string $code): void
    {
        if (!preg_match('/\A[A-Z][A-Z0-9_]{0,63}\z/D', $code)) {
            throw new InvalidArgumentException('Invalid response code.');
        }
    }

    private static function validateNumbers(mixed $value): void
    {
        if (is_int($value) || is_float($value)) {
            if (!is_finite((float) $value) || (floor((float) $value) === (float) $value && abs($value) > 9007199254740991)) {
                throw new InvalidArgumentException('Unsafe JSON number; use a string for large identifiers.');
            }
        } elseif (is_array($value) || $value instanceof stdClass) {
            foreach ($value instanceof stdClass ? get_object_vars($value) : $value as $item) {
                self::validateNumbers($item);
            }
        }
    }

    public function isSuccessful(): bool
    {
        return $this->status < 300;
    }

    public function json(): string
    {
        return $this->json;
    }

    public function data(): mixed
    {
        return self::copy($this->wire->data);
    }

    /** @return array<mixed> */
    public function errors(): array
    {
        $errors = self::copy($this->wire->errors);
        if (!is_array($errors)) {
            throw new \LogicException('Invalid internal error snapshot.');
        }
        return $errors;
    }

    public function meta(): stdClass
    {
        $meta = self::copy($this->wire->meta);
        if (!$meta instanceof stdClass) {
            throw new \LogicException('Invalid internal metadata snapshot.');
        }
        return $meta;
    }

    /** Deep defensive copy; scalar strings use PHP copy-on-write. */
    private static function copy(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $result = new stdClass();
            foreach (get_object_vars($value) as $key => $item) {
                $result->{(string) $key} = self::copy($item);
            }
            return $result;
        }
        if (is_array($value)) {
            return array_map(self::copy(...), $value);
        }
        return $value;
    }
}
