<?php

declare(strict_types=1);

namespace Perfscope\Tests\Unit;

use Perfscope\Config;
use Perfscope\Profiler;
use Perfscope\Report;
use Perfscope\Reporter\HtmlReporter;
use Perfscope\Reporter\JsonReporter;
use Perfscope\Reporter\ServerTimingReporter;
use Perfscope\Reporter\TextReporter;
use Perfscope\Tests\Support\FakeClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TextReporter::class)]
#[CoversClass(JsonReporter::class)]
#[CoversClass(HtmlReporter::class)]
#[CoversClass(ServerTimingReporter::class)]
final class ReporterTest extends TestCase
{
    #[Test]
    public function the_text_report_lists_spans_queries_and_advice(): void
    {
        $text = (new TextReporter())->render($this->sampleReport());

        $this->assertStringContainsString('PERFSCOPE REPORT', $text);
        $this->assertStringContainsString('TIMELINE', $text);
        $this->assertStringContainsString('checkout', $text);
        $this->assertStringContainsString('DATABASE QUERIES', $text);
        $this->assertStringContainsString('Repeated:', $text);
        $this->assertStringContainsString('THINGS TO CHECK', $text);
        $this->assertStringContainsString('60.00 ms', $text);
    }

    #[Test]
    public function the_text_report_handles_an_empty_profile(): void
    {
        $profiler = new Profiler(new Config(), new FakeClock(), microtime(true));

        $text = (new TextReporter())->render($profiler->finish());

        $this->assertStringContainsString('No spans were recorded.', $text);
    }

    #[Test]
    public function the_text_report_limits_the_number_of_span_rows(): void
    {
        $clock = new FakeClock();
        $profiler = new Profiler(new Config(), $clock, microtime(true));

        for ($i = 0; $i < 6; ++$i) {
            $profiler->start('span ' . $i);
            $clock->advanceMs(1);
            $profiler->stop('span ' . $i);
        }

        $text = (new TextReporter(maxSpanRows: 2))->render($profiler->finish());

        $this->assertStringContainsString('4 more spans not shown', $text);
    }

    #[Test]
    public function the_json_report_is_valid_and_pretty_printing_is_optional(): void
    {
        $report = $this->sampleReport();

        $pretty = (new JsonReporter())->render($report);
        $compact = (new JsonReporter(pretty: false))->render($report);

        $this->assertJson($pretty);
        $this->assertJson($compact);
        $this->assertStringNotContainsString("\n", $compact);
        $this->assertSame(
            json_decode($pretty, true, 512, JSON_THROW_ON_ERROR),
            json_decode($compact, true, 512, JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function the_html_report_escapes_everything_that_comes_from_the_application(): void
    {
        $clock = new FakeClock();
        $profiler = new Profiler(new Config(), $clock, microtime(true));

        $profiler->start('<script>alert(1)</script>', '"><img src=x>');
        $clock->advanceMs(1);
        $profiler->stop('<script>alert(1)</script>');
        $profiler->recordQuery("SELECT '<b>bold</b>'", 1.0);

        $html = (new HtmlReporter())->render($profiler->finish());

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src=x>', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    #[Test]
    public function the_html_report_can_be_a_full_page(): void
    {
        $report = $this->sampleReport();

        $this->assertStringStartsWith('<!DOCTYPE html>', (new HtmlReporter(standalone: true))->render($report));
        $this->assertStringStartsWith('<style>', (new HtmlReporter())->render($report));
    }

    #[Test]
    public function the_server_timing_header_value_is_well_formed(): void
    {
        $value = (new ServerTimingReporter())->render($this->sampleReport());

        $this->assertStringStartsWith('total;dur=60.00;desc="Total time"', $value);
        $this->assertStringContainsString('queries;dur=', $value);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_]+;dur=[0-9.]+;desc="[^"\\\\]*"(, [A-Za-z0-9_]+;dur=[0-9.]+;desc="[^"\\\\]*")*$/', $value);
    }

    #[Test]
    public function the_server_timing_header_respects_the_metric_limit(): void
    {
        $value = (new ServerTimingReporter(maxMetrics: 1))->render($this->sampleReport());

        $this->assertSame(1, substr_count($value, ';dur='));
    }

    /**
     * A small profile with one nested span, a repeated query and 60 ms in total.
     */
    private function sampleReport(): Report
    {
        $clock = new FakeClock();
        $profiler = new Profiler(new Config(), $clock, microtime(true));

        $profiler->start('checkout', 'http');
        $clock->advanceMs(10);
        $profiler->start('load cart', 'db');
        $clock->advanceMs(40);

        for ($i = 1; $i <= 4; ++$i) {
            $profiler->recordQuery('SELECT * FROM items WHERE cart_id = ' . $i, 12.0);
        }

        $profiler->stop('load cart');
        $clock->advanceMs(10);
        $profiler->stop('checkout');
        $profiler->mark('done');

        return $profiler->finish();
    }
}
