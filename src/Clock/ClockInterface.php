<?php

declare(strict_types=1);

namespace Perfscope\Clock;

/**
 * A source of monotonic time.
 *
 * The profiler never asks the wall clock for the time, because the wall clock
 * can jump forwards or backwards (NTP corrections, daylight saving changes).
 * Instead it asks a clock for a nanosecond counter that only ever moves
 * forwards. Hiding that behind an interface also lets the test suite replace
 * the real clock with a fake one, so timing assertions are exact and never
 * flaky.
 */
interface ClockInterface
{
    /**
     * Returns a monotonic counter in nanoseconds.
     *
     * The absolute value has no meaning on its own. Only the difference
     * between two readings is useful.
     */
    public function nanoseconds(): int;
}
