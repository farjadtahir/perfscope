<?php

/**
 * Basic usage: time a few pieces of work and print a report.
 *
 * Run it from the project root with:   php examples/basic.php
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Perfscope\Config;
use Perfscope\Profiler;
use Perfscope\Reporter\TextReporter;

// Create a profiler. Profiling is on because we built the Config ourselves.
$profiler = new Profiler(new Config(slowSpanMs: 40.0));

$profiler->start('handle request', 'http');

// Wrap a piece of work with measure(). It returns whatever the callback returns.
$config = $profiler->measure('load configuration', static function (): array {
    usleep(8_000); // pretend to read files from disk

    return ['theme' => 'dark'];
}, 'io');

$profiler->mark('configuration ready');

// Spans can nest. The parent's "self" time excludes its children.
$profiler->start('build page', 'view');

$profiler->measure('render header', static fn () => usleep(6_000), 'view');
$profiler->measure('render products', static fn () => usleep(55_000), 'view');
$profiler->measure('render footer', static fn () => usleep(4_000), 'view');

$profiler->stop('build page');

// A query that something else already timed can be reported directly.
// Frameworks usually give you the SQL text and the duration in milliseconds.
$profiler->recordQuery('SELECT * FROM products WHERE active = 1', 12.4);

$profiler->stop('handle request');

// Finish the session and print the result.
echo (new TextReporter())->render($profiler->finish());

unset($config);
