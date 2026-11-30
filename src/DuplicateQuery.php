<?php

declare(strict_types=1);

namespace Perfscope;

/**
 * A group of queries that share the same shape and ran several times.
 *
 * A high count for one fingerprint is the signature of an N+1 problem: code
 * that loads a list and then runs one extra query per row instead of loading
 * everything in a single query.
 */
final readonly class DuplicateQuery
{
    /**
     * @param string $sql an example statement from the group
     * @param int $count how many times this shape ran
     * @param int $totalNs combined time of every run
     */
    public function __construct(
        public string $sql,
        public int $count,
        public int $totalNs,
    ) {}

    public function totalMs(): float
    {
        return $this->totalNs / 1_000_000;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'sql' => $this->sql,
            'count' => $this->count,
            'total_ms' => round($this->totalMs(), 4),
        ];
    }
}
