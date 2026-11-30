<?php

/**
 * Database profiling: spot an N+1 query problem with ProfiledPdo.
 *
 * Run it from the project root with:   php examples/database.php
 *
 * It needs the pdo_sqlite extension, which most PHP installs include.
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Perfscope\Config;
use Perfscope\Database\ProfiledPdo;
use Perfscope\Profiler;
use Perfscope\Reporter\TextReporter;

$profiler = new Profiler(new Config());

// The only change to your own code: create the connection with ProfiledPdo.
$pdo = new ProfiledPdo('sqlite::memory:', null, null, null, $profiler);

// Set up some sample data. Each table is filled with a single multi row insert,
// so the setup does not look like repeated queries in the report.
$authors = [];
$posts = [];

for ($i = 1; $i <= 8; ++$i) {
    $authors[] = "('Author {$i}')";
    $posts[] = "({$i}, 'Post {$i}')";
}

$pdo->exec('CREATE TABLE authors (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, author_id INTEGER, title TEXT)');
$pdo->exec('INSERT INTO authors (name) VALUES ' . implode(', ', $authors));
$pdo->exec('INSERT INTO posts (author_id, title) VALUES ' . implode(', ', $posts));

$profiler->start('list posts', 'app');

// The classic N+1 pattern: one query for the list, then one more per row.
$rows = $pdo->query('SELECT id, author_id, title FROM posts')->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as $post) {
    $statement = $pdo->prepare('SELECT name FROM authors WHERE id = ?');
    $statement->execute([$post['author_id']]);
    $statement->fetchColumn();
}

$profiler->stop('list posts');

echo (new TextReporter())->render($profiler->finish());
