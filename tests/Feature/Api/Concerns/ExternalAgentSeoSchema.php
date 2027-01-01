<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Concerns;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Omnichannel\Addons\AiPrompt\Models\PromptResult;

/**
 * SEO / core schema used by the External Agent Result Write feature tests (copied from
 * ExternalAgentResultWriteMcpTest so new suites do not depend on that file's private helpers).
 */
trait ExternalAgentSeoSchema
{
    protected function createPromptResultsTable(): void
    {
        Schema::create('prompt_results', function (Blueprint $table): void {
            $table->id();
            // Mirrors production: prompt_id / user_id / site_id are NOT NULL without default (FK prompt_id -> prompts).
            $table->unsignedBigInteger('prompt_id');
            $table->unsignedBigInteger('prompt_version_id')->nullable();
            $table->string('canonical_prompt_key')->nullable();
            $table->string('stage')->nullable();
            $table->string('status')->default('completed');
            $table->json('input_snapshot')->nullable();
            $table->json('token_usage')->nullable();
            $table->longText('output_text')->nullable();
            $table->text('error_message')->nullable();
            $table->string('compiled_prompt_hash')->nullable();
            $table->unsignedBigInteger('content_project_id')->nullable();
            $table->unsignedBigInteger('project_item_id')->nullable();
            $table->unsignedBigInteger('run_id')->nullable();
            $table->string('node_id')->nullable();
            $table->integer('retry_attempt')->default(0);
            $table->string('correlation_id')->nullable();
            $table->string('failure_category')->nullable();
            $table->string('failure_code')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('site_id');
            $table->timestamps();
        });
    }

    /** Bound Paid Writing prompt (article.content.generate) = AI History parent, as in production (#5). */
    protected function seedWritingPromptBinding(int $promptId = 5): void
    {
        $conn = (new PromptResult)->getConnectionName();
        if (! Schema::connection($conn)->hasTable('prompts')) {
            Schema::connection($conn)->create('prompts', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('title')->nullable();
                $table->text('description')->nullable();
                $table->string('hook_key')->nullable();
                $table->string('hook_version')->nullable();
                $table->json('hook_settings')->nullable();
                $table->longText('markdown_content')->nullable();
                $table->json('variables')->nullable();
                $table->json('settings')->nullable();
                $table->string('tools')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_flow_prompt')->default(false);
                $table->unsignedBigInteger('user_id')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }
        \Illuminate\Support\Facades\DB::connection($conn)->table('prompts')->updateOrInsert(
            ['id' => 5],
            ['name' => 'Paid Writing', 'hook_key' => 'article.content.generate', 'markdown_content' => 'x'],
        );
        app(\Omnichannel\Addons\Seo\Services\SeoCreateArticleSettingsService::class)
            ->savePromptHookBindings(['article.content.generate' => $promptId]);
    }

    protected function bootSchemas(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->string('role')->default(User::ROLE_OWNER);
                $table->string('status')->default(User::STATUS_NORMAL);
                $table->boolean('is_system')->default(false);
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sites')) {
            Schema::create('sites', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('subscription_id')->nullable();
                $table->string('domain');
                $table->string('status')->default('active');
                $table->boolean('ssl')->default(true);
                $table->boolean('h1_is_anchor')->default(false);
                $table->softDeletes();
                $table->timestamps();
            });
        }

        foreach (['external_agent_connections', 'external_agent_checkpoints', 'prompt_results', 'prompt_result_routing_attempts', 'wp_options'] as $tbl) {
            Schema::dropIfExists($tbl);
        }

