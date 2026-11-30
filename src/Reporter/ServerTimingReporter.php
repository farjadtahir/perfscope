<?php

declare(strict_types=1);

namespace Perfscope\Reporter;

use Perfscope\Report;
use Perfscope\Support\Format;

/**
 * Produces a value for the HTTP Server Timing response header.
 *
 * Browsers show these numbers in the Network tab of their developer tools, so
 * you can see backend timings next to the request without opening any other
 * tool. The header has one entry per category plus the total and the database
 * time.
 *
 * Privacy note: the header is visible to anyone who can see the response.
 * Only send it in development, on staging, or for authenticated staff.
 */
final class ServerTimingReporter implements ReporterInterface
{
    /**
     * @param int $maxMetrics upper limit on entries, to keep the header short
     */
    public function __construct(private readonly int $maxMetrics = 10) {}

    /**
     * Returns the header value, for example: total;dur=120.5, db;dur=40.2
     */
    public function render(Report $report): string
    {
        $metrics = [$this->metric('total', $report->totalMs(), 'Total time')];

        if ($report->queries !== []) {
            $metrics[] = $this->metric('queries', $report->queryTotalNs() / 1_000_000, Format::plural(count($report->queries), 'query', 'queries'));
        }

        foreach ($report->categoryTotals() as $category => $totals) {
            $metrics[] = $this->metric('cat_' . $this->token($category), $totals->selfMs(), $category);
        }

        return implode(', ', array_slice($metrics, 0, max(1, $this->maxMetrics)));
    }

    /**
     * Sends the header, unless output has already started or this is a
     * command line run.
     */
    public function send(Report $report): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        header('Server-Timing: ' . $this->render($report), false);
    }

    private function metric(string $name, float $milliseconds, string $description): string
    {
        $safeDescription = str_replace(['\\', '"'], '', $description);

        return sprintf('%s;dur=%.2f;desc="%s"', $name, $milliseconds, $safeDescription);
    }

    /**
     * Header metric names must be plain tokens, so anything else becomes an underscore.
     */
    private function token(string $value): string
    {
        $token = preg_replace('/[^A-Za-z0-9_]/', '_', $value) ?? '';

        return $token === '' ? 'unnamed' : $token;
    }
}
