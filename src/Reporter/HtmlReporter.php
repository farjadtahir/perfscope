<?php

declare(strict_types=1);

namespace Perfscope\Reporter;

use Perfscope\Advice\Severity;
use Perfscope\Report;
use Perfscope\Support\Format;

/**
 * Self contained HTML report with a simple waterfall of spans.
 *
 * The output is one block of markup with its own scoped styles and no
 * JavaScript, so it can be saved as a file, dropped into the bottom of a page
 * during development, or attached to a ticket.
 *
 * Every value that comes from your application (span names, SQL, paths) is
 * escaped before it is printed, so a hostile string cannot inject markup.
 *
 * Content Security Policy note: the block uses a style element. If your policy
 * forbids inline styles, write the report to a file with a FileSink instead.
 */
final class HtmlReporter implements ReporterInterface
{
    private const STYLES = <<<'CSS'
        .perfscope{font:13px/1.45 system-ui,sans-serif;color:#1b1f24;background:#fff;border:1px solid #d0d7de;border-radius:8px;margin:16px;padding:16px;max-width:1100px}
        .perfscope h2{font-size:16px;margin:0 0 8px}
        .perfscope h3{font-size:13px;margin:18px 0 6px;text-transform:uppercase;letter-spacing:.04em;color:#57606a}
        .perfscope table{border-collapse:collapse;width:100%}
        .perfscope th,.perfscope td{text-align:left;padding:4px 8px;border-bottom:1px solid #eaeef2;vertical-align:top}
        .perfscope td.n,.perfscope th.n{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
        .perfscope code{font-family:ui-monospace,monospace;font-size:12px}
        .perfscope .lane{position:relative;height:10px;background:#f3f4f6;border-radius:3px;min-width:220px}
        .perfscope .lane i{position:absolute;top:0;height:10px;background:#0969da;border-radius:3px;min-width:2px}
        .perfscope .warn{color:#9a6700}
        .perfscope .facts span{display:inline-block;margin:0 18px 4px 0}
        CSS;

    /**
     * @param bool $standalone wrap the output in a full HTML page, for saving to a file
     */
    public function __construct(private readonly bool $standalone = false) {}

    public function render(Report $report): string
    {
        $body = '<section class="perfscope">'
            . '<h2>Perfscope report: ' . $this->e($report->context->label()) . '</h2>'
            . $this->facts($report)
            . $this->spanTable($report)
            . $this->queryTable($report)
            . $this->advisoryList($report)
            . '</section>';

        $styled = '<style>' . self::STYLES . '</style>' . $body;

        if (!$this->standalone) {
            return $styled;
        }

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<title>Perfscope report</title></head><body>' . $styled . '</body></html>';
    }

    private function facts(Report $report): string
    {
        $environment = $report->environment;
        $facts = [
            'Total' => Format::milliseconds($report->totalMs()),
            'Peak memory' => Format::bytes($environment->peakMemoryBytes),
            'Queries' => count($report->queries) . ' (' . Format::nanoseconds($report->queryTotalNs()) . ')',
            'Files loaded' => (string) $environment->includedFiles,
            'PHP' => $environment->phpVersion . ' ' . $environment->sapi,
            'OPcache' => $environment->opcacheEnabled ? 'on' : 'off',
        ];

        $html = '<p class="facts">';

        foreach ($facts as $label => $value) {
            $html .= '<span><strong>' . $this->e($label) . ':</strong> ' . $this->e($value) . '</span>';
        }

        return $html . '</p>';
    }

    private function spanTable(Report $report): string
    {
        if ($report->spans === []) {
            return '<p>No spans were recorded.</p>';
        }

        $total = max(1, $report->totalNs);
        $rows = '';

        foreach ($report->spans as $span) {
            $left = round(($span->startNs / $total) * 100, 2);
            $width = round(($span->durationNs() / $total) * 100, 2);
            $indent = $span->depth * 14;

            $rows .= '<tr>'
                . '<td style="padding-left:' . (8 + $indent) . 'px">' . $this->e($span->name)
                . ' <small>' . $this->e($span->category) . '</small></td>'
                . '<td class="n">' . $this->e(Format::nanoseconds($span->durationNs())) . '</td>'
                . '<td class="n">' . $this->e(Format::nanoseconds($span->selfNs())) . '</td>'
                . '<td class="n">' . $this->e(Format::signedBytes($span->memoryDeltaBytes())) . '</td>'
                . '<td><div class="lane"><i style="left:' . $left . '%;width:' . $width . '%"></i></div></td>'
                . '</tr>';
        }

        return '<h3>Timeline</h3><table><thead><tr><th>Span</th><th class="n">Total</th>'
            . '<th class="n">Self</th><th class="n">Memory</th><th>Position</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table>';
    }

    private function queryTable(Report $report): string
    {
        if ($report->queries === []) {
            return '';
        }

        $rows = '';

        foreach ($report->queries as $query) {
            $slow = $query->durationMs() >= $report->config->slowQueryMs;
            $rows .= '<tr><td class="n' . ($slow ? ' warn' : '') . '">'
                . $this->e(Format::nanoseconds($query->durationNs)) . '</td>'
                . '<td><code>' . $this->e($query->sql) . '</code></td></tr>';
        }

        return '<h3>Database queries</h3><table><thead><tr><th class="n">Time</th><th>SQL</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table>';
    }

    private function advisoryList(Report $report): string
    {
        $advisories = $report->advisories();

        if ($advisories === []) {
            return '';
        }

        $items = '';

        foreach ($advisories as $advisory) {
            $class = $advisory->severity === Severity::Warning ? ' class="warn"' : '';
            $items .= '<li' . $class . '>' . $this->e($advisory->message) . '</li>';
        }

        return '<h3>Things to check</h3><ul>' . $items . '</ul>';
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
