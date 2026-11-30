<?php

declare(strict_types=1);

namespace Perfscope\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Perfscope\Config;
use Perfscope\Exception\ProfilerException;
use Perfscope\Profiler;
use Perfscope\Span;
use Perfscope\Tests\Support\FakeClock;
use RuntimeException;

#[CoversClass(Profiler::class)]
#[CoversClass(Span::class)]
final class ProfilerTest extends TestCase
{
    private FakeClock $clock;

    protected function setUp(): void
    {
        $this->clock = new FakeClock();
    }

    #[Test]
    public function it_measures_a_single_span(): void
    {
        $profiler = $this->profiler();

        $profiler->start('work');
        $this->clock->advanceMs(25);
        $duration = $profiler->stop('work');

        $report = $profiler->finish();

        $this->assertEqualsWithDelta(25.0, $duration, 0.001);
        $this->assertCount(1, $report->spans);
        $this->assertSame('work', $report->spans[0]->name);
        $this->assertEqualsWithDelta(25.0, $report->spans[0]->durationMs(), 0.001);
    }

    #[Test]
    public function it_separates_total_time_from_self_time_for_nested_spans(): void
    {
        $profiler = $this->profiler();

        $profiler->start('parent');
        $this->clock->advanceMs(10);
        $profiler->start('child');
        $this->clock->advanceMs(30);
        $profiler->stop('child');
        $this->clock->advanceMs(5);
        $profiler->stop('parent');

        $report = $profiler->finish();
        [$parent, $child] = $report->spans;

        $this->assertEqualsWithDelta(45.0, $parent->durationMs(), 0.001);
        $this->assertEqualsWithDelta(15.0, $parent->selfMs(), 0.001);
        $this->assertEqualsWithDelta(30.0, $child->selfMs(), 0.001);
        $this->assertSame($parent->id, $child->parentId);
        $this->assertSame(1, $child->depth);
    }

    #[Test]
    public function it_auto_closes_inner_spans_when_an_outer_span_is_stopped(): void
    {
        $profiler = $this->profiler();

        $profiler->start('outer');
        $profiler->start('forgotten');
        $this->clock->advanceMs(10);
        $profiler->stop('outer');

        $report = $profiler->finish();

        $this->assertTrue($report->spans[1]->wasAutoClosed());
        $this->assertFalse($report->spans[0]->wasAutoClosed());
        $this->assertFalse($report->spans[1]->isRunning());
    }

    #[Test]
    public function it_closes_open_spans_when_finishing(): void
    {
        $profiler = $this->profiler();

        $profiler->start('never stopped');
        $this->clock->advanceMs(7);

        $report = $profiler->finish();

        $this->assertFalse($report->spans[0]->isRunning());
        $this->assertTrue($report->spans[0]->wasAutoClosed());
        $this->assertEqualsWithDelta(7.0, $report->spans[0]->durationMs(), 0.001);
    }

    #[Test]
    public function it_stops_the_innermost_span_when_names_repeat(): void
    {
        $profiler = $this->profiler();

        $profiler->start('recurse');
        $this->clock->advanceMs(1);
        $profiler->start('recurse');
        $this->clock->advanceMs(2);
        $profiler->stop('recurse');
        $this->clock->advanceMs(4);
        $profiler->stop('recurse');

        $report = $profiler->finish();

        $this->assertEqualsWithDelta(7.0, $report->spans[0]->durationMs(), 0.001);
        $this->assertEqualsWithDelta(2.0, $report->spans[1]->durationMs(), 0.001);
    }

    #[Test]
    public function stopping_an_unknown_span_is_ignored_by_default(): void
    {
        $this->assertSame(0.0, $this->profiler()->stop('missing'));
    }

    #[Test]
    public function stopping_an_unknown_span_throws_in_strict_mode(): void
    {
        $profiler = $this->profiler(new Config(strict: true));

        $this->expectException(ProfilerException::class);

        $profiler->stop('missing');
    }

    #[Test]
    public function measure_returns_the_callback_result(): void
    {
        $profiler = $this->profiler();

        $result = $profiler->measure('calc', function (): int {
            $this->clock->advanceMs(3);

            return 42;
        });

        $this->assertSame(42, $result);
        $this->assertEqualsWithDelta(3.0, $profiler->finish()->spans[0]->durationMs(), 0.001);
    }

