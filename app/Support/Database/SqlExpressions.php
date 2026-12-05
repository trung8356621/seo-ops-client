<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Driver-aware SQL fragments (MySQL/MariaDB, PostgreSQL, SQLite for tests).
 * Identifiers and JSON paths must be trusted literals from code, never user input.
 */
final class SqlExpressions
{
    public static function yearMonth(string $column, ?string $connection = null): string
    {
        return match (self::driver($connection)) {
            'pgsql' => "to_char({$column}, 'YYYY-MM')",
            'sqlite' => "strftime('%Y-%m', {$column})",
            default => "DATE_FORMAT({$column}, '%Y-%m')",
        };
    }

    public static function calendarDate(string $column, ?string $connection = null): string
    {
        return match (self::driver($connection)) {
            'pgsql' => "({$column})::date",
            default => "DATE({$column})",
        };
    }

    public static function asDateTime(string $expression, ?string $connection = null): string
    {
        return match (self::driver($connection)) {
            'pgsql' => "({$expression})::timestamp",
            'sqlite' => "datetime({$expression})",
            default => "CAST({$expression} AS DATETIME)",
        };
    }

    /**
     * Unquoted text of a top-level JSON key (PG audit F15/F16). On PostgreSQL the column
     * may be json, jsonb or text holding JSON; invalid JSON text raises, as on MySQL.
     */
    public static function jsonText(string $column, string $key, ?string $connection = null): string
    {
        self::assertKey($key);

        return match (self::driver($connection)) {
            'pgsql' => "(({$column})::jsonb ->> '{$key}')",
            'sqlite' => "json_extract({$column}, '$.{$key}')",
            default => "JSON_UNQUOTE(JSON_EXTRACT({$column}, '$.{$key}'))",
        };
    }

    /**
     * Non-negative integer cast (MySQL CAST AS UNSIGNED, F15/F23). PostgreSQL returns NULL
     * for non-numeric text instead of raising, matching MySQL's lenient cast to a number.
     */
    public static function castUnsigned(string $expression, ?string $connection = null): string
    {
        return match (self::driver($connection)) {
            'pgsql' => "(CASE WHEN ({$expression})::text ~ '^[0-9]+$' THEN ({$expression})::text::bigint END)",
            'sqlite' => "CAST({$expression} AS INTEGER)",
            default => "CAST({$expression} AS UNSIGNED)",
        };
    }

    public static function castDecimal(string $expression, int $precision, int $scale, ?string $connection = null): string
    {
        return match (self::driver($connection)) {
            'pgsql' => "(CASE WHEN ({$expression})::text ~ '^-?[0-9]+(\\.[0-9]+)?([eE][-+]?[0-9]+)?$' THEN ({$expression})::text::numeric({$precision},{$scale}) END)",
            'sqlite' => "CAST({$expression} AS REAL)",
            default => "CAST({$expression} AS DECIMAL({$precision},{$scale}))",
        };
    }

    /** Milliseconds from $from to $to (MySQL TIMESTAMPDIFF(MICROSECOND)/1000, F20). */
    public static function millisBetween(string $from, string $to, ?string $connection = null): string
    {
        return match (self::driver($connection)) {
            'pgsql' => "(EXTRACT(EPOCH FROM (({$to}) - ({$from}))) * 1000)",
            'sqlite' => "((julianday({$to}) - julianday({$from})) * 86400000.0)",
            default => "(TIMESTAMPDIFF(MICROSECOND, {$from}, {$to}) / 1000)",
        };
    }

    /** Comma-joined aggregate (GROUP_CONCAT, F19). */
    public static function groupConcat(string $expression, ?string $connection = null): string
    {
        return match (self::driver($connection)) {
            'pgsql' => "string_agg(({$expression})::text, ',')",
            'sqlite' => "group_concat({$expression})",
            default => "GROUP_CONCAT({$expression})",
        };
    }

    /** True when $needle is one element of the comma list $list (FIND_IN_SET, F18). */
    public static function inCommaList(string $needle, string $list, ?string $connection = null): string
    {
        return match (self::driver($connection)) {
            'pgsql' => "(({$needle})::text = ANY(string_to_array(({$list})::text, ',')))",
            'sqlite' => "(',' || {$list} || ',' LIKE '%,' || {$needle} || ',%')",
            default => "FIND_IN_SET({$needle}, {$list}) > 0",
        };
    }

    /**
     * JSON_CONTAINS($column, ?) with one binding: the JSON-encoded candidate (F17/F27).
     * Rows whose text is not valid JSON never match (MySQL would raise on them).
     */
    public static function jsonContains(string $column, ?string $connection = null): string
    {
        return match (self::driver($connection)) {
            'pgsql' => "(CASE WHEN ({$column}) IS JSON THEN ({$column})::jsonb @> (?)::jsonb ELSE false END)",
            'sqlite' => "(json_valid({$column}) AND EXISTS (SELECT 1 FROM json_each({$column}) WHERE json_each.value = json_extract(?, '$')))",
            default => "(JSON_VALID({$column}) = 1 AND JSON_CONTAINS({$column}, ?))",
        };
    }

    /** Session-local "now minus N minutes" (DATE_SUB(NOW(), INTERVAL N MINUTE), F21). */
    public static function minutesAgo(int $minutes, ?string $connection = null): string
    {
        return match (self::driver($connection)) {
            'pgsql' => "(LOCALTIMESTAMP - interval '{$minutes} minutes')",
            'sqlite' => "datetime('now', '-{$minutes} minutes')",
            default => "DATE_SUB(NOW(), INTERVAL {$minutes} MINUTE)",
        };
    }

    /**
     * Integer id column compared with a numeric id stored as text (meta_value, F24).
     * MySQL keeps its implicit cast; PostgreSQL has no bigint = text operator.
     */
    public static function idEqualsText(string $idColumn, string $textExpression, ?string $connection = null): string
    {
        return match (self::driver($connection)) {
            'pgsql' => "{$idColumn} = ".self::castUnsigned($textExpression, $connection),
            default => "{$idColumn} = {$textExpression}",
        };
    }

    public static function driver(?string $connection = null): string
    {
        return DB::connection($connection)->getDriverName();
    }

    private static function assertKey(string $key): void
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $key) !== 1) {
            throw new \InvalidArgumentException("Unsafe JSON key [{$key}].");
        }
    }
}
