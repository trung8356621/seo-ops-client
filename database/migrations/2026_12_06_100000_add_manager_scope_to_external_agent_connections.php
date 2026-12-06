<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Native Manager Platform: connection audience + generic resource scope mode.
 * Existing rows keep audience=external and site_mode=include, so no existing key is widened.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('external_agent_connections')) {
            return;
        }

        Schema::table('external_agent_connections', function (Blueprint $table): void {
            if (! Schema::hasColumn('external_agent_connections', 'audience')) {
                $table->string('audience', 32)->default('external')->after('site_id');
            }
            if (! Schema::hasColumn('external_agent_connections', 'site_mode')) {
                $table->string('site_mode', 16)->default('include')->after('audience');
            }
            if (! Schema::hasColumn('external_agent_connections', 'excluded_site_ids')) {
                $table->json('excluded_site_ids')->nullable()->after('site_mode');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('external_agent_connections')) {
            return;
        }

        Schema::table('external_agent_connections', function (Blueprint $table): void {
            foreach (['excluded_site_ids', 'site_mode', 'audience'] as $column) {
                if (Schema::hasColumn('external_agent_connections', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
