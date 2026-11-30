<?php

declare(strict_types=1);

namespace Perfscope;

use Perfscope\Advice\Advisor;
use Perfscope\Advice\Advisory;
use Perfscope\Environment\Environment;
use Perfscope\Environment\RequestContext;

/**
 * The finished result of a profiling session.
 *
 * A Report is a read only snapshot: everything the profiler recorded plus the
 * calculations most people want (slowest spans, repeated queries, time per
 * category). Reporters turn it into text, JSON or HTML, and sinks decide where
 * that output goes.
 */
final readonly class Report
{
    /**
     * @param int $generatedAt Unix timestamp of when the report was created
     * @param int $totalNs length of the whole profile in nanoseconds
     * @param float $preBootMs time between the request starting and the profiler being created
     * @param list<Span> $spans every span, in the order they started
     * @param list<Mark> $marks
     * @param list<QueryRecord> $queries
     */
    public function __construct(
        public int $generatedAt,
        public int $totalNs,
        public float $preBootMs,
        public array $spans,
        public array $marks,
        public array $queries,
        public Environment $environment,
        public RequestContext $context,
        public Config $config,
        public int $droppedSpans = 0,
        public int $droppedQueries = 0,
    ) {}

    public function totalMs(): float
    {
        return $this->totalNs / 1_000_000;
    }

    /**
     * Combined time of every recorded query.
     *
     * Queries are tracked separately from spans, so this is the figure to read
     * for "how long did we wait on the database".
     */
    public function queryTotalNs(): int
    {
        $total = 0;

        foreach ($this->queries as $query) {
            $total += $query->durationNs;
        }

        return $total;
    }

    /**
     * Time that fell outside every top level span.
     *
     * A large value means the profile has blind spots. Add spans around the
     * work that is not covered yet.
     */
    public function untrackedNs(): int
    {
        $covered = 0;

        foreach ($this->spans as $span) {
            if ($span->parentId === null) {
                $covered += $span->durationNs();
            }
        }

        return max(0, $this->totalNs - $covered);
    }

    /**
     * Spans ordered by self time, the slowest first.
     *
     * @return list<Span>
     */
    public function spansBySelfTime(int $limit = 10): array
    {
        $spans = $this->spans;

        usort($spans, static fn (Span $a, Span $b): int => $b->selfNs() <=> $a->selfNs());

        return array_slice($spans, 0, max(0, $limit));
    }

    /**
     * Spans at or above the configured slow threshold, the slowest first.
     *
     * @return list<Span>
     */
    public function slowSpans(): array
    {
        $threshold = $this->config->slowSpanMs;
        $slow = array_values(array_filter(
            $this->spans,
            static fn (Span $span): bool => $span->durationMs() >= $threshold,
        ));

        usort($slow, static fn (Span $a, Span $b): int => $b->durationNs() <=> $a->durationNs());

        return $slow;
    }

    /**
     * Queries at or above the configured slow threshold, the slowest first.
     *
     * @return list<QueryRecord>
     */
    public function slowQueries(): array
    {
        $threshold = $this->config->slowQueryMs;
        $slow = array_values(array_filter(
            $this->queries,
            static fn (QueryRecord $query): bool => $query->durationMs() >= $threshold,
        ));

        usort($slow, static fn (QueryRecord $a, QueryRecord $b): int => $b->durationNs <=> $a->durationNs);

        return $slow;
    }

    /**
     * Query shapes that ran at least the configured number of times.
     *
     * @return list<DuplicateQuery>
     */
    public function duplicateQueries(): array
    {
        /** @var array<string, array{sql: string, count: int, totalNs: int}> $groups */
        $groups = [];

        foreach ($this->queries as $query) {
            $key = $query->fingerprint;
            $group = $groups[$key] ?? ['sql' => $query->sql, 'count' => 0, 'totalNs' => 0];
            $group['count'] += 1;
            $group['totalNs'] += $query->durationNs;
            $groups[$key] = $group;
        }

        $duplicates = [];

        foreach ($groups as $group) {
            if ($group['count'] >= $this->config->duplicateQueryThreshold) {
                $duplicates[] = new DuplicateQuery($group['sql'], $group['count'], $group['totalNs']);
            }
        }

        usort(
            $duplicates,
            static fn (DuplicateQuery $a, DuplicateQuery $b): int => [$b->count, $b->totalNs] <=> [$a->count, $a->totalNs],
        );

        return $duplicates;
    }

    /**
     * Self time and span count grouped by category.
     *
     * Self time is used so nested spans are never counted twice. The values
     * add up to the time covered by spans.
     *
     * @return array<string, CategoryTotal> the busiest category first
     */
    public function categoryTotals(): array
    {
        $counts = [];
        $selfTimes = [];

        foreach ($this->spans as $span) {
            $counts[$span->category] = ($counts[$span->category] ?? 0) + 1;
            $selfTimes[$span->category] = ($selfTimes[$span->category] ?? 0) + $span->selfNs();
        }

        arsort($selfTimes);

        $totals = [];

        foreach ($selfTimes as $category => $selfNs) {
            $totals[(string) $category] = new CategoryTotal($counts[$category], $selfNs);
        }

        return $totals;
    }

    /**
     * Plain language notes about the profile. Computed on demand.
     *
     * @return list<Advisory>
     */
    public function advisories(): array
    {
        return Advisor::analyse($this);
    }

    /**
     * Everything in the report as plain arrays, ready for json_encode().
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $categories = [];

        foreach ($this->categoryTotals() as $name => $totals) {
            $categories[$name] = [
                'count' => $totals->count,
                'self_ms' => round($totals->selfMs(), 4),
            ];
        }

        return [
            'generated_at' => gmdate('c', $this->generatedAt),
            'context' => $this->context->toArray(),
            'total_ms' => round($this->totalMs(), 4),
            'pre_boot_ms' => round($this->preBootMs, 4),
            'untracked_ms' => round($this->untrackedNs() / 1_000_000, 4),
            'spans' => array_map(static fn (Span $span): array => $span->toArray(), $this->spans),
            'marks' => array_map(static fn (Mark $mark): array => $mark->toArray(), $this->marks),
            'categories' => $categories,
            'queries' => [
                'count' => count($this->queries),
                'total_ms' => round($this->queryTotalNs() / 1_000_000, 4),
                'items' => array_map(static fn (QueryRecord $query): array => $query->toArray(), $this->queries),
                'repeated' => array_map(
                    static fn (DuplicateQuery $duplicate): array => $duplicate->toArray(),
                    $this->duplicateQueries(),
                ),
            ],
            'advisories' => array_map(
                static fn (Advisory $advisory): array => $advisory->toArray(),
                $this->advisories(),
            ),
            'dropped' => [
                'spans' => $this->droppedSpans,
                'queries' => $this->droppedQueries,
            ],
            'environment' => $this->environment->toArray(),
        ];
    }
}
