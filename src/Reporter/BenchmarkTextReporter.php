<?php

declare(strict_types=1);

namespace Perfscope\Reporter;

use Perfscope\Benchmark\BenchmarkResult;
use Perfscope\Support\Format;

/**
 * Plain text table for benchmark results.
 *
 * The first row is treated as the baseline, so pass results that are already
 * sorted fastest first, which is what Benchmark::compare() returns.
 */
final class BenchmarkTextReporter
{
    /**
     * @param list<BenchmarkResult> $results
     */
    public function render(array $results): string
    {
        if ($results === []) {
            return 'No benchmark results.' . PHP_EOL;
        }

        $fastest = $results[0]->meanNs;
        $lines = [
            sprintf(
                '%-22s %10s %10s %10s %10s %12s  %s',
                'name',
                'mean',
                'median',
                'p95',
                'max',
                'calls per s',
                'vs fastest',
            ),
        ];

        foreach ($results as $result) {
            $lines[] = sprintf(
                '%-22s %10s %10s %10s %10s %12s  %s',
                Format::truncate($result->name, 22),
                Format::adaptive($result->meanNs),
                Format::adaptive($result->medianNs),
                Format::adaptive($result->p95Ns),
                Format::adaptive((float) $result->maxNs),
                number_format($result->operationsPerSecond(), 0, '.', ','),
                $this->comparison($result->meanNs, $fastest),
            );
        }

        $lines[] = '';
        $lines[] = $results[0]->iterations . ' measured calls per benchmark. Lower times are better.';

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function comparison(float $mean, float $fastest): string
    {
        if ($fastest <= 0.0 || $mean <= $fastest) {
            return 'fastest';
        }

        return number_format($mean / $fastest, 2, '.', '') . 'x slower';
    }
}
