<?php

declare(strict_types=1);

namespace Perfscope\Support;

/**
 * Basic descriptive statistics used by the benchmark runner.
 *
 * Plain static functions over plain arrays. Nothing here keeps state.
 */
final class Statistics
{
    /**
     * Arithmetic mean. An empty list gives 0.0 rather than an error, because a
     * report with no samples is a normal situation, not a failure.
     *
     * @param list<int|float> $values
     */
    public static function mean(array $values): float
    {
        if ($values === []) {
            return 0.0;
        }

        return array_sum($values) / count($values);
    }

    /**
     * Sample standard deviation (divides by n minus one), which is the right
     * choice when the values are a sample of a larger population of runs.
     *
     * @param list<int|float> $values
     */
    public static function standardDeviation(array $values): float
    {
        $count = count($values);

        if ($count < 2) {
            return 0.0;
        }

        $mean = self::mean($values);
        $sumOfSquares = 0.0;

        foreach ($values as $value) {
            $sumOfSquares += ($value - $mean) ** 2;
        }

        return sqrt($sumOfSquares / ($count - 1));
    }

    /**
     * Percentile using linear interpolation between the two closest ranks.
     *
     * The input must already be sorted in ascending order. Sorting once and
     * reading several percentiles is much cheaper than sorting for each one.
     *
     * @param list<int|float> $sortedValues ascending order
     * @param float $percentile a number from 0 to 100
     */
    public static function percentile(array $sortedValues, float $percentile): float
    {
        $count = count($sortedValues);

        if ($count === 0) {
            return 0.0;
        }

        $percentile = min(100.0, max(0.0, $percentile));
        $rank = ($percentile / 100.0) * ($count - 1);
        $lower = (int) floor($rank);
        $upper = (int) ceil($rank);

        if ($lower === $upper) {
            return (float) $sortedValues[$lower];
        }

        $weight = $rank - $lower;

        return $sortedValues[$lower] * (1.0 - $weight) + $sortedValues[$upper] * $weight;
    }
}
