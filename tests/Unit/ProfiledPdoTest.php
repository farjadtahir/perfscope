<?php

declare(strict_types=1);

namespace Perfscope\Tests\Unit;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Perfscope\Config;
use Perfscope\Database\ProfiledPdo;
use Perfscope\Database\ProfiledStatement;
use Perfscope\Profiler;

#[CoversClass(ProfiledPdo::class)]
#[CoversClass(ProfiledStatement::class)]
final class ProfiledPdoTest extends TestCase
{
    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }
    }

    #[Test]
    public function it_records_exec_query_and_prepared_statements(): void
    {
        $profiler = new Profiler(new Config(captureBindings: true));
        $pdo = new ProfiledPdo('sqlite::memory:', null, null, null, $profiler);

        $pdo->exec('CREATE TABLE notes (id INTEGER PRIMARY KEY, body TEXT)');

        $insert = $pdo->prepare('INSERT INTO notes (body) VALUES (?)');
        $insert->execute(['first']);
        $insert->execute(['second']);

        $rows = $pdo->query('SELECT body FROM notes ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

        $report = $profiler->finish();

        $this->assertSame(['first', 'second'], $rows);
        $this->assertCount(4, $report->queries);
        $this->assertSame('CREATE TABLE notes (id INTEGER PRIMARY KEY, body TEXT)', $report->queries[0]->sql);
        $this->assertSame(['first'], $report->queries[1]->bindings);
        $this->assertStringContainsString('SELECT body FROM notes', $report->queries[3]->sql);
    }

    #[Test]
    public function it_still_records_a_query_that_fails_and_rethrows(): void
    {
        $profiler = new Profiler(new Config());
        $pdo = new ProfiledPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $profiler);

        try {
            $pdo->exec('THIS IS NOT SQL');
            $this->fail('A PDOException should have been thrown.');
        } catch (\PDOException) {
            $this->assertCount(1, $profiler->finish()->queries);
        }
    }
}