        Schema::create('wp_options', function (Blueprint $table): void {
            $table->id();
            $table->string('option_name')->unique();
            $table->longText('option_value')->nullable();
            $table->string('autoload')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('site_meta');
        Schema::create('site_meta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('site_id');
            $table->string('meta_key');
            $table->longText('meta_value')->nullable();
            $table->timestamps();
        });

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
        });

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
        });

        $this->createPromptResultsTable();

        foreach (array_unique([(string) config('database.default'), 'mysql', 'omi_seo_ai']) as $conn) {
            Schema::connection($conn)->dropIfExists('seo_projects');
            Schema::connection($conn)->create('seo_projects', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('site_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('name');
                $table->date('month')->nullable();
                $table->string('kind')->default('monthly');
                $table->string('status')->default('pending');
                $table->timestamp('archived_at')->nullable();
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('seo_project_tasks');
            Schema::connection($conn)->create('seo_project_tasks', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('project_id');
                $table->unsignedBigInteger('site_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('article_id')->nullable();
                $table->string('type')->default('create');
                $table->string('post_type')->default('post');
                $table->string('keyword')->nullable();
                $table->string('title')->nullable();
                $table->text('secondary_description')->nullable();
                $table->text('description')->nullable();
                $table->string('loai_san_pham')->nullable();
                $table->text('source_content')->nullable();
                $table->string('rewrite_mode')->nullable();
                $table->date('target_date')->nullable();
                $table->string('status')->default('pending');
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('archived_at')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('articles');
            Schema::connection($conn)->create('articles', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('site_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->string('title')->nullable();
                $table->string('slug')->nullable();
                $table->string('post_type')->nullable();
                $table->string('status')->default('draft');
                $table->string('review_status')->nullable();
                $table->string('language')->nullable();
                $table->longText('body')->nullable();
                $table->longText('content')->nullable();
                $table->string('editor_document_status')->nullable();
                $table->json('editor_document')->nullable();
                $table->unsignedInteger('editor_document_schema_version')->nullable();
                $table->string('editor_document_hash', 64)->nullable();
                $table->timestamp('editor_document_updated_at')->nullable();
                $table->timestamp('last_ai_content_at')->nullable();
                $table->timestamp('last_manual_saved_at')->nullable();
                $table->integer('document_version')->default(0);
                $table->softDeletes();
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('article_meta');
            Schema::connection($conn)->create('article_meta', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('article_id');
                $table->string('meta_key');
                $table->longText('meta_value')->nullable();
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('seo_article_revisions');
            Schema::connection($conn)->create('seo_article_revisions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('article_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('title', 500)->nullable();
                $table->longText('content')->nullable();
                $table->json('seo_meta')->nullable();
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('wordpress_article_links');
            Schema::connection($conn)->create('wordpress_article_links', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('article_id')->nullable();
                $table->unsignedBigInteger('wp_post_id')->nullable();
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('seo_faqs');
            Schema::connection($conn)->create('seo_faqs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('article_id');
                $table->text('question')->nullable();
                $table->text('answer')->nullable();
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('keywords');
            Schema::connection($conn)->create('keywords', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('site_id')->nullable();
                $table->string('phrase')->nullable();
                $table->string('type')->nullable();
                $table->string('keyword')->nullable();
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('article_keyword');
            Schema::connection($conn)->create('article_keyword', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('article_id');
                $table->unsignedBigInteger('keyword_id');
                $table->string('role')->nullable();
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('keyword_meta');
            Schema::connection($conn)->create('keyword_meta', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('keyword_id');
                $table->string('meta_key');
                $table->longText('meta_value')->nullable();
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('seo_link_maps');
            Schema::connection($conn)->create('seo_link_maps', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('keyword_id')->nullable();
                $table->unsignedBigInteger('source_article_id')->nullable();
                $table->timestamps();
            });

            // Article ↔ AI History links + Content Project runs (Editor AI History / badge sources).
            Schema::connection($conn)->dropIfExists('seo_prompt_result_links');
            Schema::connection($conn)->create('seo_prompt_result_links', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('prompt_result_id');
                $table->unsignedBigInteger('article_id')->nullable();
                $table->unsignedBigInteger('project_run_id')->nullable();
                $table->unsignedBigInteger('project_task_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('source', 60)->default('unknown');
                $table->string('workflow_node_id', 120)->nullable();
                $table->string('workflow_step_title')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();
                $table->unique(['prompt_result_id', 'source', 'project_run_id', 'project_task_id', 'workflow_node_id'], 'seo_prompt_result_links_unique');
            });
            Schema::connection($conn)->dropIfExists('seo_project_runs');
            Schema::connection($conn)->create('seo_project_runs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('project_id')->nullable();
                $table->string('mode')->nullable();
                $table->string('status')->nullable();
                $table->json('items')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamps();
            });
            Schema::connection($conn)->dropIfExists('seo_project_run_items');
            Schema::connection($conn)->create('seo_project_run_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('run_id')->nullable();
                $table->unsignedBigInteger('task_id')->nullable();
                $table->unsignedBigInteger('article_id')->nullable();
                $table->json('input')->nullable();
                $table->json('output')->nullable();
                $table->timestamps();
            });
        }
    }
}
