<?php

declare(strict_types=1);

namespace Perfscope\Benchmark;

use InvalidArgumentException;
use Perfscope\Clock\ClockInterface;
use Perfscope\Clock\SystemClock;
use Perfscope\Support\Statistics;

/**
 * Micro benchmark runner for comparing two ways of doing the same thing.
 *
 * Typical use, "is the new query builder faster than the old one?":
 *
 *     $results = Benchmark::compare([
 *         'old' => fn () => $old->build(),
 *         'new' => fn () => $new->build(),
 *     ], iterations: 2000);
 *
 *     echo (new BenchmarkTextReporter())->render($results);
 *
 * How to get trustworthy numbers:
 *  * Warm up first. The first calls pay for autoloading and cache filling.
 *  * Keep the callback small and free of output.
 *  * Compare medians and percentiles, not just the mean.
 *  * Run on the same machine, with Xdebug off, and repeat a few times.
 */
final class Benchmark
{
    /**
     * Times one callback many times.
     *
     * @param callable(): mixed $callback the work to measure
     * @param int $iterations how many measured calls to make
     * @param int $warmup calls made first and thrown away
     * @param string $name label used in reports
     */
    #[\NoDiscard]
    public static function run(
        callable $callback,
        int $iterations = 1_000,
        int $warmup = 10,
        string $name = 'benchmark',
        ?ClockInterface $clock = null,
    ): BenchmarkResult {
        if ($iterations < 1) {
            throw new InvalidArgumentException('Iterations must be at least 1.');
        }

        if ($warmup < 0) {
            throw new InvalidArgumentException('Warmup must be zero or greater.');
        }

        $clock ??= new SystemClock();

        for ($i = 0; $i < $warmup; ++$i) {
            $callback();
        }

        // Start each measurement from a clean slate, so garbage left by the
        // previous benchmark is not collected in the middle of this one.
        gc_collect_cycles();
        memory_reset_peak_usage();
        $memoryBefore = memory_get_usage();

        /** @var list<int> $samples */
        $samples = [];

        for ($i = 0; $i < $iterations; ++$i) {
            $started = $clock->nanoseconds();
            $callback();
            $samples[] = $clock->nanoseconds() - $started;
        }

        $peakMemory = max(0, memory_get_peak_usage() - $memoryBefore);

        return self::summarise($name, $samples, $peakMemory);
    }

    /**
     * Benchmarks several callbacks and returns the results fastest first.
     *
     * @param array<string, callable(): mixed> $callbacks label mapped to the work to measure
     *
     * @return list<BenchmarkResult>
     */
    #[\NoDiscard]
    public static function compare(
        array $callbacks,
        int $iterations = 1_000,
        int $warmup = 10,
        ?ClockInterface $clock = null,
    ): array {
        $results = [];

        foreach ($callbacks as $name => $callback) {
            $results[] = self::run($callback, $iterations, $warmup, (string) $name, $clock);
        }

        usort($results, static fn (BenchmarkResult $a, BenchmarkResult $b): int => $a->meanNs <=> $b->meanNs);

        return $results;
    }

    /**
     * @param list<int> $samples nanoseconds per call
     */
    private static function summarise(string $name, array $samples, int $peakMemory): BenchmarkResult
    {
        $sorted = $samples;
        sort($sorted);

        return new BenchmarkResult(
            name: $name,
            iterations: count($samples),
            totalNs: array_sum($samples),
            minNs: $sorted[0] ?? 0,
            maxNs: $sorted[count($sorted) - 1] ?? 0,
            meanNs: Statistics::mean($samples),
            medianNs: Statistics::percentile($sorted, 50.0),
            p95Ns: Statistics::percentile($sorted, 95.0),
            p99Ns: Statistics::percentile($sorted, 99.0),
            standardDeviationNs: Statistics::standardDeviation($samples),
            peakMemoryBytes: $peakMemory,
        );
    }
}
