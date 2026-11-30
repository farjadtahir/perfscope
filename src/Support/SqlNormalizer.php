<?php

declare(strict_types=1);

namespace Perfscope\Support;

/**
 * Reduces an SQL statement to a "fingerprint" so similar queries can be grouped.
 *
 * Two queries that differ only in their literal values, for example
 * "SELECT * FROM users WHERE id = 4" and "SELECT * FROM users WHERE id = 9",
 * produce the same fingerprint. Counting queries per fingerprint is how the
 * profiler spots the classic N+1 problem, where one request runs the same
 * statement again and again with a different id each time.
 *
 * This is a deliberately small, regular expression based approach. It is not
 * a full SQL parser, which keeps it fast and dependency free. It only has to
 * be good enough to group repeated statements.
 */
final class SqlNormalizer
{
    /**
     * Statements longer than this are cut before normalising, so one huge
     * bulk insert cannot make the regular expressions slow.
     */
    private const MAX_INPUT_BYTES = 5_000;

    /**
     * A single quoted SQL string, allowing backslash escapes and doubled
     * quotes. Possessive quantifiers keep the match fast on long input.
     */
    private const STRING_LITERAL = <<<'REGEX'
        ~'(?:[^'\\]++|\\.|'')*+'~s
        REGEX;

    public static function fingerprint(string $sql): string
    {
        $text = substr($sql, 0, self::MAX_INPUT_BYTES);

        // Replace quoted strings first, so digits inside them are not touched twice.
        $text = preg_replace(self::STRING_LITERAL, '?', $text) ?? $text;

        // Replace standalone numbers. Digits inside names such as "table1" are kept.
        $text = preg_replace('~\b\d+(?:\.\d+)?\b~', '?', $text) ?? $text;

        // Treat "IN (?, ?, ?)" and "IN (?)" as the same shape.
        $text = preg_replace('~\bin\s*\(\s*\?(?:\s*,\s*\?)*\s*\)~i', 'in (?)', $text) ?? $text;

        // Collapse whitespace and ignore letter case.
        $text = preg_replace('~\s+~', ' ', $text) ?? $text;

        return strtolower(trim($text));
    }
}
