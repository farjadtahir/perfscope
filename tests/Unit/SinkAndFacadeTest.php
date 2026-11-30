<?php

declare(strict_types=1);

namespace Perfscope\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Perfscope\Config;
use Perfscope\Exception\ProfilerException;
use Perfscope\Perfscope;
use Perfscope\Profiler;
use Perfscope\Report;
use Perfscope\Sink\CallbackSink;
use Perfscope\Sink\FileSink;
use Perfscope\Sink\OutputSink;
use Perfscope\Tests\Support\FakeClock;

#[CoversClass(Perfscope::class)]
#[CoversClass(FileSink::class)]
#[CoversClass(OutputSink::class)]
#[CoversClass(CallbackSink::class)]
final class SinkAndFacadeTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'perfscope_' . bin2hex(random_bytes(6));
        Perfscope::reset();
    }

    protected function tearDown(): void
    {
        Perfscope::reset();

        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    #[Test]
    public function the_file_sink_appends_one_json_line_per_report(): void
    {
        $path = $this->directory . '/nested/profiles.jsonl';
        $sink = new FileSink($path);

        $sink->write($this->report());
        $sink->write($this->report());

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        $this->assertIsArray($lines);
        $this->assertCount(2, $lines);
        $this->assertJson($lines[0]);

        unlink($path);
        rmdir(dirname($path));
    }

    #[Test]
    public function the_file_sink_reports_an_unwritable_location(): void
    {
        $this->expectException(ProfilerException::class);

        // A directory path cannot be opened as a file for appending.
        @(new FileSink($this->directoryThatExists()))->write($this->report());
    }

    #[Test]
    public function the_callback_sink_hands_over_the_report(): void
    {
        $received = null;

        (new CallbackSink(static function (Report $report) use (&$received): void {
            $received = $report;
        }))->write($report = $this->report());

        $this->assertSame($report, $received);
    }

    #[Test]
    public function the_output_sink_prints_on_the_command_line(): void
    {
        $this->expectOutputRegex('/PERFSCOPE REPORT/');

        (new OutputSink())->write($this->report());
    }

    #[Test]
    public function the_facade_records_through_one_shared_profiler(): void
    {
        $profiler = Perfscope::boot(new Config(), new FakeClock());

        Perfscope::start('outer');
        $value = Perfscope::measure('inner', static fn (): string => 'result');
        Perfscope::stop('outer');
        Perfscope::mark('after');
        Perfscope::query('SELECT 1', 1.0);

        $report = Perfscope::finish();

        $this->assertSame($profiler, Perfscope::profiler());
        $this->assertSame('result', $value);
        $this->assertCount(2, $report->spans);
        $this->assertCount(1, $report->marks);
        $this->assertCount(1, $report->queries);
    }

    #[Test]
    public function the_facade_is_disabled_by_default_without_the_environment_switch(): void
    {
        putenv('PERFSCOPE_ENABLED');

        $this->assertFalse(Perfscope::profiler()->isEnabled());
    }

    private function directoryThatExists(): string
    {
        mkdir($this->directory, 0775, true);

        return $this->directory;
    }

    private function report(): Report
    {
        $clock = new FakeClock();
        $profiler = new Profiler(new Config(), $clock, microtime(true));

        $profiler->start('work');
        $clock->advanceMs(5);
        $profiler->stop('work');

        return $profiler->finish();
    }
}
