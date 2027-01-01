<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Internal;

use Mplx\Academicai\Exception\AcademicaiException;

/**
 * Text made safe for a message, and the checks of the arguments.
 *
 * @internal
 */
final class Text
{
    // control characters, and the bidi controls that reorder a terminal line
    private const string UNSHOWN = '/[\x00-\x1f\x7f-\x9f\x{061c}\x{200b}-\x{200f}\x{2028}-\x{202e}'
        . '\x{2060}-\x{2069}\x{feff}]/u';

    /** An error that no service answered. */
    public static function refusal(string $message): AcademicaiException
    {
        return new AcademicaiException('academicai: ' . $message);
    }

    /** Server-controlled text made safe for a message. */
    public static function cleaned(string $text, int $most): string
    {
        $text = mb_scrub($text, 'UTF-8');
        if (mb_strlen($text, 'UTF-8') > $most) {
            $text = mb_substr($text, 0, $most, 'UTF-8') . '...';
        }
        return (string) preg_replace(self::UNSHOWN, '?', $text);
    }

    /** Text quoted for a message. */
    public static function shown(string $text): string
    {
        return '"' . self::cleaned($text, 200) . '"';
    }

    /** Server text with the client's secret masked, should the service echo it. */
    public static function unsecret(string $text, #[\SensitiveParameter] string $secret): string
    {
        return $secret === '' ? $text : str_replace($secret, '***', $text);
    }

    public static function isBlank(string $text): bool
    {
        return mb_trim($text, encoding: 'UTF-8') === '';
    }

    public static function checkRange(int $value, int $low, int $high, string $what): void
    {
        if ($value < $low || $value > $high) {
            throw self::refusal("{$what} must be {$low} to {$high}, got {$value}");
        }
    }

    /** An id checked before it goes into a path (the service's are UUIDs). */
    public static function idOf(string $id, string $what): string
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $id) !== 1) {
            throw self::refusal(
                "{$what} is 1 to 100 letters, digits, - and _, got " . self::shown($id),
            );
        }
        return $id;
    }

    public static function checkField(string $value, int $most, string $what): void
    {
        self::checkUnicode($value, $what);
        if (self::isBlank($value)) {
            throw self::refusal("{$what} is blank");
        }
        $chars = mb_strlen($value, 'UTF-8');
        if ($chars > $most) {
            throw self::refusal("{$what} is at most {$most} characters, got {$chars}");
        }
    }

    public static function checkUnicode(#[\SensitiveParameter] string $value, string $what): void
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw self::refusal("{$what} is not valid UTF-8");
        }
    }
}
