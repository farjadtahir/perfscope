<?php

declare(strict_types=1);

namespace Perfscope\Environment;

use Perfscope\Support\IniValue;

/**
 * A snapshot of the PHP runtime at the moment a profile is finished.
 *
 * Performance numbers only mean something alongside the conditions that
 * produced them. A profile taken with Xdebug loaded, or with OPcache off, can
 * be several times slower than production, and the Advisor uses this snapshot
 * to point that out.
 */
final readonly class Environment
{
    public function __construct(
        public string $phpVersion,
        public string $sapi,
        public string $os,
        public string $memoryLimit,
        public ?int $memoryLimitBytes,
        public int $peakMemoryBytes,
        public int $peakRealMemoryBytes,
        public bool $opcacheEnabled,
        public bool $opcacheValidateTimestamps,
        public bool $jitEnabled,
        public ?string $xdebugMode,
        public bool $assertionsActive,
        public int $includedFiles,
        public int $gcRuns,
        public int $gcCollected,
        public ?float $cpuUserMs,
        public ?float $cpuSystemMs,
    ) {}

    /**
     * Reads the live runtime.
     */
    public static function collect(): self
    {
        $memoryLimit = self::iniString('memory_limit') ?? 'unknown';
        $garbage = gc_status();
        $usage = function_exists('getrusage') ? getrusage() : false;

        $opcacheLoaded = extension_loaded('Zend OPcache');
        $opcacheEnabled = $opcacheLoaded
            && self::iniBool('opcache.enable')
            && (!in_array(PHP_SAPI, ['cli', 'phpdbg'], true) || self::iniBool('opcache.enable_cli'));

        $jitMode = strtolower(self::iniString('opcache.jit') ?? '');
        $jitBuffer = IniValue::bytes(self::iniString('opcache.jit_buffer_size') ?? '0') ?? 0;
        $jitEnabled = $opcacheEnabled
            && $jitBuffer > 0
            && !in_array($jitMode, ['off', 'disable', '0'], true);

        return new self(
            phpVersion: PHP_VERSION,
            sapi: PHP_SAPI,
            os: PHP_OS_FAMILY,
            memoryLimit: $memoryLimit,
            memoryLimitBytes: IniValue::bytes($memoryLimit),
            peakMemoryBytes: memory_get_peak_usage(),
            peakRealMemoryBytes: memory_get_peak_usage(true),
            opcacheEnabled: $opcacheEnabled,
            opcacheValidateTimestamps: self::iniBool('opcache.validate_timestamps'),
            jitEnabled: $jitEnabled,
            xdebugMode: self::xdebugMode(),
            assertionsActive: (int) ini_get('zend.assertions') >= 1,
            includedFiles: count(get_included_files()),
            gcRuns: $garbage['runs'],
            gcCollected: $garbage['collected'],
            cpuUserMs: is_array($usage) ? self::cpuMilliseconds($usage, 'ru_utime') : null,
            cpuSystemMs: is_array($usage) ? self::cpuMilliseconds($usage, 'ru_stime') : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'php_version' => $this->phpVersion,
            'sapi' => $this->sapi,
            'os' => $this->os,
            'memory_limit' => $this->memoryLimit,
            'peak_memory_bytes' => $this->peakMemoryBytes,
            'peak_real_memory_bytes' => $this->peakRealMemoryBytes,
            'opcache_enabled' => $this->opcacheEnabled,
            'opcache_validate_timestamps' => $this->opcacheValidateTimestamps,
            'jit_enabled' => $this->jitEnabled,
            'xdebug_mode' => $this->xdebugMode,
            'assertions_active' => $this->assertionsActive,
            'included_files' => $this->includedFiles,
            'gc_runs' => $this->gcRuns,
            'gc_collected' => $this->gcCollected,
            'cpu_user_ms' => $this->cpuUserMs,
            'cpu_system_ms' => $this->cpuSystemMs,
        ];
    }

    /**
     * Xdebug is configured by the XDEBUG_MODE environment variable first and
     * by the xdebug.mode ini setting second. Returns null when it is not loaded.
     */
    private static function xdebugMode(): ?string
    {
        if (!extension_loaded('xdebug')) {
            return null;
        }

        $fromEnvironment = getenv('XDEBUG_MODE');

        if (is_string($fromEnvironment) && $fromEnvironment !== '') {
            return $fromEnvironment;
        }

        return self::iniString('xdebug.mode') ?? 'unknown';
    }

    /**
     * Converts the seconds and microseconds that getrusage() reports into
     * milliseconds.
     *
     * @param array<int|string, mixed> $usage
     */
    private static function cpuMilliseconds(array $usage, string $prefix): float
    {
        $seconds = $usage[$prefix . '.tv_sec'] ?? 0;
        $microseconds = $usage[$prefix . '.tv_usec'] ?? 0;

        if (!is_int($seconds) || !is_int($microseconds)) {
            return 0.0;
        }

        return round(($seconds * 1_000) + ($microseconds / 1_000), 2);
    }

    private static function iniString(string $key): ?string
    {
        $value = ini_get($key);

        return $value === false ? null : $value;
    }

    private static function iniBool(string $key): bool
    {
        return filter_var(ini_get($key), FILTER_VALIDATE_BOOL);
    }
}
