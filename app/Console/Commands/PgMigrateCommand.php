<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Database\AddonMigrationRegistrar;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Post-baseline migrations on PostgreSQL. A PG database starts from
 * database/pg-baseline (seo-ops:pg-baseline-load), whose `migrations` rows mark the
 * folded history as run; this command then runs only the newer migrations, per
 * connection, on that connection's own repository (core + every addon connection —
 * plain `migrate` only covers the core connection).
 *
 * Before applying, each connection's pending migrations are rendered with --pretend
 * and the SQL is scanned for MySQL-only constructs; flagged connections are not
 * migrated. Back up first (docker/lab/scripts/lab.sh backup).
 */
final class PgMigrateCommand extends Command
{
    /** MySQL-only SQL that the PostgreSQL grammar never emits (raw DB::statement / unprepared). */
    private const MYSQL_ONLY = [
        'backtick identifier' => '/`[A-Za-z0-9_]+`/',
        'ENGINE=' => '/\bENGINE\s*=/i',
        'AUTO_INCREMENT' => '/\bAUTO_INCREMENT\b/i',
        'UNSIGNED' => '/\bUNSIGNED\b/i',
        'FULLTEXT' => '/\bFULLTEXT\b/i',
        'ON UPDATE CURRENT_TIMESTAMP' => '/ON\s+UPDATE\s+CURRENT_TIMESTAMP/i',
        'utf8mb4 collation/charset' => '/\butf8mb4/i',
        'MySQL function' => '/\b(FIND_IN_SET|GROUP_CONCAT|IFNULL|JSON_EXTRACT|JSON_UNQUOTE|DATE_FORMAT|UNIX_TIMESTAMP|STR_TO_DATE)\s*\(/i',
        'MODIFY COLUMN' => '/\bMODIFY\s+(COLUMN\s+)?[A-Za-z0-9_"`]+/i',
        'INSERT IGNORE / REPLACE INTO' => '/\b(INSERT\s+IGNORE|REPLACE\s+INTO)\b/i',
    ];

    protected $signature = 'seo-ops:pg-migrate
        {--connection=* : Limit to these connections (default: core + every addon connection)}
        {--path=* : Extra migration directories for the given connection(s) (absolute)}
        {--status : Only list pending migrations}
        {--pretend : Only print the SQL of pending migrations and the compatibility scan}';

    protected $description = 'Run post-baseline migrations on PostgreSQL connections, with a MySQL-only SQL scan';

    public function handle(AddonMigrationRegistrar $registrar): int
    {
        $plan = $this->plan($registrar);
        foreach (array_keys($plan) as $connection) {
            if (DB::connection($connection)->getDriverName() !== 'pgsql') {
                $this->error("Refused: connection [{$connection}] is not pgsql. Use the regular migrate flow on MySQL.");

                return self::FAILURE;
            }
        }

        $blocked = 0;
        foreach ($plan as $connection => $paths) {
            $pending = $this->pending($connection, $paths);
            $this->info(sprintf('[%s] %d pending', $connection, count($pending)));
            foreach ($pending as $name) {
                $this->line('  - '.$name);
            }
            if ($pending === [] || $this->option('status')) {
                continue;
            }

            $sql = $this->pretend($connection, $paths);
            // Fail closed: the scan is only meaningful if the dry run rendered every pending migration.
            $unrendered = array_values(array_filter($pending, static fn (string $name): bool => ! str_contains($sql, $name)));
            if ($unrendered !== []) {
                $blocked++;
                $this->error("  [{$connection}] not migrated: dry run did not render ".implode(', ', $unrendered).'.');

                continue;
            }
            // Scan only the rendered statements (Laravel prefixes them with ⇂), not migration names.
            preg_match_all('/⇂\s*(.+)$/mu', $sql, $statements);
            $findings = $this->scan($statements[1] !== [] ? implode("\n", $statements[1]) : $sql);
            if ($this->option('pretend')) {
                $this->line($sql);
            }
            foreach ($findings as $finding) {
                $this->warn("  MySQL-only SQL: {$finding}");
            }
            if ($findings !== []) {
                $blocked++;
                $this->error("  [{$connection}] not migrated: fix the migration (driver branch) first.");

                continue;
            }
            if ($this->option('pretend')) {
                continue;
            }

            $exit = Artisan::call('migrate', ['--database' => $connection, '--path' => $paths, '--realpath' => true, '--force' => true, '--step' => true]);
            $this->line(trim(Artisan::output()));
            if ($exit !== 0) {
                $this->error("  [{$connection}] migrate failed.");

                return self::FAILURE;
            }
        }

        return $blocked === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array<string, list<string>> connection => absolute migration dirs
     */
    private function plan(AddonMigrationRegistrar $registrar): array
    {
        $core = (string) config('database.core_connection', 'mysql');
        $plan = [$core => array_merge([database_path('migrations')], $registrar->pathsForConnection($core))];
        foreach ($registrar->pathsByConnection() as $connection => $paths) {
            $plan[$connection] = array_values(array_unique(array_merge($plan[$connection] ?? [], $paths)));
        }
        if ($only = (array) $this->option('connection')) {
            $plan = array_intersect_key($plan, array_flip($only)) + array_fill_keys(array_diff($only, array_keys($plan)), []);
        }
        if ($extra = (array) $this->option('path')) {
            foreach (array_keys($plan) as $connection) {
                $plan[$connection] = array_values(array_unique(array_merge($plan[$connection], $extra)));
            }
        }

        return array_map(static fn (array $paths): array => array_values(array_filter($paths, 'is_dir')), $plan);
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    private function pending(string $connection, array $paths): array
    {
        $migrator = app('migrator');
        $previous = $migrator->getConnection();
        $migrator->setConnection($connection);
        try {
            if (! $migrator->repositoryExists()) {
                throw new \RuntimeException("Connection [{$connection}] has no migrations table: load the PG baseline first.");
            }
            $ran = $migrator->getRepository()->getRan();

            return array_values(array_diff(array_keys($migrator->getMigrationFiles($paths)), $ran));
        } finally {
            $migrator->setConnection($previous);
        }
    }

    /**
     * @param  list<string>  $paths
     */
    private function pretend(string $connection, array $paths): string
    {
        $out = new BufferedOutput;
        Artisan::call('migrate', ['--database' => $connection, '--path' => $paths, '--realpath' => true, '--force' => true, '--pretend' => true], $out);

        return $out->fetch();
    }

    /**
     * @return list<string>
     */
    public function scan(string $sql): array
    {
        $found = [];
        foreach (self::MYSQL_ONLY as $label => $pattern) {
            if (preg_match($pattern, $sql, $m) === 1) {
                $found[] = "{$label} ({$m[0]})";
            }
        }

        return $found;
    }
}
