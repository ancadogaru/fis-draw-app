<?php

namespace App\Domain\Draw;

use InvalidArgumentException;

/**
 * JSON Canonicalization Scheme (RFC 8785), restricted to the value types the
 * draw evidence uses: objects, lists, strings, integers, booleans and null.
 * Floats are refused on purpose: seeding values are carried as decimal strings
 * so PHP, JavaScript and Python always produce identical bytes.
 */
final class CanonicalJson
{
    public static function encode(mixed $value): string
    {
        if ($value === null || is_bool($value) || is_int($value)) {
            return json_encode($value);
        }

        if (is_float($value)) {
            throw new InvalidArgumentException('Floats are not allowed in canonical JSON; use decimal strings.');
        }

        if (is_string($value)) {
            return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return '['.implode(',', array_map(self::encode(...), $value)).']';
            }

            $keys = array_map('strval', array_keys($value));
            usort($keys, self::compareKeys(...));
            $parts = [];
            foreach ($keys as $key) {
                $parts[] = self::encode($key).':'.self::encode($value[$key]);
            }

            return '{'.implode(',', $parts).'}';
        }

        throw new InvalidArgumentException('Unsupported type in canonical JSON: '.get_debug_type($value));
    }

    public static function hash(mixed $value): string
    {
        return hash('sha256', self::encode($value));
    }

    /** RFC 8785 sorts keys by UTF-16 code units. */
    private static function compareKeys(string $key1, string $key2): int
    {
        return strcmp(mb_convert_encoding($key1, 'UTF-16BE', 'UTF-8'), mb_convert_encoding($key2, 'UTF-16BE', 'UTF-8'));
    }
}
