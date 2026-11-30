<?php

declare(strict_types=1);

namespace Perfscope\Database;

use PDOStatement;
use Perfscope\Profiler;

/**
 * A prepared statement that reports how long each execute() call took.
 *
 * You never create this class yourself. ProfiledPdo tells PDO to use it for
 * every statement it prepares.
 */
final class ProfiledStatement extends PDOStatement
{
    /**
     * PDO creates the statement object and calls this constructor itself,
     * passing the arguments listed in ProfiledPdo. PDO requires the
     * constructor to be protected.
     */
    protected function __construct(private readonly Profiler $profiler) {}

    /**
     * @param array<int|string, mixed>|null $params
     */
    public function execute(?array $params = null): bool
    {
        $started = hrtime(true);

        try {
            return parent::execute($params);
        } finally {
            $this->profiler->recordQuery(
                $this->queryString,
                (hrtime(true) - $started) / 1_000_000,
                $params ?? [],
            );
        }
    }
}
