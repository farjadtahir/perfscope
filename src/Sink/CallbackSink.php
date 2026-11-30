<?php

declare(strict_types=1);

namespace Perfscope\Sink;

use Closure;
use Perfscope\Report;

/**
 * Hands the report to your own function.
 *
 * Use this to forward profiles to a logger, a metrics service or a database
 * without writing a full sink class:
 *
 *     new CallbackSink(fn (Report $report) => $logger->info('profile', $report->toArray()));
 */
final class CallbackSink implements SinkInterface
{
    /** @var Closure(Report): void */
    private readonly Closure $callback;

    /**
     * @param callable(Report): void $callback
     */
    public function __construct(callable $callback)
    {
        $this->callback = $callback(...);
    }

    public function write(Report $report): void
    {
        ($this->callback)($report);
    }
}
