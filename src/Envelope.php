<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse;

use InvalidArgumentException;
use stdClass;

/** Immutable snapshot of a validated v1 JSON envelope. */
final readonly class Envelope
{
    private string $json;

    /** @param array<mixed> $errors */
    public function __construct(
        public int $status,
        public string $code,
        mixed $data = null,
        array $errors = [],
        ?stdClass $meta = null,
    ) {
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
        $normalized = [];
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
            $normalized[] = $error;
        }
        $wire = (object) [
            'version' => 1,
            'status' => $status,
            'code' => $code,
            'data' => $data,
            'errors' => $normalized,
            'meta' => $meta ?? new stdClass(),
        ];
        $json = json_encode($wire, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION, 64);
        $snapshot = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        self::validateNumbers($snapshot);
        $this->json = $json;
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
        return $this->snapshot()->data;
    }

    /** @return array<mixed> */
    public function errors(): array
    {
        $errors = $this->snapshot()->errors;
        if (!is_array($errors)) {
            throw new \LogicException('Invalid internal error snapshot.');
        }
        return $errors;
    }

    public function meta(): stdClass
    {
        $meta = $this->snapshot()->meta;
        if (!$meta instanceof stdClass) {
            throw new \LogicException('Invalid internal metadata snapshot.');
        }
        return $meta;
    }

    private function snapshot(): stdClass
    {
        $snapshot = json_decode($this->json, false, 64, JSON_THROW_ON_ERROR);
        if (!$snapshot instanceof stdClass) {
            throw new \LogicException('Invalid internal envelope snapshot.');
        }
        return $snapshot;
    }
}
