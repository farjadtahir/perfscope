<?php

declare(strict_types=1);

namespace Perfscope\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Perfscope\Advice\Advisor;
use Perfscope\Advice\Severity;
use Perfscope\Config;
use Perfscope\Environment\Environment;
use Perfscope\Environment\RequestContext;
use Perfscope\Profiler;
use Perfscope\Report;
use Perfscope\Tests\Support\FakeClock;

#[CoversClass(Report::class)]
#[CoversClass(Advisor::class)]
final class ReportTest extends TestCase
{
    private FakeClock $clock;

    protected function setUp(): void
    {
        $this->clock = new FakeClock();
    }

    #[Test]
    public function it_ranks_spans_by_self_time(): void
    {
        $profiler = $this->profiler();

        $profiler->start('wrapper');
        $profiler->start('small');
        $this->clock->advanceMs(5);
        $profiler->stop('small');
        $profiler->start('large');
        $this->clock->advanceMs(50);
        $profiler->stop('large');
        $profiler->stop('wrapper');

        $names = array_map(
            static fn ($span): string => $span->name,
            $profiler->finish()->spansBySelfTime(2),
        );

        $this->assertSame(['large', 'small'], $names);
    }

    #[Test]
    public function it_groups_self_time_by_category_without_double_counting(): void
    {
        $profiler = $this->profiler();

        $profiler->start('request', 'http');
        $this->clock->advanceMs(10);
        $profiler->start('query block', 'db');
        $this->clock->advanceMs(30);
        $profiler->stop('query block');
        $profiler->stop('request');

        $totals = $profiler->finish()->categoryTotals();

        $this->assertSame(30_000_000, $totals['db']->selfNs);
        $this->assertSame(10_000_000, $totals['http']->selfNs);
        $this->assertSame('db', array_key_first($totals));
    }

    #[Test]
    public function it_calculates_time_outside_every_span(): void
    {
        $profiler = $this->profiler();

        $this->clock->advanceMs(20);
        $profiler->start('work');
        $this->clock->advanceMs(30);
        $profiler->stop('work');
        $this->clock->advanceMs(10);

        $this->assertSame(30_000_000, $profiler->finish()->untrackedNs());
    }

    #[Test]
    public function it_finds_repeated_query_shapes_and_ignores_literal_differences(): void
    {
        $profiler = $this->profiler();

        foreach ([1, 2, 3, 4] as $id) {
            $profiler->recordQuery("SELECT * FROM posts WHERE author_id = {$id}", 2.0);
        }

        $profiler->recordQuery('SELECT COUNT(*) FROM comments', 1.0);

        $duplicates = $profiler->finish()->duplicateQueries();

        $this->assertCount(1, $duplicates);
        $this->assertSame(4, $duplicates[0]->count);
        $this->assertSame(8_000_000, $duplicates[0]->totalNs);
    }

    #[Test]
    public function it_lists_slow_queries_and_slow_spans(): void
    {
        $profiler = $this->profiler(new Config(slowSpanMs: 20.0, slowQueryMs: 10.0));

        $profiler->start('slow');
        $this->clock->advanceMs(25);
        $profiler->stop('slow');
        $profiler->start('fast');
        $this->clock->advanceMs(5);
        $profiler->stop('fast');
        $profiler->recordQuery('SELECT slow', 15.0);
        $profiler->recordQuery('SELECT fast', 1.0);

        $report = $profiler->finish();

        $this->assertCount(1, $report->slowSpans());
        $this->assertSame('slow', $report->slowSpans()[0]->name);
        $this->assertCount(1, $report->slowQueries());
        $this->assertSame('SELECT slow', $report->slowQueries()[0]->sql);
    }

    #[Test]
    public function advisories_warn_about_repeated_queries_first(): void
    {
        $profiler = $this->profiler();

        for ($i = 0; $i < 5; ++$i) {
            $profiler->recordQuery('SELECT * FROM users WHERE id = ' . $i, 1.0);
        }

        $codes = array_map(
            static fn ($advisory): string => $advisory->code,
            $profiler->finish()->advisories(),
        );

        $this->assertContains('repeated_queries', $codes);
    }

    #[Test]
    public function advisories_flag_xdebug_and_assertions(): void
    {
        $report = $this->reportWithEnvironment($this->environment(xdebugMode: 'debug', assertionsActive: true));

        $codes = array_map(static fn ($advisory): string => $advisory->code, $report->advisories());

        $this->assertContains('xdebug_active', $codes);
        $this->assertContains('assertions_active', $codes);
        $this->assertSame(Severity::Warning, $report->advisories()[0]->severity);
    }

    #[Test]
    public function advisories_flag_memory_close_to_the_limit(): void
    {
        $report = $this->reportWithEnvironment(
            $this->environment(memoryLimitBytes: 100_000_000, peakMemoryBytes: 90_000_000),
        );

        $codes = array_map(static fn ($advisory): string => $advisory->code, $report->advisories());

        $this->assertContains('memory_near_limit', $codes);
    }

    #[Test]
    public function advisories_stay_quiet_for_a_healthy_environment(): void
    {
        $report = $this->reportWithEnvironment($this->environment());

        $this->assertSame([], $report->advisories());
    }

    #[Test]
    public function advisories_point_out_poor_span_coverage(): void
    {
        $profiler = $this->profiler();

        $this->clock->advanceMs(200);
        $profiler->start('tiny');
        $this->clock->advanceMs(10);
        $profiler->stop('tiny');

        $codes = array_map(
            static fn ($advisory): string => $advisory->code,
            Advisor::analyse($profiler->finish()),
        );

        $this->assertContains('low_coverage', $codes);
    }

    #[Test]
    public function it_converts_to_a_json_ready_array(): void
    {
        $profiler = $this->profiler();
        $profiler->start('work');
        $profiler->stop('work');

        $data = $profiler->finish()->toArray();

        foreach (['generated_at', 'context', 'total_ms', 'spans', 'queries', 'categories', 'advisories', 'environment'] as $key) {
            $this->assertArrayHasKey($key, $data);
        }

        $this->assertJson(json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function profiler(?Config $config = null): Profiler
    {
        return new Profiler($config ?? new Config(), $this->clock, microtime(true));
    }

    private function reportWithEnvironment(Environment $environment): Report
    {
        return new Report(
            generatedAt: 0,
            totalNs: 1_000_000,
            preBootMs: 0.0,
            spans: [],
            marks: [],
            queries: [],
            environment: $environment,
            context: new RequestContext('fpm-fcgi', 'GET', '/', null),
            config: new Config(),
        );
    }

    /**
     * A healthy web environment, with overrides for the field under test.
     */
    private function environment(
        ?string $xdebugMode = null,
        bool $assertionsActive = false,
        ?int $memoryLimitBytes = null,
        int $peakMemoryBytes = 1_000_000,
    ): Environment {
        return new Environment(
            phpVersion: PHP_VERSION,
            sapi: 'fpm-fcgi',
            os: 'Linux',
            memoryLimit: '128M',
            memoryLimitBytes: $memoryLimitBytes,
            peakMemoryBytes: $peakMemoryBytes,
            peakRealMemoryBytes: $peakMemoryBytes,
            opcacheEnabled: true,
            opcacheValidateTimestamps: false,
            jitEnabled: false,
            xdebugMode: $xdebugMode,
            assertionsActive: $assertionsActive,
            includedFiles: 100,
            gcRuns: 0,
            gcCollected: 0,
            cpuUserMs: null,
            cpuSystemMs: null,
        );
    }
}
