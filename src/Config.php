<?php

declare(strict_types=1);

namespace Perfscope;

use InvalidArgumentException;

/**
 * Immutable settings for a Profiler.
 *
 * Every option has a sensible default, so `new Config()` is a valid starting
 * point. There are two ways to create one:
 *
 *  1. Directly, with named arguments. The profiler is enabled unless you say
 *     otherwise. Use this when you control exactly when profiling happens.
 *
 *  2. Config::fromEnvironment(). The profiler stays OFF unless the
 *     PERFSCOPE_ENABLED environment variable is truthy. Use this when the
 *     profiler ships with your code and you want a safe production default.
 */
final readonly class Config
{
    /**
     * @param bool $enabled when false, every profiler call becomes a cheap no op
     * @param float $slowSpanMs spans at or above this duration are reported as slow
     * @param float $slowQueryMs queries at or above this duration are reported as slow
     * @param int $duplicateQueryThreshold how many times one query shape must repeat to be flagged
     * @param bool $captureBindings store bound parameter values (off by default, they can hold personal data)
     * @param int $maxSqlLength longest SQL text kept per query, in bytes
     * @param int $maxSpans safety cap on recorded spans, protects memory in long running processes
     * @param int $maxQueries safety cap on recorded queries
     * @param bool $strict throw on misuse (for example stopping a span that was never started)
     */
    public function __construct(
        public bool $enabled = true,
        public float $slowSpanMs = 100.0,
        public float $slowQueryMs = 50.0,
        public int $duplicateQueryThreshold = 3,
        public bool $captureBindings = false,
        public int $maxSqlLength = 2_000,
        public int $maxSpans = 10_000,
        public int $maxQueries = 5_000,
        public bool $strict = false,
    ) {
        if ($slowSpanMs < 0.0 || $slowQueryMs < 0.0) {
            throw new InvalidArgumentException('Slow thresholds must be zero or greater.');
        }

        if ($duplicateQueryThreshold < 2) {
            throw new InvalidArgumentException('The duplicate query threshold must be at least 2.');
        }

        if ($maxSqlLength < 1 || $maxSpans < 1 || $maxQueries < 1) {
            throw new InvalidArgumentException('Size limits must be at least 1.');
        }
    }

    /**
     * Builds a configuration from environment variables.
     *
     * Profiling is OFF unless PERFSCOPE_ENABLED is set to a truthy value such
     * as 1, true, yes or on. Invalid numbers fall back to the defaults instead
     * of throwing, because a typo in an environment file should never take an
     * application down.
     *
     * Variables, all using the given prefix:
     *  ENABLED, SLOW_SPAN_MS, SLOW_QUERY_MS, DUPLICATE_THRESHOLD, CAPTURE_BINDINGS
     */
    public static function fromEnvironment(string $prefix = 'PERFSCOPE_'): self
    {
        $defaults = new self();

        return new self(
            enabled: self::readBool($prefix . 'ENABLED', false),
            slowSpanMs: self::readFloat($prefix . 'SLOW_SPAN_MS', $defaults->slowSpanMs),
            slowQueryMs: self::readFloat($prefix . 'SLOW_QUERY_MS', $defaults->slowQueryMs),
            duplicateQueryThreshold: self::readInt(
                $prefix . 'DUPLICATE_THRESHOLD',
                $defaults->duplicateQueryThreshold,
                2,
            ),
            captureBindings: self::readBool($prefix . 'CAPTURE_BINDINGS', false),
        );
    }

    /**
     * Looks a variable up in the process environment first, then in $_ENV and
     * $_SERVER. Frameworks that load a .env file usually fill one of these.
     */
    private static function read(string $name): ?string
    {
        $value = getenv($name);

        if ($value === false) {
            $value = $_ENV[$name] ?? $_SERVER[$name] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function readBool(string $name, bool $default): bool
    {
        $raw = self::read($name);

        if ($raw === null) {
            return $default;
        }

        return filter_var($raw, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    private static function readFloat(string $name, float $default): float
    {
        $raw = self::read($name);

        if ($raw === null || !is_numeric($raw) || (float) $raw < 0.0) {
            return $default;
        }

        return (float) $raw;
    }

    private static function readInt(string $name, int $default, int $minimum): int
    {
        $raw = self::read($name);

        if ($raw === null) {
            return $default;
        }

        $value = filter_var($raw, FILTER_VALIDATE_INT);

        return is_int($value) && $value >= $minimum ? $value : $default;
    }
}
