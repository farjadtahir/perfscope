<?php

declare(strict_types=1);

namespace Perfscope;

/**
 * One database query observed during the profile.
 *
 * Perfscope does not care which database or library produced the query. Any
 * code that can report an SQL string and a duration can feed the profiler.
 */
final readonly class QueryRecord
{
    /**
     * @param string $sql the statement text, shortened to the configured maximum
     * @param string $fingerprint the statement with literals removed, used to group repeats
     * @param int $startNs when the query began, relative to the profiler start
     * @param int $durationNs how long the query took
     * @param array<int|string, string> $bindings parameter values, empty unless capturing is enabled
     * @param int|null $spanId the span that was open when the query ran, if any
     */
    public function __construct(
        public string $sql,
        public string $fingerprint,
        public int $startNs,
        public int $durationNs,
        public array $bindings,
        public ?int $spanId,
    ) {}

    public function durationMs(): float
    {
        return $this->durationNs / 1_000_000;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'sql' => $this->sql,
            'start_ms' => round($this->startNs / 1_000_000, 4),
            'duration_ms' => round($this->durationMs(), 4),
            'bindings' => $this->bindings,
            'span_id' => $this->spanId,
        ];
    }
}
