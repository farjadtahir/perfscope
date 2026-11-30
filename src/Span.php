<?php

declare(strict_types=1);

namespace Perfscope;

/**
 * One measured stretch of work, such as "render template" or "call payment API".
 *
 * Spans nest. A span that starts while another is open becomes its child, so
 * a finished profile is a tree. Two numbers matter for each span:
 *
 *  * total time: everything between start and stop, children included
 *  * self time: total time minus the time spent in direct children
 *
 * Self time is the number to optimise. A parent span can look slow only
 * because its children are slow, and the parent itself needs no fixing.
 *
 * All timestamps are nanoseconds relative to the moment the profiler was
 * created, so a span's start value doubles as its position on a timeline.
 */
final class Span
{
    private ?int $endNs = null;
    private int $endMemory;
    private int $childNs = 0;
    private bool $autoClosed = false;

    /**
     * @param array<string, scalar|null> $metadata free form context shown in reports
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $category,
        public readonly ?int $parentId,
        public readonly int $depth,
        public readonly int $startNs,
        public readonly int $startMemory,
        public readonly array $metadata = [],
    ) {
        $this->endMemory = $startMemory;
    }

    /**
     * Marks the span as finished. Called by the profiler, not by user code.
     *
     * @param bool $auto true when the profiler had to close the span because
     *                   its parent was stopped first
     */
    public function close(int $endNs, int $endMemory, bool $auto = false): void
    {
        $this->endNs = max($endNs, $this->startNs);
        $this->endMemory = $endMemory;
        $this->autoClosed = $auto;
    }

    /**
     * Adds time spent in a direct child, so self time can be worked out.
     */
    public function addChildTime(int $nanoseconds): void
    {
        $this->childNs += $nanoseconds;
    }

    public function isRunning(): bool
    {
        return $this->endNs === null;
    }

    public function wasAutoClosed(): bool
    {
        return $this->autoClosed;
    }

    /**
     * Moment the span ended, or its start if it is still running.
     */
    public function endNs(): int
    {
        return $this->endNs ?? $this->startNs;
    }

    public function durationNs(): int
    {
        return $this->endNs() - $this->startNs;
    }

    public function durationMs(): float
    {
        return $this->durationNs() / 1_000_000;
    }

    /**
     * Time spent in this span alone, excluding its children.
     */
    public function selfNs(): int
    {
        return max(0, $this->durationNs() - $this->childNs);
    }

    public function selfMs(): float
    {
        return $this->selfNs() / 1_000_000;
    }

    /**
     * Change in PHP memory use between start and stop. Negative when memory
     * was released while the span ran.
     */
    public function memoryDeltaBytes(): int
    {
        return $this->endMemory - $this->startMemory;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parentId,
            'name' => $this->name,
            'category' => $this->category,
            'depth' => $this->depth,
            'start_ms' => round($this->startNs / 1_000_000, 4),
            'duration_ms' => round($this->durationMs(), 4),
            'self_ms' => round($this->selfMs(), 4),
            'memory_delta_bytes' => $this->memoryDeltaBytes(),
            'auto_closed' => $this->autoClosed,
            'metadata' => $this->metadata,
        ];
    }
}
