<?php

declare(strict_types=1);

namespace Perfscope\Support;

/**
 * Small helpers that turn raw numbers into readable text.
 *
 * Everything here is pure and static, so the formatting rules live in exactly
 * one place and every reporter shows numbers the same way.
 */
final class Format
{
    private const NANOSECONDS_PER_MILLISECOND = 1_000_000;

    /**
     * Formats a duration given in milliseconds, switching to seconds when the
     * value is large enough that seconds read more naturally.
     */
    public static function milliseconds(float $milliseconds): string
    {
        if ($milliseconds >= 1_000.0) {
            return number_format($milliseconds / 1_000.0, 2, '.', '') . ' s';
        }

        return number_format($milliseconds, 2, '.', '') . ' ms';
    }

    /**
     * Formats a duration given in whole nanoseconds as milliseconds or seconds.
     */
    public static function nanoseconds(int $nanoseconds): string
    {
        return self::milliseconds($nanoseconds / self::NANOSECONDS_PER_MILLISECOND);
    }

    /**
     * Formats a duration in nanoseconds using whichever unit keeps the number
     * short. Micro benchmarks need this because a single call can take only a
     * few hundred nanoseconds, which would show up as 0.00 ms.
     */
    public static function adaptive(float $nanoseconds): string
    {
        return match (true) {
            $nanoseconds < 1_000.0 => number_format($nanoseconds, 0, '.', '') . ' ns',
            $nanoseconds < 1_000_000.0 => number_format($nanoseconds / 1_000.0, 2, '.', '') . ' us',
            $nanoseconds < 1_000_000_000.0 => number_format($nanoseconds / 1_000_000.0, 2, '.', '') . ' ms',
            default => number_format($nanoseconds / 1_000_000_000.0, 2, '.', '') . ' s',
        };
    }

    /**
     * Formats a byte count using binary units (1 KB is 1024 bytes).
     */
    public static function bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) abs($bytes);
        $unit = 0;

        while ($value >= 1024.0 && $unit < count($units) - 1) {
            $value /= 1024.0;
            ++$unit;
        }

        if ($unit === 0) {
            return abs($bytes) . ' B';
        }

        return number_format($value, 2, '.', '') . ' ' . $units[$unit];
    }

    /**
     * Formats a memory change. Growth is shown with a plus sign. A drop in
     * memory use is spelled out in words so the text stays easy to scan.
     */
    public static function signedBytes(int $bytes): string
    {
        if ($bytes < 0) {
            return 'freed ' . self::bytes($bytes);
        }

        return '+' . self::bytes($bytes);
    }

    /**
     * Formats a fraction between 0 and 1 as a percentage.
     */
    public static function percent(float $fraction): string
    {
        return number_format($fraction * 100.0, 1, '.', '') . '%';
    }

    /**
     * Combines a count with the right singular or plural noun, for example
     * "1 query" or "5 queries".
     */
    public static function plural(int $count, string $singular, ?string $plural = null): string
    {
        return $count . ' ' . ($count === 1 ? $singular : ($plural ?? $singular . 's'));
    }

    /**
     * Shortens text to a maximum number of bytes, adding an ellipsis when
     * something was cut. Multibyte aware when mbstring is available, so a
     * multibyte character is never split in half.
     */
    public static function truncate(string $text, int $maxBytes): string
    {
        if ($maxBytes < 4 || strlen($text) <= $maxBytes) {
            return $text;
        }

        $keep = $maxBytes - 3;
        $head = function_exists('mb_strcut')
            ? mb_strcut($text, 0, $keep, 'UTF-8')
            : substr($text, 0, $keep);

        return $head . '...';
    }
}
