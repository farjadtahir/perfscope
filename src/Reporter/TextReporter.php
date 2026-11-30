<?php

declare(strict_types=1);

namespace Perfscope\Reporter;

use Perfscope\Advice\Severity;
use Perfscope\Report;
use Perfscope\Span;
use Perfscope\Support\Format;

/**
 * Plain text report, designed for terminals, log files and chat messages.
 *
 * The layout is stable and uses only ASCII characters, so it survives any
 * terminal, any log viewer and copy and paste into a ticket.
 */
final class TextReporter implements ReporterInterface
{
    private const BAR_WIDTH = 12;

    /**
     * @param int $width target line width, in characters
     * @param int $maxSpanRows how many spans to list in the timeline before summarising the rest
     */
    public function __construct(
        private readonly int $width = 80,
        private readonly int $maxSpanRows = 40,
    ) {}

    public function render(Report $report): string
    {
        $lines = [];
        $rule = str_repeat('=', $this->width);

        $lines[] = $rule;
        $lines[] = 'PERFSCOPE REPORT';
        $lines[] = $rule;
        $lines = [...$lines, ...$this->summary($report)];

        $lines = [...$lines, ...$this->timeline($report)];
        $lines = [...$lines, ...$this->categories($report)];
        $lines = [...$lines, ...$this->selfTime($report)];
        $lines = [...$lines, ...$this->queries($report)];
        $lines = [...$lines, ...$this->marks($report)];
        $lines = [...$lines, ...$this->advisories($report)];

        $lines[] = $rule;

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    /**
     * @return list<string>
     */
    private function summary(Report $report): array
    {
        $environment = $report->environment;
        $lines = [
            $this->fact('Target', $report->context->label()),
            $this->fact('Total time', Format::milliseconds($report->totalMs())),
        ];

        if ($report->preBootMs > 0.0) {
            $lines[] = $this->fact('Before profiler', Format::milliseconds($report->preBootMs));
        }

        $lines[] = $this->fact('Peak memory', Format::bytes($environment->peakMemoryBytes));

        if ($environment->cpuUserMs !== null && $environment->cpuSystemMs !== null) {
            $lines[] = $this->fact(
                'CPU time',
                Format::milliseconds($environment->cpuUserMs) . ' user, '
                . Format::milliseconds($environment->cpuSystemMs) . ' system',
            );
        }

        $lines[] = $this->fact('Files loaded', (string) $environment->includedFiles);
        $lines[] = $this->fact(
            'PHP',
            $environment->phpVersion . ' (' . $environment->sapi . '), OPcache '
            . ($environment->opcacheEnabled ? 'on' : 'off') . ', JIT ' . ($environment->jitEnabled ? 'on' : 'off'),
        );

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function timeline(Report $report): array
    {
        if ($report->spans === []) {
            return ['', 'No spans were recorded.'];
        }

        $total = max(1, $report->totalNs);
        $lines = ['', 'TIMELINE'];
        $lines[] = sprintf('%-' . (self::BAR_WIDTH + 2) . 's %11s %11s  %s', 'share', 'total', 'self', 'span');

        $nameWidth = max(10, $this->width - (self::BAR_WIDTH + 2) - 11 - 11 - 4);
        $shown = 0;

        foreach ($report->spans as $span) {
            if ($shown >= $this->maxSpanRows) {
                $lines[] = '... ' . Format::plural(count($report->spans) - $shown, 'more span') . ' not shown';
                break;
            }

            $lines[] = sprintf(
                '%s %11s %11s  %s',
                $this->bar($span->durationNs() / $total),
                Format::nanoseconds($span->durationNs()),
                Format::nanoseconds($span->selfNs()),
                Format::truncate(str_repeat('  ', $span->depth) . $this->label($span), $nameWidth),
            );
            ++$shown;
        }

        $untracked = $report->untrackedNs();

        if ($untracked > 0) {
            $lines[] = sprintf(
                '%s %11s %11s  %s',
                $this->bar($untracked / $total),
                Format::nanoseconds($untracked),
                Format::nanoseconds($untracked),
                '(outside every span)',
            );
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function categories(Report $report): array
    {
        $totals = $report->categoryTotals();

        if ($totals === []) {
            return [];
        }

        $lines = ['', 'TIME BY CATEGORY (self time)'];
        $total = max(1, $report->totalNs);

        foreach ($totals as $name => $values) {
            $lines[] = sprintf(
                '%-20s %11s %7s  %s',
                Format::truncate((string) $name, 20),
                Format::nanoseconds($values->selfNs),
                Format::percent($values->selfNs / $total),
                Format::plural($values->count, 'span'),
            );
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function selfTime(Report $report): array
    {
        $top = array_slice($report->spansBySelfTime(5), 0, 5);

        if ($top === []) {
            return [];
        }

        $lines = ['', 'TOP SPANS BY SELF TIME'];
        $nameWidth = $this->width - 14;

        foreach ($top as $span) {
            $lines[] = sprintf('%11s  %s', Format::nanoseconds($span->selfNs()), Format::truncate($span->name, $nameWidth));
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function queries(Report $report): array
    {
        if ($report->queries === []) {
            return [];
        }

        $lines = [
            '',
            'DATABASE QUERIES',
            sprintf(
                '%s, %s combined',
                Format::plural(count($report->queries), 'query', 'queries'),
                Format::nanoseconds($report->queryTotalNs()),
            ),
        ];

        $sqlWidth = $this->width - 14;

        $slow = array_slice($report->slowQueries(), 0, 5);

        if ($slow !== []) {
            $lines[] = 'Slowest:';

            foreach ($slow as $query) {
                $lines[] = sprintf('%11s  %s', Format::nanoseconds($query->durationNs), Format::truncate($this->oneLine($query->sql), $sqlWidth));
            }
        }

        $repeated = array_slice($report->duplicateQueries(), 0, 5);

        if ($repeated !== []) {
            $lines[] = 'Repeated:';

            foreach ($repeated as $duplicate) {
                $lines[] = sprintf(
                    '%5dx %11s  %s',
                    $duplicate->count,
                    Format::nanoseconds($duplicate->totalNs),
                    Format::truncate($this->oneLine($duplicate->sql), $sqlWidth - 8),
                );
            }
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function marks(Report $report): array
    {
        if ($report->marks === []) {
            return [];
        }

        $lines = ['', 'MARKS'];

        foreach ($report->marks as $mark) {
            $lines[] = sprintf('%11s  %s', Format::nanoseconds($mark->atNs), $mark->label);
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function advisories(Report $report): array
    {
        $advisories = $report->advisories();

        if ($advisories === []) {
            return [];
        }

        $lines = ['', 'THINGS TO CHECK'];

        foreach ($advisories as $advisory) {
            $tag = $advisory->severity === Severity::Warning ? '[WARN]' : '[INFO]';
            $wrapped = wordwrap($advisory->message, $this->width - 8, PHP_EOL . '       ', false);
            $lines[] = $tag . ' ' . $wrapped;
        }

        return $lines;
    }

    private function fact(string $label, string $value): string
    {
        return sprintf('%-16s %s', $label, $value);
    }

    /**
     * Draws a share of the total as a short bar, for example [####........].
     */
    private function bar(float $fraction): string
    {
        $filled = (int) round(min(1.0, max(0.0, $fraction)) * self::BAR_WIDTH);

        return '[' . str_repeat('#', $filled) . str_repeat('.', self::BAR_WIDTH - $filled) . ']';
    }

    private function label(Span $span): string
    {
        return $span->category === 'app' ? $span->name : $span->name . ' (' . $span->category . ')';
    }

    private function oneLine(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    }
}
