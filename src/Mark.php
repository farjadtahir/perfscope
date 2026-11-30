<?php

declare(strict_types=1);

namespace Perfscope;

/**
 * A named instant on the timeline, such as "routes loaded" or "cache warmed".
 *
 * Use a mark when you care about WHEN something happened rather than how long
 * it took. A span has a start and an end. A mark is a single point.
 */
final readonly class Mark
{
    public function __construct(
        public string $label,
        public int $atNs,
        public int $memoryBytes,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'at_ms' => round($this->atNs / 1_000_000, 4),
            'memory_bytes' => $this->memoryBytes,
        ];
    }
}
