<?php

declare(strict_types=1);

namespace Perfscope;

use Perfscope\Clock\ClockInterface;
use Perfscope\Clock\SystemClock;
use Perfscope\Environment\Environment;
use Perfscope\Environment\RequestContext;
use Perfscope\Exception\ProfilerException;
use Perfscope\Support\Format;
use Perfscope\Support\SqlNormalizer;

/**
 * Records where time and memory go while PHP code runs.
 *
 * The profiler is an instrumentation profiler. You decide which pieces of work
 * are worth watching and wrap them in spans:
 *
 *     $profiler->start('load orders', 'db');
 *     // ... work ...
 *     $profiler->stop('load orders');
 *
 * or, shorter, with a callback:
 *
 *     $orders = $profiler->measure('load orders', fn () => $repository->all(), 'db');
 *
 * When the work is done, finish() returns a Report that reporters can print.
 *
 * Design rules:
 *  * It never throws into the application unless strict mode is on.
 *  * When disabled, every method returns immediately, so it is safe to leave
 *    the calls in production code.
 *  * Memory growth is bounded by Config::$maxSpans and Config::$maxQueries.
 */
final class Profiler
{
    private const NANOSECONDS_PER_MILLISECOND = 1_000_000;

    /** Longest bound parameter text kept per value, in bytes. */
    private const MAX_BINDING_BYTES = 200;

    private readonly int $originNs;
    private readonly float $preBootMs;

    /** @var list<Span> every span recorded so far, in start order */
    private array $spans = [];

    /** @var list<Span> spans that are started but not yet stopped, innermost last */
    private array $stack = [];

    /** @var list<Mark> */
    private array $marks = [];

    /** @var list<QueryRecord> */
    private array $queries = [];

    private int $nextSpanId = 1;
    private int $droppedSpans = 0;
    private int $droppedQueries = 0;

    /**
     * @param float|null $requestStartedAt Unix time with microseconds when the request began.
     *                                     Defaults to $_SERVER['REQUEST_TIME_FLOAT'], which lets
     *                                     the report show how long the application took to boot
     *                                     before the profiler existed.
     */
    public function __construct(
        private readonly Config $config = new Config(),
        private readonly ClockInterface $clock = new SystemClock(),
        ?float $requestStartedAt = null,
    ) {
        $this->originNs = $this->clock->nanoseconds();

        $requestStartedAt ??= isset($_SERVER['REQUEST_TIME_FLOAT']) && is_float($_SERVER['REQUEST_TIME_FLOAT'])
            ? $_SERVER['REQUEST_TIME_FLOAT']
            : null;

        $this->preBootMs = $requestStartedAt === null
            ? 0.0
            : max(0.0, (microtime(true) - $requestStartedAt) * 1_000.0);
    }

    public function isEnabled(): bool
    {
        return $this->config->enabled;
    }

    public function config(): Config
    {
        return $this->config;
    }

    /**
     * Milliseconds since the profiler was created. Handy for ad hoc logging.
     */
    public function elapsedMs(): float
    {
        return $this->now() / self::NANOSECONDS_PER_MILLISECOND;
    }

    /**
     * Opens a span. Pair it with stop() using the same name.
     *
     * @param string $name label shown in reports, for example "render invoice"
     * @param string $category groups spans in the summary, for example "db", "http", "view"
     * @param array<string, scalar|null> $metadata extra context shown in reports
     *
     * @return bool true when the span was recorded. False when profiling is
     *              disabled or the span limit was reached.
     */
    public function start(string $name, string $category = 'app', array $metadata = []): bool
    {
        if (!$this->config->enabled) {
            return false;
        }

        if (count($this->spans) >= $this->config->maxSpans) {
            ++$this->droppedSpans;

            return false;
        }

        $parent = $this->currentSpan();

        $span = new Span(
            id: $this->nextSpanId++,
            name: $name,
            category: $category,
            parentId: $parent?->id,
            depth: count($this->stack),
            startNs: $this->now(),
            startMemory: memory_get_usage(),
            metadata: $metadata,
        );

        $this->spans[] = $span;
        $this->stack[] = $span;

        return true;
    }

    /**
     * Closes the innermost open span with this name.
     *
     * If spans were opened after it and never closed, they are closed too and
     * flagged as auto closed, so one forgotten stop() cannot corrupt the tree.
     *
     * @return float the span duration in milliseconds, or 0.0 when nothing matched
     *
     * @throws ProfilerException in strict mode when no open span has this name
     */
    public function stop(string $name): float
    {
        if (!$this->config->enabled) {
            return 0.0;
        }

        $index = $this->findOpenSpan($name);

        if ($index === null) {
            if ($this->config->strict) {
                throw new ProfilerException(sprintf('No open span named "%s" to stop.', $name));
            }

            return 0.0;
        }

        $now = $this->now();
        $memory = memory_get_usage();
        $target = $this->stack[$index];

        // Close anything that was left open inside the target, innermost first.
        for ($i = count($this->stack) - 1; $i > $index; --$i) {
            $this->closeSpan($this->stack[$i], $this->stack[$i - 1], $now, $memory, true);
        }

        $this->closeSpan($target, $index > 0 ? $this->stack[$index - 1] : null, $now, $memory, false);
        $this->stack = array_slice($this->stack, 0, $index);

        return $target->durationMs();
    }

