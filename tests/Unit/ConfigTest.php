<?php

declare(strict_types=1);

namespace Perfscope\Tests\Unit;

use InvalidArgumentException;
use Perfscope\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Config::class)]
final class ConfigTest extends TestCase
{
    private const PREFIX = 'PERFSCOPE_TEST_';

    protected function tearDown(): void
    {
        foreach (['ENABLED', 'SLOW_SPAN_MS', 'SLOW_QUERY_MS', 'DUPLICATE_THRESHOLD', 'CAPTURE_BINDINGS'] as $name) {
            putenv(self::PREFIX . $name);
        }
    }

    #[Test]
    public function the_defaults_are_enabled_and_privacy_friendly(): void
    {
        $config = new Config();

        $this->assertTrue($config->enabled);
        $this->assertFalse($config->captureBindings);
        $this->assertFalse($config->strict);
    }

    #[Test]
    public function the_environment_factory_is_off_unless_asked(): void
    {
        $this->assertFalse(Config::fromEnvironment(self::PREFIX)->enabled);
    }

    #[Test]
    public function it_reads_values_from_the_environment(): void
    {
        putenv(self::PREFIX . 'ENABLED=yes');
        putenv(self::PREFIX . 'SLOW_SPAN_MS=250.5');
        putenv(self::PREFIX . 'SLOW_QUERY_MS=12');
        putenv(self::PREFIX . 'DUPLICATE_THRESHOLD=5');
        putenv(self::PREFIX . 'CAPTURE_BINDINGS=1');

        $config = Config::fromEnvironment(self::PREFIX);

        $this->assertTrue($config->enabled);
        $this->assertSame(250.5, $config->slowSpanMs);
        $this->assertSame(12.0, $config->slowQueryMs);
        $this->assertSame(5, $config->duplicateQueryThreshold);
        $this->assertTrue($config->captureBindings);
    }

    #[Test]
    public function invalid_environment_values_fall_back_to_the_defaults(): void
    {
        putenv(self::PREFIX . 'ENABLED=maybe');
        putenv(self::PREFIX . 'SLOW_SPAN_MS=fast');
        putenv(self::PREFIX . 'DUPLICATE_THRESHOLD=1');

        $config = Config::fromEnvironment(self::PREFIX);
        $defaults = new Config();

        $this->assertFalse($config->enabled);
        $this->assertSame($defaults->slowSpanMs, $config->slowSpanMs);
        $this->assertSame($defaults->duplicateQueryThreshold, $config->duplicateQueryThreshold);
    }

    #[Test]
    public function it_rejects_impossible_settings(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Config(maxSpans: 0);
    }
}
