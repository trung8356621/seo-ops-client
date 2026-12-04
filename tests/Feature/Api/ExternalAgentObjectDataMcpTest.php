<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Api\ExternalAgent\ExternalAgentConnectionManager;
use App\Api\ExternalAgent\ExternalAgentScopeCatalog;
use App\Http\Middleware\EnsureApplicationInstalled;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Omnichannel\Addons\Content\Models\SeoArticle;
use Omnichannel\Addons\ContentProjects\Models\SeoProject;
use Omnichannel\Addons\ContentProjects\Models\SeoProjectTask;
use Tests\TestCase;

final class ExternalAgentObjectDataMcpTest extends TestCase
{
    private User $ownerA;

    private User $ownerB;

    private Site $siteA1;

    private Site $siteA2;

    private Site $siteB1;

    private SeoProject $projectA1;

    private SeoProject $projectA2;

    private SeoProject $projectB1;

    private SeoProjectTask $taskUngenerated;

    private SeoProjectTask $taskGenerated;

    private SeoProjectTask $taskProjectA2;

    private SeoProjectTask $taskOwnerB;

    private SeoArticle $articleGenerated;

    private SeoArticle $articleOwnerB;

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Feature\Api\Concerns\McpAssertions::register();

        $this->withoutMiddleware(EnsureApplicationInstalled::class);
        $this->bootSchemas();

        $this->ownerA = User::query()->create([
            'name' => 'Owner A',
            'email' => 'owner-a-obj-'.uniqid('', true).'@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);

        $this->ownerB = User::query()->create([
            'name' => 'Owner B',
            'email' => 'owner-b-obj-'.uniqid('', true).'@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);

        $this->siteA1 = Site::query()->forceCreate([
            'id' => 101,
            'user_id' => $this->ownerA->id,
            'domain' => 'site-a1.test',
            'status' => 'active',
            'ssl' => true,
        ]);

        $this->siteA2 = Site::query()->forceCreate([
            'id' => 102,
            'user_id' => $this->ownerA->id,
            'domain' => 'site-a2.test',
            'status' => 'active',
            'ssl' => true,
        ]);

        $this->siteB1 = Site::query()->forceCreate([
            'id' => 201,
            'user_id' => $this->ownerB->id,
            'domain' => 'site-b1.test',
            'status' => 'active',
            'ssl' => true,
        ]);

        $this->projectA1 = SeoProject::query()->create([
            'site_id' => $this->siteA1->id,
            'user_id' => $this->ownerA->id,
            'name' => 'Aug 2026 - Site A1',
            'month' => '2026-08-01',
            'kind' => SeoProject::KIND_MONTHLY,
            'status' => SeoProject::STATUS_PENDING,
        ]);

        $this->projectA2 = SeoProject::query()->create([
            'site_id' => $this->siteA2->id,
            'user_id' => $this->ownerA->id,
            'name' => 'Aug 2026 - Site A2',
            'month' => '2026-08-01',
            'kind' => SeoProject::KIND_MONTHLY,
            'status' => SeoProject::STATUS_PENDING,
        ]);

        $this->projectB1 = SeoProject::query()->create([
            'site_id' => $this->siteB1->id,
            'user_id' => $this->ownerB->id,
            'name' => 'Aug 2026 - Owner B',
            'month' => '2026-08-01',
            'kind' => SeoProject::KIND_MONTHLY,
            'status' => SeoProject::STATUS_PENDING,
        ]);

        $this->articleGenerated = SeoArticle::query()->create([
            'site_id' => $this->siteA1->id,
            'title' => 'Generated Post Title',
            'slug' => 'generated-post-title',
            'post_type' => 'post',
            'status' => 'draft',
            'language' => 'vi',
            'content' => '## Heading 2\nExisting generated content.',
            'last_ai_content_at' => '2026-08-15 10:00:00',
            'document_version' => 2,
        ]);

        $this->articleOwnerB = SeoArticle::query()->create([
            'site_id' => $this->siteB1->id,
            'title' => 'Owner B Secret Article',
            'slug' => 'owner-b-secret',
            'post_type' => 'post',
            'status' => 'draft',
            'language' => 'vi',
            'content' => 'Secret B content',
        ]);

        $this->taskUngenerated = SeoProjectTask::query()->create([
            'project_id' => $this->projectA1->id,
            'site_id' => $this->siteA1->id,
            'user_id' => $this->ownerA->id,
            'type' => SeoProjectTask::TYPE_CREATE,
            'post_type' => SeoProjectTask::POST_TYPE_POST,
            'keyword' => 'seo audit checklist',
            'title' => 'SEO Audit Checklist 2026',
            'secondary_description' => 'Complete checklist for technical SEO',
            'status' => SeoProjectTask::STATUS_PENDING,
        ]);

        $this->taskGenerated = SeoProjectTask::query()->create([
            'project_id' => $this->projectA1->id,
            'site_id' => $this->siteA1->id,
            'user_id' => $this->ownerA->id,
            'type' => SeoProjectTask::TYPE_CREATE,
            'post_type' => SeoProjectTask::POST_TYPE_PRODUCT,
            'keyword' => 'mechanical keyboard',
            'title' => 'Best Mechanical Keyboard',
            'loai_san_pham' => 'Gaming Keyboard',
            'article_id' => $this->articleGenerated->id,
            'status' => SeoProjectTask::STATUS_COMPLETED,
            'completed_at' => '2026-08-15 10:00:00',
        ]);

        $this->taskProjectA2 = SeoProjectTask::query()->create([
            'project_id' => $this->projectA2->id,
            'site_id' => $this->siteA2->id,
            'user_id' => $this->ownerA->id,
            'type' => SeoProjectTask::TYPE_CREATE,
            'post_type' => SeoProjectTask::POST_TYPE_POST,
            'keyword' => 'content marketing plan',
            'title' => 'Content Marketing Plan',
            'status' => SeoProjectTask::STATUS_PENDING,
        ]);

        $this->taskOwnerB = SeoProjectTask::query()->create([
            'project_id' => $this->projectB1->id,
            'site_id' => $this->siteB1->id,
            'user_id' => $this->ownerB->id,
            'type' => SeoProjectTask::TYPE_CREATE,
            'post_type' => SeoProjectTask::POST_TYPE_POST,
            'keyword' => 'owner b keyword',
            'title' => 'Owner B Title',
            'article_id' => $this->articleOwnerB->id,
            'status' => SeoProjectTask::STATUS_PENDING,
        ]);
    }

    public function test_object_info_aggregates_month_with_multiple_projects_without_bulk_context(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $conn = $manager->create('OwnerA Read', ExternalAgentScopeCatalog::readOnlyScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);

        $res = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'project.object_info',
                'arguments' => [
                    'object_type' => 'month',
                    'object_id' => '2026-08',
                ],
            ],
        ], ['Authorization' => 'Bearer '.$conn['raw_key']])->assertOk();

        $sc = $res->json('result.structuredContent');
        self::assertSame('month', $sc['object_type']);
        self::assertSame('2026-08', $sc['object_id']);
        self::assertSame(2, $sc['scope']['project_count']);
        self::assertSame(3, $sc['last_generation_info']['total_items']);
        self::assertSame(0, $sc['last_generation_info']['next_index']);
        self::assertNull($sc['last_generation_info']['last_processed_index']);
        self::assertSame(3, $sc['items']['total']);
        self::assertArrayNotHasKey('json_idea', $sc);
        self::assertArrayNotHasKey('variables', $sc);
    }

