<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = (string) config('database.core_connection', config('database.default'));
        if (! Schema::connection($connection)->hasTable('users')) {
            return;
        }

        if (! Schema::connection($connection)->hasColumn('users', 'is_main_owner')) {
            Schema::connection($connection)->table('users', function (Blueprint $table): void {
                $table->boolean('is_main_owner')->default(false)->after('role');
            });
        }
    }

    public function down(): void
    {
        $connection = (string) config('database.core_connection', config('database.default'));
        if (! Schema::connection($connection)->hasTable('users')) {
            return;
        }

        if (Schema::connection($connection)->hasColumn('users', 'is_main_owner')) {
            Schema::connection($connection)->table('users', function (Blueprint $table): void {
                $table->dropColumn('is_main_owner');
            });
        }
    }
};
