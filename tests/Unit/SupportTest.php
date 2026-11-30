<?php

declare(strict_types=1);

namespace Perfscope\Tests\Unit;

use Perfscope\Support\Format;
use Perfscope\Support\IniValue;
use Perfscope\Support\SqlNormalizer;
use Perfscope\Support\Statistics;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Format::class)]
#[CoversClass(IniValue::class)]
#[CoversClass(SqlNormalizer::class)]
#[CoversClass(Statistics::class)]
final class SupportTest extends TestCase
{
    /**
     * @return array<string, array{float, string}>
     */
    public static function millisecondCases(): array
    {
        return [
            'sub millisecond' => [0.5, '0.50 ms'],
            'plain milliseconds' => [12.345, '12.35 ms'],
            'switches to seconds' => [2_500.0, '2.50 s'],
        ];
    }

    #[Test]
    #[DataProvider('millisecondCases')]
    public function it_formats_milliseconds(float $input, string $expected): void
    {
        $this->assertSame($expected, Format::milliseconds($input));
    }

    #[Test]
    public function it_formats_adaptive_durations(): void
    {
        $this->assertSame('250 ns', Format::adaptive(250.0));
        $this->assertSame('1.50 us', Format::adaptive(1_500.0));
        $this->assertSame('2.00 ms', Format::adaptive(2_000_000.0));
        $this->assertSame('3.00 s', Format::adaptive(3_000_000_000.0));
    }

    #[Test]
    public function it_formats_bytes_and_memory_changes(): void
    {
        $this->assertSame('512 B', Format::bytes(512));
        $this->assertSame('1.50 KB', Format::bytes(1_536));
        $this->assertSame('2.00 MB', Format::bytes(2 * 1024 * 1024));
        $this->assertSame('+1.00 KB', Format::signedBytes(1_024));
        $this->assertSame('freed 1.00 KB', Format::signedBytes(-1_024));
    }

    #[Test]
    public function it_pluralises_counts(): void
    {
        $this->assertSame('1 query', Format::plural(1, 'query', 'queries'));
        $this->assertSame('0 queries', Format::plural(0, 'query', 'queries'));
        $this->assertSame('1 span', Format::plural(1, 'span'));
        $this->assertSame('3 spans', Format::plural(3, 'span'));
    }

    #[Test]
    public function it_truncates_text_without_splitting_multibyte_characters(): void
    {
        $this->assertSame('short', Format::truncate('short', 10));
        $this->assertSame('abcdefg...', Format::truncate('abcdefghijklmnop', 10));

        $cut = Format::truncate(str_repeat('é', 20), 11);

        $this->assertTrue(mb_check_encoding($cut, 'UTF-8'));
        $this->assertLessThanOrEqual(11, strlen($cut));
    }

    #[Test]
    public function it_reads_ini_sizes(): void
    {
        $this->assertSame(134_217_728, IniValue::bytes('128M'));
        $this->assertSame(1_073_741_824, IniValue::bytes('1G'));
        $this->assertSame(512 * 1024, IniValue::bytes('512K'));
        $this->assertSame(4096, IniValue::bytes('4096'));
        $this->assertNull(IniValue::bytes('-1'));
        $this->assertNull(IniValue::bytes('lots'));
    }

    #[Test]
    public function it_gives_matching_fingerprints_to_queries_that_only_differ_in_values(): void
    {
        $a = SqlNormalizer::fingerprint("SELECT * FROM users WHERE id = 4 AND name = 'Ann'");
        $b = SqlNormalizer::fingerprint("select *   from users\nwhere id = 99 and name = 'O\\'Neil'");

        $this->assertSame($a, $b);
        $this->assertSame("select * from users where id = ? and name = ?", $a);
    }

    #[Test]
    public function it_collapses_in_lists_and_keeps_digits_inside_names(): void
    {
        $this->assertSame(
            SqlNormalizer::fingerprint('SELECT * FROM t1 WHERE id IN (1, 2, 3)'),
            SqlNormalizer::fingerprint('SELECT * FROM t1 WHERE id IN (7)'),
        );
        $this->assertStringContainsString('t1', SqlNormalizer::fingerprint('SELECT * FROM t1'));
    }

    #[Test]
    public function it_computes_statistics(): void
    {
        $this->assertEqualsWithDelta(3.0, Statistics::mean([1, 2, 3, 4, 5]), 0.0001);
        $this->assertSame(0.0, Statistics::mean([]));
        $this->assertEqualsWithDelta(1.5811, Statistics::standardDeviation([1, 2, 3, 4, 5]), 0.0001);
        $this->assertSame(0.0, Statistics::standardDeviation([7]));
        $this->assertEqualsWithDelta(3.0, Statistics::percentile([1, 2, 3, 4, 5], 50.0), 0.0001);
        $this->assertEqualsWithDelta(4.8, Statistics::percentile([1, 2, 3, 4, 5], 95.0), 0.0001);
        $this->assertSame(0.0, Statistics::percentile([], 50.0));
    }
}