    public function test_object_item_returns_single_item_with_variables_and_handles_bounds_and_drift(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $conn = $manager->create('OwnerA Read', ExternalAgentScopeCatalog::readOnlyScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);
        $headers = ['Authorization' => 'Bearer '.$conn['raw_key']];

        // Index 0: ungenerated item
        $res0 = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'project.object_item',
                'arguments' => ['object_type' => 'month', 'object_id' => '2026-08', 'index' => 0],
            ],
        ], $headers)->assertOk();

        $sc0 = $res0->json('result.structuredContent');
        self::assertSame(0, $sc0['index']);
        self::assertSame($this->taskUngenerated->id, $sc0['identity']['task_id']);
        self::assertNull($sc0['identity']['article_id']);
        self::assertTrue($sc0['identity']['article_id_pending']);
        self::assertSame('seo audit checklist', $sc0['json_idea']['keyword']);
        // Per-step view is derived from the ACTIVE raw prompts (none bound in this fixture).
        foreach (['outline', 'vocabulary', 'paid_writing'] as $step) {
            self::assertSame(['placeholders', 'resolved', 'intermediate_required'], array_keys($sc0['variables'][$step]));
        }
        self::assertArrayHasKey('internal_vocabulary', $sc0);
        self::assertFalse($sc0['variables_status']['complete']);
        self::assertNotSame([], $sc0['variables_status']['handoff_errors']);
        self::assertArrayNotHasKey('raw_prompt', $sc0);
        self::assertNull($sc0['last_successful_generation']);

        $fp1 = $sc0['items_fingerprint'];

        // Last index (2): task in projectA2
        $res2 = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'project.object_item',
                'arguments' => ['object_type' => 'month', 'object_id' => '2026-08', 'index' => 2],
            ],
        ], $headers)->assertOk();
        self::assertSame($this->taskProjectA2->id, $res2->json('result.structuredContent.identity.task_id'));

        // Out of bounds (3) -> 404
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => [
                'name' => 'project.object_item',
                'arguments' => ['object_type' => 'month', 'object_id' => '2026-08', 'index' => 3],
            ],
        ], $headers)->assertMcpError(404);

        // Drift detection: adding a task changes items_fingerprint
        SeoProjectTask::query()->create([
            'project_id' => $this->projectA1->id,
            'site_id' => $this->siteA1->id,
            'user_id' => $this->ownerA->id,
            'type' => SeoProjectTask::TYPE_CREATE,
            'post_type' => SeoProjectTask::POST_TYPE_POST,
            'keyword' => 'new item added',
            'title' => 'New Item Added',
            'status' => SeoProjectTask::STATUS_PENDING,
        ]);

        $resDrift = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'tools/call',
            'params' => [
                'name' => 'project.object_info',
                'arguments' => ['object_type' => 'month', 'object_id' => '2026-08'],
            ],
        ], $headers)->assertOk();
        self::assertSame(4, $resDrift->json('result.structuredContent.items.total'));
        self::assertNotSame($fp1, $resDrift->json('result.structuredContent.last_generation_info.items_fingerprint'));
    }

    public function test_single_article_reads_exact_article_without_affecting_bulk_and_enforces_isolation(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $ownerAConn = $manager->create('OwnerA Read', ExternalAgentScopeCatalog::readOnlyScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);
        $site1Only = $manager->create('SiteA1 Only', ExternalAgentScopeCatalog::readOnlyScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id, (int) $this->siteA1->id);
        $noProjectRead = $manager->create('PromptOnly', [ExternalAgentScopeCatalog::SCOPE_PROMPT_READ], (int) $this->ownerA->id, (int) $this->ownerA->id);

        // Valid single article read
        $res = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => [
                'name' => 'article.single',
                'arguments' => ['article_id' => $this->articleGenerated->id],
            ],
        ], ['Authorization' => 'Bearer '.$ownerAConn['raw_key']]);
        if ($res->getStatusCode() !== 200) {
            self::fail('Unexpected status '.$res->getStatusCode().': '.$res->getContent());
        }
        $res->assertOk();

        $sc = $res->json('result.structuredContent');
        self::assertSame('single_article', $sc['mode']);
        self::assertFalse($sc['affects_bulk_checkpoint']);
        self::assertSame($this->articleGenerated->id, $sc['current_content']['article_id']);
        self::assertStringContainsString('Existing generated content', $sc['current_content']['content']);
        self::assertSame('article.last_ai_content_at', $sc['last_successful_generation']['source']);

        // Cross-tenant article denied (403)
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'tools/call',
            'params' => [
                'name' => 'article.single',
                'arguments' => ['article_id' => $this->articleOwnerB->id],
            ],
        ], ['Authorization' => 'Bearer '.$ownerAConn['raw_key']])->assertMcpError(403);

        // Cross-site project denied for site-bound connection (403)
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 12,
            'method' => 'tools/call',
            'params' => [
                'name' => 'project.object_info',
                'arguments' => ['object_type' => 'project', 'object_id' => (string) $this->projectA2->id],
            ],
        ], ['Authorization' => 'Bearer '.$site1Only['raw_key']])->assertMcpError(403);

        // Missing project:read scope denied (-32003 / 403)
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 13,
            'method' => 'tools/call',
            'params' => [
                'name' => 'project.object_info',
                'arguments' => ['object_type' => 'month', 'object_id' => '2026-08'],
            ],
        ], ['Authorization' => 'Bearer '.$noProjectRead['raw_key']])
            ->assertMcpError(403)
            ->assertJsonPath('error.code', -32003);

        // tools/list hides project.* and article.single when lacking project:read
        $listRes = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 14,
            'method' => 'tools/list',
        ], ['Authorization' => 'Bearer '.$noProjectRead['raw_key']])->assertOk();
        $toolNames = array_column($listRes->json('result.tools'), 'name');
        self::assertNotContains('project.object_info', $toolNames);
        self::assertNotContains('project.object_item', $toolNames);
        self::assertNotContains('article.single', $toolNames);
        self::assertContains('connection.ping', $toolNames);
    }

    private function bootSchemas(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->string('role')->default(User::ROLE_OWNER);
                $table->string('status')->default(User::STATUS_NORMAL);
                $table->unsignedBigInteger('parent_id')->nullable();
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

        Schema::dropIfExists('external_agent_connections');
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

        foreach (array_unique([(string) config('database.default'), 'mysql', 'omi_seo_ai']) as $conn) {
            Schema::connection($conn)->dropIfExists('seo_projects');
            Schema::connection($conn)->create('seo_projects', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('site_id');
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
                $table->string('title')->nullable();
                $table->string('slug')->nullable();
                $table->string('post_type')->nullable();
                $table->string('status')->default('draft');
                $table->string('review_status')->nullable();
                $table->string('language')->nullable();
                $table->longText('content')->nullable();
                $table->timestamp('last_ai_content_at')->nullable();
                $table->integer('document_version')->default(0);
                $table->softDeletes();
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('wordpress_article_links');
            Schema::connection($conn)->create('wordpress_article_links', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('article_id')->nullable();
                $table->unsignedBigInteger('wp_post_id')->nullable();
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
        }
    }
}