    #[Test]
    public function measure_closes_the_span_and_rethrows_when_the_callback_fails(): void
    {
        $profiler = $this->profiler();

        try {
            $profiler->measure('explodes', function (): never {
                $this->clock->advanceMs(2);

                throw new RuntimeException('boom');
            });
            $this->fail('The exception should have been rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('boom', $exception->getMessage());
        }

        $span = $profiler->finish()->spans[0];

        $this->assertFalse($span->wasAutoClosed());
        $this->assertEqualsWithDelta(2.0, $span->durationMs(), 0.001);
    }

    #[Test]
    public function a_disabled_profiler_records_nothing_but_still_runs_callbacks(): void
    {
        $profiler = $this->profiler(new Config(enabled: false));

        $this->assertFalse($profiler->start('x'));
        $this->assertSame('ok', $profiler->measure('y', static fn (): string => 'ok'));
        $profiler->mark('m');
        $profiler->recordQuery('SELECT 1', 1.0);

        $report = $profiler->finish();

        $this->assertSame([], $report->spans);
        $this->assertSame([], $report->marks);
        $this->assertSame([], $report->queries);
    }

    #[Test]
    public function it_stops_recording_spans_at_the_limit_and_counts_the_rest(): void
    {
        $profiler = $this->profiler(new Config(maxSpans: 2));

        $this->assertTrue($profiler->start('a'));
        $this->assertTrue($profiler->start('b'));
        $this->assertFalse($profiler->start('c'));

        $report = $profiler->finish();

        $this->assertCount(2, $report->spans);
        $this->assertSame(1, $report->droppedSpans);
    }

    #[Test]
    public function measure_does_not_stop_an_outer_span_when_its_own_span_was_dropped(): void
    {
        $profiler = $this->profiler(new Config(maxSpans: 1));

        $profiler->start('work');
        $profiler->measure('work', static fn (): null => null);
        $profiler->stop('work');

        $this->assertCount(1, $profiler->finish()->spans);
        $this->assertFalse($profiler->finish()->spans[0]->wasAutoClosed());
    }

    #[Test]
    public function it_records_marks_on_the_timeline(): void
    {
        $profiler = $this->profiler();

        $this->clock->advanceMs(12);
        $profiler->mark('ready');

        $mark = $profiler->finish()->marks[0];

        $this->assertSame('ready', $mark->label);
        $this->assertSame(12_000_000, $mark->atNs);
    }

    #[Test]
    public function it_records_queries_and_links_them_to_the_open_span(): void
    {
        $profiler = $this->profiler();

        $profiler->start('repository');
        $profiler->recordQuery('SELECT * FROM users', 4.5);
        $profiler->stop('repository');

        $report = $profiler->finish();

        $this->assertCount(1, $report->queries);
        $this->assertSame($report->spans[0]->id, $report->queries[0]->spanId);
        $this->assertEqualsWithDelta(4.5, $report->queries[0]->durationMs(), 0.001);
    }

    #[Test]
    public function time_query_measures_the_callback(): void
    {
        $profiler = $this->profiler();

        $rows = $profiler->timeQuery('SELECT 1', function (): array {
            $this->clock->advanceMs(8);

            return [1];
        });

        $this->assertSame([1], $rows);
        $this->assertEqualsWithDelta(8.0, $profiler->finish()->queries[0]->durationMs(), 0.001);
    }

    #[Test]
    public function bindings_are_not_stored_unless_enabled(): void
    {
        $off = $this->profiler();
        $off->recordQuery('SELECT * FROM users WHERE email = ?', 1.0, ['person@example.com']);

        $on = $this->profiler(new Config(captureBindings: true));
        $on->recordQuery('SELECT * FROM users WHERE email = ?', 1.0, ['person@example.com', null, true, [1]]);

        $this->assertSame([], $off->finish()->queries[0]->bindings);
        $this->assertSame(
            ['person@example.com', 'NULL', 'true', '[array]'],
            $on->finish()->queries[0]->bindings,
        );
    }

    #[Test]
    public function long_sql_is_shortened_to_the_configured_length(): void
    {
        $profiler = $this->profiler(new Config(maxSqlLength: 20));

        $profiler->recordQuery('SELECT ' . str_repeat('column, ', 20) . 'id FROM things', 1.0);

        $this->assertSame(20, strlen($profiler->finish()->queries[0]->sql));
    }

    #[Test]
    public function it_stops_recording_queries_at_the_limit_and_counts_the_rest(): void
    {
        $profiler = $this->profiler(new Config(maxQueries: 1));

        $profiler->recordQuery('SELECT 1', 1.0);
        $profiler->recordQuery('SELECT 2', 1.0);

        $report = $profiler->finish();

        $this->assertCount(1, $report->queries);
        $this->assertSame(1, $report->droppedQueries);
    }

    #[Test]
    public function it_reports_the_time_before_the_profiler_was_created(): void
    {
        $profiler = new Profiler(new Config(), $this->clock, microtime(true) - 0.25);

        $this->assertGreaterThanOrEqual(250.0, $profiler->finish()->preBootMs);
    }

    private function profiler(?Config $config = null): Profiler
    {
        return new Profiler($config ?? new Config(), $this->clock, microtime(true));
    }
}