    /**
     * Runs a callback inside a span and returns whatever the callback returns.
     *
     * The span is closed even if the callback throws, and the exception then
     * continues on its way untouched. When profiling is disabled the callback
     * still runs, so wrapping code in measure() never changes behaviour.
     *
     * @template T
     *
     * @param callable(): T $callback
     * @param array<string, scalar|null> $metadata
     *
     * @return T
     */
    public function measure(string $name, callable $callback, string $category = 'app', array $metadata = []): mixed
    {
        $started = $this->start($name, $category, $metadata);

        try {
            return $callback();
        } finally {
            if ($started) {
                $this->stop($name);
            }
        }
    }

    /**
     * Records a named instant on the timeline.
     */
    public function mark(string $label): void
    {
        if (!$this->config->enabled) {
            return;
        }

        $this->marks[] = new Mark($label, $this->now(), memory_get_usage());
    }

    /**
     * Records a query that something else already timed.
     *
     * This is the entry point for framework integrations. A Laravel
     * DB::listen callback, a WordPress query log or a Doctrine logger can all
     * report their queries here.
     *
     * @param float $durationMs how long the query took, in milliseconds
     * @param array<int|string, mixed> $bindings parameter values, kept only when Config::$captureBindings is on
     */
    public function recordQuery(string $sql, float $durationMs, array $bindings = []): void
    {
        if (!$this->config->enabled) {
            return;
        }

        if (count($this->queries) >= $this->config->maxQueries) {
            ++$this->droppedQueries;

            return;
        }

        $durationNs = (int) round(max(0.0, $durationMs) * self::NANOSECONDS_PER_MILLISECOND);

        $this->queries[] = new QueryRecord(
            sql: Format::truncate($sql, $this->config->maxSqlLength),
            fingerprint: SqlNormalizer::fingerprint($sql),
            startNs: max(0, $this->now() - $durationNs),
            durationNs: $durationNs,
            bindings: $this->config->captureBindings ? $this->describeBindings($bindings) : [],
            spanId: $this->currentSpan()?->id,
        );
    }

    /**
     * Times a callback and records it as a query.
     *
     * @template T
     *
     * @param callable(): T $callback
     * @param array<int|string, mixed> $bindings
     *
     * @return T
     */
    public function timeQuery(string $sql, callable $callback, array $bindings = []): mixed
    {
        if (!$this->config->enabled) {
            return $callback();
        }

        $started = $this->clock->nanoseconds();

        try {
            return $callback();
        } finally {
            $elapsed = $this->clock->nanoseconds() - $started;
            $this->recordQuery($sql, $elapsed / self::NANOSECONDS_PER_MILLISECOND, $bindings);
        }
    }

    /**
     * Ends the session and returns the report.
     *
     * Any span still open is closed and flagged as auto closed. Call this once,
     * at the end of the request or script. Ignoring the result makes no sense,
     * so PHP 8.5 warns about it through the NoDiscard attribute. Older
     * versions simply skip the attribute.
     */
    #[\NoDiscard]
    public function finish(): Report
    {
        $now = $this->now();
        $memory = memory_get_usage();

        for ($i = count($this->stack) - 1; $i >= 0; --$i) {
            $this->closeSpan($this->stack[$i], $i > 0 ? $this->stack[$i - 1] : null, $now, $memory, true);
        }

        $this->stack = [];

        return new Report(
            generatedAt: time(),
            totalNs: $now,
            preBootMs: $this->preBootMs,
            spans: $this->spans,
            marks: $this->marks,
            queries: $this->queries,
            environment: Environment::collect(),
            context: RequestContext::fromServer($_SERVER),
            config: $this->config,
            droppedSpans: $this->droppedSpans,
            droppedQueries: $this->droppedQueries,
        );
    }

    /**
     * Nanoseconds since the profiler was created.
     */
    private function now(): int
    {
        return $this->clock->nanoseconds() - $this->originNs;
    }

    private function currentSpan(): ?Span
    {
        return $this->stack === [] ? null : $this->stack[count($this->stack) - 1];
    }

    /**
     * Position in the stack of the innermost open span with this name.
     */
    private function findOpenSpan(string $name): ?int
    {
        for ($i = count($this->stack) - 1; $i >= 0; --$i) {
            if ($this->stack[$i]->name === $name) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Closes a span and credits its time to the parent, so the parent can
     * work out its own self time later.
     */
    private function closeSpan(Span $span, ?Span $parent, int $now, int $memory, bool $auto): void
    {
        $span->close($now, $memory, $auto);
        $parent?->addChildTime($span->durationNs());
    }

    /**
     * Turns arbitrary bound values into short, safe strings.
     *
     * @param array<int|string, mixed> $bindings
     *
     * @return array<int|string, string>
     */
    private function describeBindings(array $bindings): array
    {
        $described = [];

        foreach ($bindings as $key => $value) {
            $described[$key] = match (true) {
                $value === null => 'NULL',
                is_bool($value) => $value ? 'true' : 'false',
                is_scalar($value) => Format::truncate((string) $value, self::MAX_BINDING_BYTES),
                default => '[' . get_debug_type($value) . ']',
            };
        }

        return $described;
    }
}
