<?php

declare(strict_types=1);

namespace Perfscope\Reporter;

use JsonException;
use Perfscope\Report;

/**
 * JSON report, designed for machines: log shippers, dashboards, scripts and
 * before and after comparisons in a pull request.
 *
 * With pretty printing off, the output is exactly one line, which makes the
 * file produced by a FileSink a valid "JSON Lines" log that tools such as jq
 * can read record by record.
 */
final class JsonReporter implements ReporterInterface
{
    public function __construct(private readonly bool $pretty = true) {}

    /**
     * @throws JsonException when the report cannot be encoded
     */
    public function render(Report $report): string
    {
        $flags = JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE
            | JSON_INVALID_UTF8_SUBSTITUTE;

        if ($this->pretty) {
            $flags |= JSON_PRETTY_PRINT;
        }

        return json_encode($report->toArray(), $flags);
    }
}
