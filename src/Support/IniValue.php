<?php

declare(strict_types=1);

namespace Perfscope\Support;

/**
 * Reads values the way php.ini writes them.
 */
final class IniValue
{
    /**
     * Converts a php.ini size such as "128M" or "1G" into bytes.
     *
     * Returns null when the value means "no limit" or cannot be understood,
     * so callers can tell "unlimited" apart from "zero bytes".
     */
    public static function bytes(string $value): ?int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return null;
        }

        if (preg_match('/^(\d+)\s*([kmg]?)b?$/i', $value, $matches) !== 1) {
            return null;
        }

        $number = (int) $matches[1];

        return match (strtolower($matches[2])) {
            'k' => $number * 1024,
            'm' => $number * 1024 * 1024,
            'g' => $number * 1024 * 1024 * 1024,
            default => $number,
        };
    }
}
