<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads database/pg-baseline/{connection}.sql into an EMPTY PostgreSQL database.
 * PostgreSQL schemas start from this baseline instead of replaying the MySQL
 * migration chain (PG audit P0); later migrations then run normally.
 * Refuses non-pgsql connections and any database that already has tables.
 */
final class LoadPgBaselineCommand extends Command
{
    private const CONNECTIONS = ['mysql', 'omi_seo_ai', 'omi_seeding', 'omi_social_automation'];

    protected $signature = 'seo-ops:pg-baseline-load {connection?* : Connections to load (default: all four)}';

    protected $description = 'Load the PostgreSQL baseline schema into empty pgsql databases';

    public function handle(): int
    {
        $connections = (array) $this->argument('connection') ?: self::CONNECTIONS;
        foreach ($connections as $name) {
            if (! in_array($name, self::CONNECTIONS, true)) {
                $this->error("Unknown connection [{$name}].");

                return self::FAILURE;
            }
        }

        foreach ($connections as $name) {
            $this->load((string) $name);
        }

        return self::SUCCESS;
    }

    private function load(string $name): void
    {
        $db = DB::connection($name);
        if ($db->getDriverName() !== 'pgsql') {
            throw new RuntimeException("Connection [{$name}] is not pgsql; baseline refused.");
        }
        $tables = (int) $db->scalar("SELECT count(*) FROM information_schema.tables WHERE table_schema = current_schema() AND table_type = 'BASE TABLE'");
        if ($tables > 0) {
            throw new RuntimeException("Database [{$db->getDatabaseName()}] on [{$name}] already has {$tables} tables; baseline only loads into an empty database.");
        }

        $file = database_path("pg-baseline/{$name}.sql");
        $sql = is_file($file) ? file_get_contents($file) : false;
        if ($sql === false || $sql === '') {
            throw new RuntimeException("Baseline file missing: {$file}");
        }

        // One transaction: PostgreSQL DDL is transactional, so a failure leaves the database empty.
        $db->transaction(static fn () => $db->getPdo()->exec($sql));

        $count = (int) $db->scalar("SELECT count(*) FROM information_schema.tables WHERE table_schema = current_schema() AND table_type = 'BASE TABLE'");
        $migrations = (int) $db->table('migrations')->count();
        $this->info("{$name}: {$count} tables, {$migrations} migrations recorded ({$db->getDatabaseName()}).");
    }
}
