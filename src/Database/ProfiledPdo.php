<?php

declare(strict_types=1);

namespace Perfscope\Database;

use PDO;
use PDOStatement;
use Perfscope\Perfscope;
use Perfscope\Profiler;

/**
 * A drop in replacement for PDO that records every query it runs.
 *
 * Swap one line where the connection is created:
 *
 *     $pdo = new ProfiledPdo($dsn, $user, $password, $options, $profiler);
 *
 * Everything else in the application keeps working, because ProfiledPdo is a
 * real PDO. Queries run through exec(), query() and prepared statements are
 * all timed.
 *
 * Limits worth knowing:
 *  * Values passed to bindValue() or bindParam() are not captured. Only values
 *    given directly to execute() are.
 *  * It cannot be combined with persistent connections, because PDO does not
 *    allow a custom statement class there.
 *  * It replaces the PDO::ATTR_STATEMENT_CLASS attribute.
 */
final class ProfiledPdo extends PDO
{
    private readonly Profiler $profiler;

    /**
     * @param array<int, mixed>|null $options regular PDO connection options
     */
    public function __construct(
        string $dsn,
        ?string $username = null,
        ?string $password = null,
        ?array $options = null,
        ?Profiler $profiler = null,
    ) {
        parent::__construct($dsn, $username, $password, $options);

        $this->profiler = $profiler ?? Perfscope::profiler();

        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ProfiledStatement::class, [$this->profiler]]);
    }

    public function exec(string $statement): int|false
    {
        $started = hrtime(true);

        try {
            return parent::exec($statement);
        } finally {
            $this->record($statement, $started);
        }
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $started = hrtime(true);

        try {
            return parent::query($query, $fetchMode, ...$fetchModeArgs);
        } finally {
            $this->record($query, $started);
        }
    }

    private function record(string $sql, int $startedNs): void
    {
        $this->profiler->recordQuery($sql, (hrtime(true) - $startedNs) / 1_000_000);
    }
}
