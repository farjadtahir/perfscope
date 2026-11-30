<?php

declare(strict_types=1);

namespace Perfscope\Tests\Support;

use Perfscope\Clock\ClockInterface;

/**
 * A clock that only moves when a test tells it to.
 *
 * With this in place every duration in a test is exact, so assertions never
 * depend on how fast the machine running them happens to be.
 */
final class FakeClock implements ClockInterface
{
    public function __construct(private int $now = 0) {}

    public function nanoseconds(): int
    {
        return $this->now;
    }

    public function advanceMs(float $milliseconds): void
    {
        $this->now += (int) round($milliseconds * 1_000_000);
    }

    public function advanceNs(int $nanoseconds): void
    {
        $this->now += $nanoseconds;
    }
}
