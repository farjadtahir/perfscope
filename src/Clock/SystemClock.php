<?php

declare(strict_types=1);

namespace Perfscope\Clock;

/**
 * The production clock, backed by PHP's high resolution timer.
 *
 * hrtime() is monotonic and does not depend on the system date or time zone,
 * which makes it the right tool for measuring elapsed time.
 */
final class SystemClock implements ClockInterface
{
    public function nanoseconds(): int
    {
        return hrtime(true);
    }
}
