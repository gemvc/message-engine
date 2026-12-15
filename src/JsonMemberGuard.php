<?php
declare(strict_types=1);

namespace Gemvc\GemvcResponse;

use InvalidArgumentException;
use LogicException;

/**
 * Checks member uniqueness in already validated JSON.
 * PHP's native decoder remains the authority for JSON syntax and depth.
 * @internal
 */
final class JsonMemberGuard
{
    public static function enforce(string $json): void
    {
        $offset = 0;
        self::value($json, $offset);
    }

    private static function whitespace(string $json, int &$offset): void
    {
        $offset += strspn($json, " \t\r\n", $offset);
    }

    private static function stringEnd(string $json, int &$offset): void
    {
        ++$offset;
        $length = strlen($json);
        while ($offset < $length) {
            // Scan ordinary bytes in native code; only escapes require PHP work.
            $offset += strcspn($json, "\"\\", $offset);
            if ($offset >= $length) {
                break;
            }
            if ($json[$offset] === '"') {
                ++$offset;
                return;
            }
            $offset += 2; // escape and escaped byte, syntax already validated
        }
        throw new LogicException('Invalid validated JSON string.');
    }

    private static function value(string $json, int &$offset): void
    {
        self::whitespace($json, $offset);
        $char = $json[$offset] ?? '';
        if ($char === '"') {
            self::stringEnd($json, $offset);
            return;
        }
        if ($char !== '{' && $char !== '[') {
            $offset += strcspn($json, ",]} \t\r\n", $offset);
            return;
        }
        $object = $char === '{';
        $end = $object ? '}' : ']';
        ++$offset;
        self::whitespace($json, $offset);
        $seen = [];
        if (($json[$offset] ?? '') === $end) {
            ++$offset;
            return;
        }
        while (true) {
            if ($object) {
                $start = $offset;
                self::stringEnd($json, $offset);
                // Plain UTF-8 keys are already validated by the native parser.
                // Decode only keys containing escapes, preserving equivalence.
                $key = substr($json, $start + 1, $offset - $start - 2);
                if (str_contains($key, '\\')) {
                    $key = json_decode('"' . $key . '"', false, 2, JSON_THROW_ON_ERROR);
                    if (!is_string($key)) {
                        throw new LogicException('Invalid validated JSON member.');
                    }
                }
                // Prefix avoids PHP coercion of numeric string keys.
                $index = ':' . $key;
                if (isset($seen[$index])) {
                    throw new InvalidArgumentException('Duplicate JSON member.');
                }
                $seen[$index] = true;
                self::whitespace($json, $offset);
                ++$offset; // colon, validated by native parser
            }
            self::value($json, $offset);
            self::whitespace($json, $offset);
            if (($json[$offset] ?? '') === $end) {
                ++$offset;
                return;
            }
            ++$offset; // comma, validated by native parser
            self::whitespace($json, $offset);
        }
    }
}
