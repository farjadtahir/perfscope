<?php

declare(strict_types=1);

namespace Perfscope\Reporter;

use Perfscope\Report;

/**
 * Turns a Report into a string.
 *
 * Reporters only format. Where the text goes (a file, the screen, a log) is
 * decided by a Sink. Keeping the two apart means any format can be sent to any
 * destination.
 */
interface ReporterInterface
{
    public function render(Report $report): string;
}
