<?php

declare(strict_types=1);

namespace App\Dashboard;

use PDO;

/**
 * SQL fragments that differ between the databases the app runs on (MySQL in
 * production, SQLite in tests).
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Sql
{
    private const SQLITE = 'sqlite';

    /** Start of an insert that skips rows breaking a unique key. */
    public static function insertIgnore(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === self::SQLITE ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
    }

    /** Aggregate joining the values of a group with a separator. */
    public static function groupConcat(PDO $pdo, string $column, string $separator): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === self::SQLITE
            ? sprintf("group_concat(%s, '%s')", $column, $separator)
            : sprintf("GROUP_CONCAT(%s SEPARATOR '%s')", $column, $separator);
    }

    /**
     * Runs the work in one transaction. Inside a transaction that is already
     * open it only runs the work, and the outer one decides about the result.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function transaction(PDO $pdo, callable $work): mixed
    {
        if ($pdo->inTransaction()) {
            return $work();
        }
        $pdo->beginTransaction();
        try {
            $result = $work();
            $pdo->commit();

            return $result;
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }
}
