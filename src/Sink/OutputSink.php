<?php

declare(strict_types=1);

namespace Perfscope\Sink;

use Perfscope\Report;
use Perfscope\Reporter\ReporterInterface;
use Perfscope\Reporter\TextReporter;

/**
 * Prints the report to the screen.
 *
 * Intended for command line scripts and for the bottom of an HTML page in
 * development. By default it stays silent for web requests, because printing
 * text into an API response or a file download would corrupt it. Pass
 * allowWeb: true to opt in when you know the response is a page for humans.
 */
final class OutputSink implements SinkInterface
{
    /**
     * @param string $target a PHP stream, such as php://output or php://stderr
     * @param bool $allowWeb print even when not running on the command line
     */
    public function __construct(
        private readonly ReporterInterface $reporter = new TextReporter(),
        private readonly string $target = 'php://output',
        private readonly bool $allowWeb = false,
    ) {}

    public function write(Report $report): void
    {
        if (!$this->allowWeb && !in_array(PHP_SAPI, ['cli', 'phpdbg'], true)) {
            return;
        }

        file_put_contents($this->target, $this->reporter->render($report) . PHP_EOL);
    }
}
