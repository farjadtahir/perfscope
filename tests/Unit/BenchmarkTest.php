<?php

declare(strict_types=1);

namespace Perfscope\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Perfscope\Benchmark\Benchmark;
use Perfscope\Reporter\BenchmarkTextReporter;
use Perfscope\Tests\Support\FakeClock;

#[CoversClass(Benchmark::class)]
#[CoversClass(BenchmarkTextReporter::class)]
final class BenchmarkTest extends TestCase
{
    #[Test]
    public function it_calculates_statistics_from_exact_timings(): void
    {
        $clock = new FakeClock();
        $durations = [100, 200, 300, 400, 500];
        $calls = 0;

        $result = Benchmark::run(
            function () use ($clock, &$calls, $durations): void {
                // The first call is the warm up and is not measured.
                $clock->advanceNs($durations[max(0, $calls - 1)] ?? 0);
                ++$calls;
            },
            iterations: 5,
            warmup: 1,
            name: 'sample',
            clock: $clock,
        );

        $this->assertSame('sample', $result->name);
        $this->assertSame(5, $result->iterations);
        $this->assertSame(1_500, $result->totalNs);
        $this->assertSame(100, $result->minNs);
        $this->assertSame(500, $result->maxNs);
        $this->assertEqualsWithDelta(300.0, $result->meanNs, 0.0001);
        $this->assertEqualsWithDelta(300.0, $result->medianNs, 0.0001);
        $this->assertEqualsWithDelta(480.0, $result->p95Ns, 0.0001);
        $this->assertEqualsWithDelta(3_333_333.33, $result->operationsPerSecond(), 0.01);
    }

    #[Test]
    public function it_runs_the_warm_up_and_the_measured_calls(): void
    {
        $calls = 0;

        $result = Benchmark::run(static function () use (&$calls): void {
            ++$calls;
        }, iterations: 20, warmup: 5);

        $this->assertSame(25, $calls);
        $this->assertSame(20, $result->iterations);
    }

    #[Test]
    public function it_rejects_invalid_arguments(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $result = Benchmark::run(static fn (): null => null, iterations: 0);
        unset($result);
    }

    #[Test]
    public function compare_returns_the_fastest_first_and_the_table_names_it(): void
    {
        $clock = new FakeClock();

        $results = Benchmark::compare([
            'slow' => static function () use ($clock): void {
                $clock->advanceNs(3_000);
            },
            'quick' => static function () use ($clock): void {
                $clock->advanceNs(1_000);
            },
        ], iterations: 10, warmup: 0, clock: $clock);

        $this->assertSame(['quick', 'slow'], array_map(static fn ($r): string => $r->name, $results));

        $table = (new BenchmarkTextReporter())->render($results);

        $this->assertStringContainsString('fastest', $table);
        $this->assertStringContainsString('3.00x slower', $table);
    }

    #[Test]
    public function the_table_handles_no_results(): void
    {
        $this->assertStringContainsString('No benchmark results', (new BenchmarkTextReporter())->render([]));
    }
}
