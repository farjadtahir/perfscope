<?php

declare(strict_types=1);

namespace Perfscope\Sink;

use Perfscope\Exception\ProfilerException;
use Perfscope\Report;
use Perfscope\Reporter\JsonReporter;
use Perfscope\Reporter\ReporterInterface;

/**
 * Appends every report to a file.
 *
 * With the default one line JSON reporter the file becomes a "JSON Lines" log,
 * one profile per line, which is easy to search with jq, grep or any log tool.
 * Writes take an exclusive lock, so concurrent web requests never interleave
 * their output.
 *
 * Keep the file outside your public web root, because reports contain request
 * paths and SQL text.
 */
final class FileSink implements SinkInterface
{
    public function __construct(
        private readonly string $path,
        private readonly ReporterInterface $reporter = new JsonReporter(pretty: false),
    ) {}

    /**
     * @throws ProfilerException when the directory or file cannot be written
     */
    public function write(Report $report): void
    {
        $directory = dirname($this->path);

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new ProfilerException(sprintf('Cannot create the report directory "%s".', $directory));
        }

        $written = file_put_contents($this->path, $this->reporter->render($report) . PHP_EOL, FILE_APPEND | LOCK_EX);

        if ($written === false) {
            throw new ProfilerException(sprintf('Cannot write the report file "%s".', $this->path));
        }
    }
}
