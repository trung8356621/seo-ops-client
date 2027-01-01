<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Runs of the Native Desktop Agent and what they proposed (AG-02 P17). Core connection, next to external_agent_connections.
 * The names agent_runs / agent_run_* belong to the addon agent-runtime. Only adds tables.
 * What a person typed and what a model answered is never stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('external_agent_runs')) {
            Schema::create('external_agent_runs', function (Blueprint $t): void {
                $t->id();
                $t->string('run_ref', 40)->unique();
                $t->unsignedBigInteger('connection_id');
                $t->unsignedBigInteger('account_owner_id')->index();
                $t->unsignedBigInteger('actor_user_id');
                $t->string('client_run_id', 90);
                $t->unsignedBigInteger('parent_run_id')->nullable()->index();
                $t->json('site_ids');
                $t->json('constraints');
                $t->smallInteger('level')->default(0);
                $t->string('token_prefix', 20)->nullable()->unique();
                $t->string('token_hash', 128)->nullable();
                $t->string('status', 20)->default('open');
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('closed_at')->nullable();
                $t->timestamp('last_used_at')->nullable();
                $t->timestamps();
                $t->unique(['connection_id', 'client_run_id'], 'ext_agent_runs_client_unique');
                $t->index(['status', 'updated_at'], 'ext_agent_runs_keep_idx');
            });
        }
        if (! Schema::hasTable('external_agent_run_actions')) {
            Schema::create('external_agent_run_actions', function (Blueprint $t): void {
                $t->id();
                $t->string('action_ref', 40)->unique();
                $t->unsignedBigInteger('run_id');
                $t->string('idempotency_key', 120);
                $t->string('workflow', 48);
                $t->string('action', 48);
                $t->json('input');
                // Of what the Agent sent: the same key with other content is a mistake, not a repetition.
                $t->string('input_hash', 64);
                $t->json('site_ids');
                $t->json('effects');
                $t->json('constraints');
                $t->json('preview');
                $t->string('preview_hash', 64);
                $t->string('action_hash', 64);
                $t->string('status', 20)->default('proposed');
                // The proposal this one replaces (another choice of the Manager), and the finished action it takes back.
                $t->unsignedBigInteger('supersedes_id')->nullable()->index();
                $t->unsignedBigInteger('undo_of_id')->nullable()->index();
                $t->timestamp('expires_at')->nullable();
                $t->unsignedBigInteger('confirmed_by')->nullable();
                $t->timestamp('confirmed_at')->nullable();
                $t->timestamp('finished_at')->nullable();
                $t->json('result')->nullable();
                $t->string('error_code', 60)->nullable();
                $t->timestamps();
                $t->unique(['run_id', 'idempotency_key'], 'ext_agent_run_actions_once');
                $t->index(['run_id', 'status'], 'ext_agent_run_actions_state_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('external_agent_run_actions');
        Schema::dropIfExists('external_agent_runs');
    }
};
