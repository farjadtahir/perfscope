<?php

declare(strict_types=1);

namespace Perfscope\Advice;

use Perfscope\Report;
use Perfscope\Support\Format;

/**
 * Turns a finished Report into a short list of things worth checking.
 *
 * The rules are intentionally simple and explainable. Each one looks at facts
 * already in the report (environment settings, query shapes, span timings)
 * and says what it noticed and why it matters. Nothing is guessed.
 *
 * Warnings come first, so the most important notes are never buried.
 */
final class Advisor
{
    /**
     * Share of the total time that must fall outside every span before the
     * profile is called poorly covered.
     */
    private const UNTRACKED_SHARE = 0.5;

    /**
     * Profiles shorter than this are too small for the coverage check to mean anything.
     */
    private const UNTRACKED_MINIMUM_MS = 50.0;

    /**
     * Share of the memory limit that triggers the memory warning.
     */
    private const MEMORY_SHARE = 0.8;

    /**
     * @return list<Advisory>
     */
    public static function analyse(Report $report): array
    {
        $advisories = [
            ...self::environmentAdvice($report),
            ...self::queryAdvice($report),
            ...self::spanAdvice($report),
            ...self::coverageAdvice($report),
        ];

        // Stable sort: warnings first, original order kept inside each group.
        usort(
            $advisories,
            static fn (Advisory $a, Advisory $b): int => ($a->severity === Severity::Warning ? 0 : 1)
                <=> ($b->severity === Severity::Warning ? 0 : 1),
        );

        return $advisories;
    }

    /**
     * @return list<Advisory>
     */
    private static function environmentAdvice(Report $report): array
    {
        $environment = $report->environment;
        $advice = [];

        if ($environment->xdebugMode !== null && !in_array($environment->xdebugMode, ['off', ''], true)) {
            $advice[] = new Advisory(
                Severity::Warning,
                'xdebug_active',
                'Xdebug is active (mode: ' . $environment->xdebugMode . '). It slows PHP down a lot, '
                . 'so every timing in this report is inflated. Profile with Xdebug switched off.',
            );
        }

        if (!$environment->opcacheEnabled) {
            $cli = in_array($environment->sapi, ['cli', 'phpdbg'], true);
            $advice[] = new Advisory(
                $cli ? Severity::Info : Severity::Warning,
                'opcache_disabled',
                $cli
                    ? 'OPcache is off for the command line. Production web requests normally run with it on, '
                        . 'so compile time here can be higher than in production.'
                    : 'OPcache is not enabled. Without it PHP recompiles every file on every request.',
            );
        } elseif ($environment->opcacheValidateTimestamps && !in_array($environment->sapi, ['cli', 'phpdbg'], true)) {
            $advice[] = new Advisory(
                Severity::Info,
                'opcache_validate_timestamps',
                'OPcache is checking file timestamps on every request. On a production server that deploys '
                . 'through releases, turning opcache.validate_timestamps off saves file system checks.',
            );
        }

        if ($environment->assertionsActive) {
            $advice[] = new Advisory(
                Severity::Warning,
                'assertions_active',
                'Assertions are being executed (zend.assertions is on). Production servers should have them disabled.',
            );
        }

        $limit = $environment->memoryLimitBytes;

        if ($limit !== null && $limit > 0 && $environment->peakMemoryBytes > $limit * self::MEMORY_SHARE) {
            $advice[] = new Advisory(
                Severity::Warning,
                'memory_near_limit',
                'Peak memory (' . Format::bytes($environment->peakMemoryBytes) . ') is above 80% of the '
                . 'memory limit (' . $environment->memoryLimit . '). A slightly larger input could crash this request.',
            );
        }

        return $advice;
    }

    /**
     * @return list<Advisory>
     */
    private static function queryAdvice(Report $report): array
    {
        $advice = [];
        $duplicates = $report->duplicateQueries();

        if ($duplicates !== []) {
            $worst = $duplicates[0];
            $advice[] = new Advisory(
                Severity::Warning,
                'repeated_queries',
                Format::plural(count($duplicates), 'query shape') . ' ran repeatedly. The worst ran ' . $worst->count
                . ' times (' . Format::milliseconds($worst->totalMs()) . ' combined). '
                . 'This often means an N+1 problem, where a list is loaded and then one extra query runs for every row. '
                . 'Try eager loading or a single query with a join or an IN list.',
            );
        }

        $slow = $report->slowQueries();

        if ($slow !== []) {
            $advice[] = new Advisory(
                Severity::Warning,
                'slow_queries',
                Format::plural(count($slow), 'query', 'queries') . ' took ' . Format::milliseconds($report->config->slowQueryMs)
                . ' or more. Check them with EXPLAIN and look for missing indexes.',
            );
        }

        if ($report->droppedQueries > 0) {
            $advice[] = new Advisory(
                Severity::Warning,
                'queries_dropped',
                $report->droppedQueries . ' queries were not recorded because the limit of '
                . $report->config->maxQueries . ' was reached. Totals are incomplete.',
            );
        }

        return $advice;
    }

    /**
     * @return list<Advisory>
     */
    private static function spanAdvice(Report $report): array
    {
        $advice = [];
        $slow = $report->slowSpans();

        if ($slow !== []) {
            $advice[] = new Advisory(
                Severity::Info,
                'slow_spans',
                Format::plural(count($slow), 'span') . ' took ' . Format::milliseconds($report->config->slowSpanMs)
                . ' or more, parents included. The slowest is "' . $slow[0]->name . '" at '
                . Format::milliseconds($slow[0]->durationMs()) . '.',
            );
        }

        if ($report->droppedSpans > 0) {
            $advice[] = new Advisory(
                Severity::Warning,
                'spans_dropped',
                $report->droppedSpans . ' spans were not recorded because the limit of '
                . $report->config->maxSpans . ' was reached. Avoid wrapping tight loops in spans.',
            );
        }

        return $advice;
    }

    /**
     * @return list<Advisory>
     */
    private static function coverageAdvice(Report $report): array
    {
        $total = $report->totalMs();

        if ($total < self::UNTRACKED_MINIMUM_MS) {
            return [];
        }

        $untracked = $report->untrackedNs() / 1_000_000;

        if ($untracked / $total < self::UNTRACKED_SHARE) {
            return [];
        }

        return [
            new Advisory(
                Severity::Info,
                'low_coverage',
                Format::percent($untracked / $total) . ' of the total time is outside every span. '
                . 'Add spans around bootstrap, routing and rendering to see where it goes.',
            ),
        ];
    }
}
