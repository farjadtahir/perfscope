<?php

declare(strict_types=1);

namespace Perfscope;

/**
 * Combined self time of every span in one category.
 *
 * Self time is used, rather than total time, so a span nested inside another
 * span of a different category is never counted twice.
 */
final readonly class CategoryTotal
{
    public function __construct(
        public int $count,
        public int $selfNs,
    ) {}

    public function selfMs(): float
    {
        return $this->selfNs / 1_000_000;
    }
}
