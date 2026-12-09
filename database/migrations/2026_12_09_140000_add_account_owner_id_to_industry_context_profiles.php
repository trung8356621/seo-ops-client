<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant isolation: Industry Context catalog is global only within an account owner.
 * Two owners may reuse the same industry key without sharing profiles/revisions.
 */
return new class extends Migration
{
    private function connectionName(): string
    {
        return (string) config('database.core_connection', 'mysql');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->connectionName());
        if (! $schema->hasTable('industry_context_profiles')) {
            return;
        }
        if (! $schema->hasColumn('industry_context_profiles', 'account_owner_id')) {
            $schema->table('industry_context_profiles', function (Blueprint $table): void {
                $table->unsignedBigInteger('account_owner_id')->nullable()->after('key');
                $table->index(['account_owner_id', 'key', 'type'], 'industry_context_profiles_owner_key_type_index');
                $table->index(['account_owner_id', 'key', 'type', 'is_active'], 'industry_context_profiles_owner_key_type_active_index');
            });
        }

        $this->backfillOwners();
    }

    private function backfillOwners(): void
    {
        $db = DB::connection($this->connectionName());
        if (! Schema::connection($this->connectionName())->hasTable('site_meta')
            || ! Schema::connection($this->connectionName())->hasTable('sites')) {
            return;
        }

        $keys = $db->table('industry_context_profiles')->distinct()->pluck('key');
        foreach ($keys as $key) {
            $key = (string) $key;
            $ownerIds = $db->table('site_meta')
                ->join('sites', 'sites.id', '=', 'site_meta.site_id')
                ->whereNull('sites.deleted_at')
                ->where('site_meta.meta_key', 'seo_industry_context_key')
                ->where('site_meta.meta_value', $key)
                ->distinct()
                ->orderBy('sites.user_id')
                ->pluck('sites.user_id')
                ->map(static fn ($id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->values();

            if ($ownerIds->isEmpty()) {
                continue;
            }

            // If a legacy key was already shared across owners, keep rows under the lowest owner id.
            // Other owners keep the meta binding but will see bound_missing_core until they create their own profile.
            $ownerId = (int) $ownerIds->first();
            $db->table('industry_context_profiles')->where('key', $key)->whereNull('account_owner_id')->update([
                'account_owner_id' => $ownerId,
            ]);
        }
    }

    public function down(): void
    {
        $schema = Schema::connection($this->connectionName());
        if (! $schema->hasTable('industry_context_profiles') || ! $schema->hasColumn('industry_context_profiles', 'account_owner_id')) {
            return;
        }
        $schema->table('industry_context_profiles', function (Blueprint $table): void {
            $table->dropIndex('industry_context_profiles_owner_key_type_index');
            $table->dropIndex('industry_context_profiles_owner_key_type_active_index');
            $table->dropColumn('account_owner_id');
        });
    }
};
