<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Minimal Bulk Generate checkpoint table for External Agent MCP.
 * Scoped by (account_owner_id, site_scope_key, object_type, object_id) so
 * multiple External Agent connections with the same scope can resume seamlessly.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('external_agent_checkpoints')) {
            return;
        }

        Schema::create('external_agent_checkpoints', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_owner_id');
            $table->string('site_scope_key', 64)->default('all');
            $table->string('object_type', 32);
            $table->string('object_id', 64);
            $table->unsignedInteger('last_processed_index')->nullable();
            $table->unsignedInteger('next_index')->default(0);
            $table->unsignedInteger('total_items')->default(0);
            $table->string('items_fingerprint', 64)->nullable();
            $table->unsignedBigInteger('last_task_id')->nullable();
            $table->string('last_action', 32)->nullable();
            $table->unsignedBigInteger('updated_by_connection_id')->nullable();
            $table->timestamps();

            $table->unique(
                ['account_owner_id', 'site_scope_key', 'object_type', 'object_id'],
                'ext_agent_ckpt_scope_unique',
            );
            $table->index(['account_owner_id', 'object_type', 'object_id'], 'ext_agent_ckpt_obj_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_agent_checkpoints');
    }
};
