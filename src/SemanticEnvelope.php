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
        $value = EnvelopeValidation::validate($value);
        $snapshot = self::copyValue($value, 0);
        if (!$snapshot instanceof stdClass) {
            throw new \LogicException('Invalid envelope snapshot.');
        }
        return new self($snapshot);
    }

    /** Read the validated status without copying the payload. */
    public function status(): int
    {
        $status = $this->snapshot->status;
        if (!is_int($status)) {
            throw new \LogicException('Invalid envelope status.');
        }
        return $status;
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
            EnvelopeValidation::validateNumber($value);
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
