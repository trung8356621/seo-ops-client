<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * `prompt_results` lives on the Core connection, `seo_prompt_result_links` on the SEO connection
 * (omi_seo_ai). The legacy link-table migration created `prompt_result_id → prompt_results(id)`
 * inside the SEO database, which points at a stale same-named table and rejects every real link
 * (SQLSTATE 23503 on PostgreSQL). This helper removes that one constraint, driver-agnostic
 * (MySQL/MariaDB, PostgreSQL, SQLite) via Schema::getForeignKeys(). Other FKs are untouched.
 */
final class PromptResultLinkForeignKey
{
    public const CONNECTION = 'omi_seo_ai';

    public const TABLE = 'seo_prompt_result_links';

    /**
     * Drop every FK on seo_prompt_result_links(prompt_result_id) → prompt_results. Idempotent.
     * Errors propagate: a failed drop must fail the migration, never report success.
     *
     * @return list<string> dropped constraint names
     */
    public static function drop(string $connection = self::CONNECTION): array
    {
        if (config('database.connections.'.$connection) === null) {
            Log::info('prompt_result_link_fk.skip', ['reason' => 'connection_not_configured', 'connection' => $connection]);

            return [];
        }

        $schema = Schema::connection($connection);
        if (! $schema->hasTable(self::TABLE)) {
            return [];
        }

        $names = self::find($connection);
        if ($names === []) {
            return [];
        }

        $db = DB::connection($connection);
        if ($db->getDriverName() === 'pgsql' && $db->transactionLevel() > 0) {
            // Never queue behind live traffic for long: fail fast instead of blocking writers.
            $db->statement("SET LOCAL lock_timeout = '5s'");
        }

        foreach ($names as $name) {
            $schema->table(self::TABLE, function (Blueprint $table) use ($name): void {
                // SQLite reports FKs without a name: drop by column there.
                $table->dropForeign($name !== '' ? $name : ['prompt_result_id']);
            });
        }

        $remaining = self::find($connection);
        if ($remaining !== []) {
            throw new \RuntimeException(sprintf(
                'Cross-database FK still present on %s.%s after drop: %s',
                $connection,
                self::TABLE,
                implode(', ', $remaining),
            ));
        }

        Log::info('prompt_result_link_fk.dropped', ['connection' => $connection, 'constraints' => $names]);

        return $names;
    }

    /**
     * @return list<string> constraint names ('' when the driver reports unnamed FKs, e.g. SQLite)
     */
    public static function find(string $connection = self::CONNECTION): array
    {
        $names = [];
        foreach (Schema::connection($connection)->getForeignKeys(self::TABLE) as $foreignKey) {
            $columns = array_map(static fn ($column): string => strtolower((string) $column), (array) ($foreignKey['columns'] ?? []));
            if ($columns === ['prompt_result_id'] && strtolower((string) ($foreignKey['foreign_table'] ?? '')) === 'prompt_results') {
                $names[] = (string) $foreignKey['name'];
            }
        }

        return $names;
    }
}
