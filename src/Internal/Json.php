<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Internal;

use Mplx\Academicai\Exception\LimitException;

/**
 * Reading JSON strictly. Objects are kept as `stdClass`, so an empty object is
 * not taken for an empty list.
 *
 * @internal
 */
final class Json
{
    private const int DEPTH = 512;

    /**
     * @throws \JsonException when the text is not JSON
     * @throws LimitException when it nests too deep
     */
    public static function decode(string $text): mixed
    {
        try {
            return json_decode($text, false, self::DEPTH, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            if ($e->getCode() === \JSON_ERROR_DEPTH) {
                throw new LimitException('academicai: the JSON nests too deep');
            }
            throw $e;
        }
    }

    /** Encode a request's body, refusing what JSON cannot hold. */
    public static function encode(mixed $value, string $what): string
    {
        $flags = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE
            | \JSON_PRESERVE_ZERO_FRACTION;
        try {
            return json_encode($value, $flags);
        } catch (\JsonException $e) {
            throw Text::refusal(
                "{$what}: the request cannot be written as JSON: " . Text::cleaned($e->getMessage(), 200),
            );
        }
    }

    /** A decoded value with its objects as arrays. */
    public static function toArrays(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        }
        return \is_array($value) ? array_map(self::toArrays(...), $value) : $value;
    }

    /** A value with its arrays that are not lists as objects. */
    public static function toObjects(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        $items = array_map(self::toObjects(...), $value);
        return array_is_list($value) ? $items : (object) $items;
    }

    /** The value at a JSON pointer without escapes, `Missing::Value` when there is none. */
    public static function at(mixed $value, string $pointer): mixed
    {
        foreach (\array_slice(explode('/', $pointer), 1) as $key) {
            if ($value instanceof \stdClass && property_exists($value, $key)) {
                $value = $value->{$key};
            } elseif (\is_array($value) && ctype_digit($key) && \array_key_exists((int) $key, $value)) {
                $value = $value[(int) $key];
            } else {
                return Missing::Value;
            }
        }
        return $value;
    }

    /** A JSON value's type, as an error names it. */
    public static function typeOf(mixed $value): string
    {
        return match (true) {
            $value === Missing::Value => 'missing',
            $value instanceof \stdClass => 'map',
            \is_array($value) => 'list',
            default => get_debug_type($value),
        };
    }

    public static function isUnset(mixed $value, string $pointer): bool
    {
        $found = self::at($value, $pointer);
        return $found === Missing::Value || $found === null;
    }

    /** A string, '' when absent or null. */
    public static function textAt(mixed $value, string $pointer, string $what): string
    {
        $found = self::at($value, $pointer);
        if (\is_string($found)) {
            return $found;
        }
        return self::isUnset($value, $pointer) ? '' : throw self::wrongType($found, $pointer, 'a string', $what);
    }

    /** An integer, 0 when absent or null. */
    public static function intAt(mixed $value, string $pointer, string $what): int
    {
        $found = self::at($value, $pointer);
        if (\is_int($found)) {
            return $found;
        }
        return self::isUnset($value, $pointer) ? 0 : throw self::wrongType($found, $pointer, 'an integer', $what);
    }

    /** A number, 0.0 when absent or null. */
    public static function floatAt(mixed $value, string $pointer, string $what): float
    {
        $found = self::at($value, $pointer);
        if (\is_int($found) || \is_float($found)) {
            return (float) $found;
        }
        return self::isUnset($value, $pointer) ? 0.0 : throw self::wrongType($found, $pointer, 'a number', $what);
    }

    /** A boolean, false when absent or null. */
    public static function boolAt(mixed $value, string $pointer, string $what): bool
    {
        $found = self::at($value, $pointer);
        if (\is_bool($found)) {
            return $found;
        }
        return self::isUnset($value, $pointer) ? false : throw self::wrongType($found, $pointer, 'a boolean', $what);
    }

    /**
     * A list, refused when it is anything else.
     *
     * @return list<mixed>
     */
    public static function listAt(mixed $value, string $pointer, string $what): array
    {
        $found = self::at($value, $pointer);
        if (!\is_array($found)) {
            throw Text::refusal(
                "{$what}: the reply's " . Text::shown($pointer) . ' is ' . self::typeOf($found) . ', not a list',
            );
        }
        return array_values($found);
    }

    /**
     * A list, empty when absent or null.
     *
     * @return list<mixed>
     */
    public static function optionalListAt(mixed $value, string $pointer, string $what): array
    {
        return self::isUnset($value, $pointer) ? [] : self::listAt($value, $pointer, $what);
    }

    public static function checkMap(mixed $value, string $where, string $what): void
    {
        if (!$value instanceof \stdClass) {
            throw Text::refusal("{$what}: the reply's " . Text::shown($where) . ' is not an object');
        }
    }

    /** The `data` of a reply's envelope, refused when it is missing. */
    public static function dataOf(mixed $reply, string $what): mixed
    {
        if (self::isUnset($reply, '/data')) {
            throw Text::refusal("{$what}: the reply has no data");
        }
        return self::at($reply, '/data');
    }

    private static function wrongType(mixed $found, string $pointer, string $wanted, string $what): \Throwable
    {
        return Text::refusal(
            "{$what}: " . Text::shown($pointer) . ' is a ' . self::typeOf($found) . ", not {$wanted}",
        );
    }
}
