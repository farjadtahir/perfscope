<?php

declare(strict_types=1);

namespace Perfscope;

use Perfscope\Clock\ClockInterface;
use Perfscope\Clock\SystemClock;
use Perfscope\Sink\SinkInterface;
use Throwable;

/**
 * Static shortcut to one shared Profiler.
 *
 * This is the easiest way to use Perfscope in an existing project, because
 * any file can add a span without receiving a profiler object first:
 *
 *     Perfscope::boot(Config::fromEnvironment());
 *     Perfscope::register(new FileSink('/var/log/app/perfscope.jsonl'));
 *
 *     Perfscope::start('checkout');
 *     // ... work ...
 *     Perfscope::stop('checkout');
 *
 * Code that prefers dependency injection can ignore this class and create
 * Profiler objects directly. Both styles produce identical reports.
 *
 * If you never call boot(), the first call creates a profiler from
 * Config::fromEnvironment(), which means profiling stays OFF unless the
 * PERFSCOPE_ENABLED environment variable is set. That keeps leftover calls
 * harmless in production.
 */
final class Perfscope
{
    private static ?Profiler $profiler = null;

    /** @var list<SinkInterface> */
    private static array $sinks = [];

    private static bool $shutdownRegistered = false;

    /**
     * Creates the shared profiler, replacing any earlier one.
     *
     * Call this as early as possible, ideally on the first line of your entry
     * point, so the timeline starts as close to the real start as it can.
     */
    public static function boot(?Config $config = null, ?ClockInterface $clock = null): Profiler
    {
        return self::$profiler = new Profiler(
            $config ?? Config::fromEnvironment(),
            $clock ?? new SystemClock(),
        );
    }

    /**
     * Returns the shared profiler, creating it from the environment on first use.
     */
    public static function profiler(): Profiler
    {
        return self::$profiler ??= new Profiler(Config::fromEnvironment());
    }

    /**
     * @param array<string, scalar|null> $metadata
     */
    public static function start(string $name, string $category = 'app', array $metadata = []): bool
    {
        return self::profiler()->start($name, $category, $metadata);
    }

    public static function stop(string $name): float
    {
        return self::profiler()->stop($name);
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     * @param array<string, scalar|null> $metadata
     *
     * @return T
     */
    public static function measure(string $name, callable $callback, string $category = 'app', array $metadata = []): mixed
    {
        return self::profiler()->measure($name, $callback, $category, $metadata);
    }

    public static function mark(string $label): void
    {
        self::profiler()->mark($label);
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public static function query(string $sql, float $durationMs, array $bindings = []): void
    {
        self::profiler()->recordQuery($sql, $durationMs, $bindings);
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     * @param array<int|string, mixed> $bindings
     *
     * @return T
     */
    public static function timeQuery(string $sql, callable $callback, array $bindings = []): mixed
    {
        return self::profiler()->timeQuery($sql, $callback, $bindings);
    }

    #[\NoDiscard]
    public static function finish(): Report
    {
        return self::profiler()->finish();
    }

    /**
     * Sends a report to the given sinks automatically when the script ends.
     *
     * This registers a PHP shutdown function once. It finishes the profile and
     * writes it to every sink. A sink that fails is logged with error_log()
     * and never breaks the response or hides the other sinks.
     */
    public static function register(SinkInterface ...$sinks): void
    {
        // Touch the profiler now so lazy creation does not start the clock late.
        self::profiler();

        foreach ($sinks as $sink) {
            self::$sinks[] = $sink;
        }

        if (self::$shutdownRegistered) {
            return;
        }

        self::$shutdownRegistered = true;
        register_shutdown_function(self::flush(...));
    }

    /**
     * Forgets the shared profiler and every registered sink. Mainly for tests.
     */
    public static function reset(): void
    {
        self::$profiler = null;
        self::$sinks = [];
    }

    /**
     * Shutdown handler: finishes the profile and hands it to each sink.
     */
    private static function flush(): void
    {
        $profiler = self::$profiler;

        if ($profiler === null || !$profiler->isEnabled() || self::$sinks === []) {
            return;
        }

        try {
            $report = $profiler->finish();
        } catch (Throwable $error) {
            error_log('Perfscope: could not finish the profile: ' . $error->getMessage());

            return;
        }

        foreach (self::$sinks as $sink) {
            try {
                $sink->write($report);
            } catch (Throwable $error) {
                error_log('Perfscope: ' . $sink::class . ' failed: ' . $error->getMessage());
            }
        }
    }
}
