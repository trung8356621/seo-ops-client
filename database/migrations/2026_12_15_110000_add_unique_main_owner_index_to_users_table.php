<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = (string) config('database.core_connection', config('database.default'));
        if (! Schema::connection($connection)->hasTable('users')
            || ! Schema::connection($connection)->hasColumn('users', 'is_main_owner')
        ) {
            return;
        }

        $driver = Schema::connection($connection)->getConnection()->getDriverName();
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::connection($connection)->statement(
                'CREATE UNIQUE INDEX IF NOT EXISTS users_single_main_owner_idx ON users (is_main_owner) WHERE is_main_owner = true'
            );
        }
    }

    public function down(): void
    {
        $connection = (string) config('database.core_connection', config('database.default'));
        if (! Schema::connection($connection)->hasTable('users')) {
            return;
        }

        $driver = Schema::connection($connection)->getConnection()->getDriverName();
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::connection($connection)->statement('DROP INDEX IF EXISTS users_single_main_owner_idx');
        }
    }
};
