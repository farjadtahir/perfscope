<?php

/**
 * Micro benchmark: compare two ways of doing the same job.
 *
 * Run it from the project root with:   php examples/benchmark.php
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Perfscope\Benchmark\Benchmark;
use Perfscope\Reporter\BenchmarkTextReporter;

$numbers = range(1, 500);

$results = Benchmark::compare([
    'foreach loop' => static function () use ($numbers): int {
        $sum = 0;

        foreach ($numbers as $number) {
            $sum += $number * 2;
        }

        return $sum;
    },
    'array_map + sum' => static fn (): int => array_sum(array_map(static fn (int $n): int => $n * 2, $numbers)),
], iterations: 3_000, warmup: 100);

echo (new BenchmarkTextReporter())->render($results);
