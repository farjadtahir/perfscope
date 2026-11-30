<?php

declare(strict_types=1);

namespace Perfscope\Benchmark;

/**
 * Statistics from one benchmark run.
 *
 * Times are nanoseconds per single call. The median and the 95th percentile
 * are usually more trustworthy than the mean, because one slow outlier (a
 * garbage collection, a context switch) drags the mean up but barely moves
 * the median.
 */
final readonly class BenchmarkResult
{
    public function __construct(
        public string $name,
        public int $iterations,
        public int $totalNs,
        public int $minNs,
        public int $maxNs,
        public float $meanNs,
        public float $medianNs,
        public float $p95Ns,
        public float $p99Ns,
        public float $standardDeviationNs,
        public int $peakMemoryBytes,
    ) {}

    /**
     * How many calls fit in one second at the mean speed.
     */
    public function operationsPerSecond(): float
    {
        return $this->meanNs > 0.0 ? 1_000_000_000.0 / $this->meanNs : 0.0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'iterations' => $this->iterations,
            'total_ns' => $this->totalNs,
            'min_ns' => $this->minNs,
            'max_ns' => $this->maxNs,
            'mean_ns' => round($this->meanNs, 2),
            'median_ns' => round($this->medianNs, 2),
            'p95_ns' => round($this->p95Ns, 2),
            'p99_ns' => round($this->p99Ns, 2),
            'std_dev_ns' => round($this->standardDeviationNs, 2),
            'operations_per_second' => round($this->operationsPerSecond(), 2),
            'peak_memory_bytes' => $this->peakMemoryBytes,
        ];
    }
}
