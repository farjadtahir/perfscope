<?php

declare(strict_types=1);

namespace Perfscope\Sink;

use Perfscope\Report;

/**
 * A destination for finished reports: a file, the screen, a log service.
 *
 * Sinks decide WHERE a report goes. Reporters decide HOW it looks.
 */
interface SinkInterface
{
    public function write(Report $report): void;
}
