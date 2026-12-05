<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Core-owned inbound External Agent MCP connections.
 * Independent of api_connections (outbound AI/SEO providers) and services.service_key (OPS server key).
 * Raw API keys are never persisted — only key_prefix + key_hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('external_agent_connections')) {
            return;
        }

        Schema::create('external_agent_connections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('account_owner_id')->nullable();
            $table->unsignedBigInteger('site_id')->nullable();
            $table->string('name', 120);
            $table->string('key_prefix', 64)->nullable();
            $table->string('key_hash', 128)->nullable();
            $table->json('scopes')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamp('key_revoked_at')->nullable();
            $table->timestamp('last_connected_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('account_owner_id');
            $table->index('site_id');
            $table->index('key_prefix');
            $table->index('status');
            $table->index('key_revoked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_agent_connections');
    }
};
