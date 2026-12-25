<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Api\ExternalAgent\ExternalAgentConnectionManager;
use App\Api\ExternalAgent\ExternalAgentScopeCatalog;
use App\Http\Middleware\EnsureApplicationInstalled;
use App\Models\ExternalAgentCheckpoint;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Omnichannel\Addons\AiPrompt\Models\PromptResult;
use Omnichannel\Addons\AiPrompt\Services\PromptTestPublishService;
use Omnichannel\Addons\AiPrompt\Models\SeoPromptResultLink;
use Omnichannel\Addons\AiPrompt\Services\ArticlePromptRunHistoryService;
use Omnichannel\Addons\AiPrompt\Services\PromptResultLinkService;
use Omnichannel\Addons\Content\Services\ArticleEditor\Document\ArticleEditorDocumentException;
use Omnichannel\Addons\Content\Services\ArticleEditor\Document\ArticleEditorDocumentSchema;
use Omnichannel\Addons\Content\Services\ArticleEditor\Document\ArticleEditorDocumentWriter;
use Omnichannel\Addons\Content\Support\ArticleContentGenerationBadge;
use Omnichannel\Addons\Content\Support\ArticleEditorDocumentErrorCode;
use Omnichannel\Addons\Content\Models\SeoArticle;
use Omnichannel\Addons\ContentProjects\Models\SeoProject;
use Omnichannel\Addons\ContentProjects\Models\SeoProjectTask;
use Omnichannel\Addons\ContentProjects\Services\ExternalAgent\ExternalAgentResultWriteService;
use Tests\TestCase;

final class ExternalAgentResultWriteMcpTest extends TestCase
{
    private const WRITING_PROMPT_ID = 5;

    private User $ownerA;

    private User $ownerB;

    private Site $siteA1;

    private Site $siteB1;

    private SeoProject $projectA;

    private SeoProjectTask $taskNew;

    private SeoProjectTask $taskSkip;

    private SeoArticle $existingArticle;

    private SeoArticle $ownerBArticle;

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Feature\Api\Concerns\McpAssertions::register();

        $this->withoutMiddleware(EnsureApplicationInstalled::class);
        $this->bootSchemas();
        $this->bootRevisionTable();

        $this->app->bind(
            \Omnichannel\Addons\Agent\Automation\Contracts\ActionExecutionLoggerContract::class,
            \Omnichannel\Addons\Agent\Automation\Runtime\ActionExecutionLogger::class,
        );
        $this->app->bind(
            \Omnichannel\Addons\Agent\Automation\Contracts\AutomationEventDispatcher::class,
            \Omnichannel\Addons\Agent\Automation\Events\LoggingAutomationEventDispatcher::class,
        );

        $publishService = app(PromptTestPublishService::class);
        $publishService->interceptBodyWriteForTests(
            static function (array $input, array $state, callable $legacyWrite): array {
                return $legacyWrite();
            }
        );
        $publishService->interceptSeoMetaWriteForTests(
            static function (array $input, array $state, callable $legacyWrite): array {
                return $legacyWrite();
            }
        );
        $this->app->instance(PromptTestPublishService::class, $publishService);
        $this->seedWritingPromptBinding();

        $this->ownerA = User::query()->create([
            'name' => 'Owner A',
            'email' => 'owner-a-rw-'.uniqid('', true).'@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);

        $this->ownerB = User::query()->create([
            'name' => 'Owner B',
            'email' => 'owner-b-rw-'.uniqid('', true).'@example.test',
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

        $this->siteB1 = Site::query()->forceCreate([
            'id' => 201,
            'user_id' => $this->ownerB->id,
            'domain' => 'site-b1.test',
            'status' => 'active',
            'ssl' => true,
        ]);

        $this->projectA = SeoProject::query()->create([
            'site_id' => $this->siteA1->id,
            'user_id' => $this->ownerA->id,
            'name' => 'Aug 2026 - Site A1',
            'month' => '2026-08-01',
            'kind' => SeoProject::KIND_MONTHLY,
            'status' => SeoProject::STATUS_PENDING,
        ]);

        $this->taskNew = SeoProjectTask::query()->create([
            'project_id' => $this->projectA->id,
            'site_id' => $this->siteA1->id,
            'user_id' => $this->ownerA->id,
            'type' => SeoProjectTask::TYPE_CREATE,
            'post_type' => SeoProjectTask::POST_TYPE_POST,
            'keyword' => 'seo audit 2026',
            'title' => 'SEO Audit Guide 2026',
            'status' => SeoProjectTask::STATUS_PENDING,
        ]);

        $this->taskSkip = SeoProjectTask::query()->create([
            'project_id' => $this->projectA->id,
            'site_id' => $this->siteA1->id,
            'user_id' => $this->ownerA->id,
            'type' => SeoProjectTask::TYPE_CREATE,
            'post_type' => SeoProjectTask::POST_TYPE_POST,
            'keyword' => 'skipped keyword',
            'title' => 'Skipped Title',
            'status' => SeoProjectTask::STATUS_PENDING,
        ]);

        $this->existingArticle = SeoArticle::query()->create([
            'site_id' => $this->siteA1->id,
            'title' => 'Original Title',
            'slug' => 'original-title',
            'post_type' => 'post',
            'status' => 'draft',
            'language' => 'vi',
            'body' => '<p>Original body content preserved on failure.</p>',
            'document_version' => 1,
        ]);

        $this->ownerBArticle = SeoArticle::query()->create([
            'site_id' => $this->siteB1->id,
            'title' => 'Owner B Article',
            'slug' => 'owner-b-article',
            'post_type' => 'post',
            'status' => 'draft',
            'language' => 'vi',
            'body' => '<p>Owner B content</p>',
            'document_version' => 1,
        ]);
    }

    public function test_new_product_stays_a_product_and_belongs_to_the_staff_member_not_the_connection(): void
    {
        $staff = User::query()->create(['name' => 'Staff', 'email' => 'staff-'.uniqid('', true).'@example.test', 'password' => Hash::make('password'), 'role' => 'staff', 'status' => User::STATUS_NORMAL]);
        $this->projectA->update(['user_id' => $staff->id]);
        $this->taskNew->update(['post_type' => SeoProjectTask::POST_TYPE_PRODUCT]);
        $agent = app(ExternalAgentConnectionManager::class)->create('Agent', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);
        $call = fn (string $tool, array $args) => $this->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]], ['Authorization' => 'Bearer '.$agent['raw_key']])->assertOk();
        $fingerprint = $call('project.object_info', ['object_type' => 'month', 'object_id' => '2026-08'])->json('result.structuredContent.last_generation_info.items_fingerprint');

        $call('article.result_write', [
            'request_id' => 'req-product-1',
            'result_target' => ['task_id' => $this->taskNew->id, 'project_id' => $this->projectA->id, 'site_id' => $this->siteA1->id, 'article_id' => null],
            'outline' => "## Section One\nGợi ý triển khai: chi tiết.", 'vocabulary' => "### Synonyms\n- seo\n- audit",
            'article_body' => $this->sampleArticleMarkdown(1100), 'prompt_bundle_sha256' => 'bundle-hash-v1',
            'bulk' => ['object_type' => 'month', 'object_id' => '2026-08', 'index' => 0, 'items_fingerprint' => $fingerprint],
        ]);

        $article = SeoArticle::query()->findOrFail($this->taskNew->fresh()->article_id);
        self::assertNotSame('', trim((string) $article->body));
        self::assertSame((int) $staff->id, (int) $article->user_id);
        self::assertSame(['product', 'product'], [$article->articleMetas()->where('meta_key', 'content_type')->value('meta_value'), $article->articleMetas()->where('meta_key', 'wp_post_type')->value('meta_value')]);
        // A content update that names no type keeps the type of the page (production has no articles.type column).
        $action = app(\Omnichannel\Addons\Agent\Automation\Actions\Article\UpdateArticleContentAction::class);
        self::assertSame('product', (new \ReflectionMethod($action, 'buildEditorBundle'))->invoke($action, $article, 'T', null, [])['publish_box']['post_type']);
    }

    public function test_new_article_bulk_write_idempotency_checkpoint_and_index_stability(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $agent1 = $manager->create('Agent 1', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);
        $agent2 = $manager->create('Agent 2', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);

        // Read object_info before generation
        $info1 = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'project.object_info', 'arguments' => ['object_type' => 'month', 'object_id' => '2026-08']],
        ], ['Authorization' => 'Bearer '.$agent1['raw_key']])->assertOk();

        $fpBefore = $info1->json('result.structuredContent.last_generation_info.items_fingerprint');
        self::assertSame(0, $info1->json('result.structuredContent.last_generation_info.next_index'));

        // Skipping ahead of checkpoint (index 1 while next_index=0) is rejected with 409
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 100,
            'method' => 'tools/call',
            'params' => [
                'name' => 'project.item_skip',
                'arguments' => [
                    'object_type' => 'month',
                    'object_id' => '2026-08',
                    'index' => 1,
                    'task_id' => $this->taskSkip->id,
                    'items_fingerprint' => $fpBefore,
                ],
            ],
        ], ['Authorization' => 'Bearer '.$agent1['raw_key']])->assertMcpError(409);
        self::assertSame(0, ExternalAgentCheckpoint::query()->count());

        $longMarkdown = $this->sampleArticleMarkdown(1100);
        $outline = "## Section One\nGợi ý triển khai: chi tiết.\n\n## Section Two\nGợi ý triển khai: chi tiết.";
        $vocab = "### Synonyms\n- seo\n- audit\n- checklist\n- technical\n- guide";

        // Write new article for taskNew (index 0)
        $writeRes = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'article.result_write',
                'arguments' => [
                    'request_id' => 'req-new-001',
                    'result_target' => [
                        'task_id' => $this->taskNew->id,
                        'project_id' => $this->projectA->id,
                        'site_id' => $this->siteA1->id,
                        'article_id' => null,
                    ],
                    'outline' => $outline,
                    'vocabulary' => $vocab,
                    'article_body' => $longMarkdown,
                    'prompt_bundle_sha256' => 'bundle-hash-v1',
                    'bulk' => [
                        'object_type' => 'month',
                        'object_id' => '2026-08',
                        'index' => 0,
                        'items_fingerprint' => $fpBefore,
                    ],
                ],
            ],
        ], ['Authorization' => 'Bearer '.$agent1['raw_key']]);
        if ($writeRes->getStatusCode() !== 200) {
            self::fail('Unexpected status '.$writeRes->getStatusCode().': '.$writeRes->getContent());
        }
        $writeRes->assertOk();

        $sc = $writeRes->json('result.structuredContent');
        self::assertSame('saved', $sc['status']);
        self::assertTrue($sc['is_new_article']);
        self::assertGreaterThan(0, $sc['article_id']);
        self::assertGreaterThanOrEqual(1, $sc['document_version']);
        self::assertSame(0, $sc['checkpoint']['last_processed_index']);
        self::assertSame(1, $sc['checkpoint']['next_index']);

        // Task is linked & completed, yet remains in planned() so index & fingerprint stay stable!
        $freshTask = $this->taskNew->fresh();
        self::assertSame($sc['article_id'], (int) $freshTask->article_id);
        self::assertSame(SeoProjectTask::STATUS_COMPLETED, $freshTask->status);

        // object_item now exposes document_version so a later Bulk update can send expected_document_version
        $item0 = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => 21, 'method' => 'tools/call',
            'params' => ['name' => 'project.object_item', 'arguments' => ['object_type' => 'month', 'object_id' => '2026-08', 'index' => 0]],
        ], ['Authorization' => 'Bearer '.$agent1['raw_key']])->assertOk();
        self::assertSame($sc['document_version'], $item0->json('result.structuredContent.result_target.document_version'));
        self::assertSame($fpBefore, $item0->json('result.structuredContent.items_fingerprint'));

        // AI History recorded with External Agent identity & null token_usage
        $history = PromptResult::query()->find($sc['ai_history_id']);
        self::assertInstanceOf(PromptResult::class, $history);
        self::assertSame('external_agent', $history->input_snapshot['source']);
        self::assertSame($agent1['connection']->id, $history->input_snapshot['external_agent_connection_id']);
        self::assertNull($history->token_usage);

        // Retry with same request_id -> already_saved, no duplicate Article or PromptResult
        $retryRes = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'article.result_write',
                'arguments' => [
                    'request_id' => 'req-new-001',
                    'result_target' => ['task_id' => $this->taskNew->id, 'article_id' => null],
                    'outline' => $outline,
                    'vocabulary' => $vocab,
                    'article_body' => $longMarkdown,
                    'bulk' => ['object_type' => 'month', 'object_id' => '2026-08', 'index' => 0, 'items_fingerprint' => $fpBefore],
                ],
            ],
        ], ['Authorization' => 'Bearer '.$agent1['raw_key']])->assertOk();
        self::assertSame('already_saved', $retryRes->json('result.structuredContent.status'));
        self::assertSame(1, PromptResult::query()->where('correlation_id', 'req-new-001')->count());

        // Agent 2 with same scope reads object_info -> sees next_index=1 and unchanged items_fingerprint!
        $info2 = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => ['name' => 'project.object_info', 'arguments' => ['object_type' => 'month', 'object_id' => '2026-08']],
        ], ['Authorization' => 'Bearer '.$agent2['raw_key']])->assertOk();
        self::assertSame(1, $info2->json('result.structuredContent.last_generation_info.next_index'));
        self::assertSame($fpBefore, $info2->json('result.structuredContent.last_generation_info.items_fingerprint'));

        // Agent 2 skips index 1 (taskSkip) -> checkpoint advances to 2, no Article created
        $articleCountBeforeSkip = SeoArticle::query()->count();
        $skipRes = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'tools/call',
            'params' => [
                'name' => 'project.item_skip',
                'arguments' => [
                    'object_type' => 'month',
                    'object_id' => '2026-08',
                    'index' => 1,
                    'task_id' => $this->taskSkip->id,
                    'items_fingerprint' => $fpBefore,
                    'reason' => 'agent_timeout',
                ],
            ],
        ], ['Authorization' => 'Bearer '.$agent2['raw_key']])->assertOk();
        self::assertSame('skipped', $skipRes->json('result.structuredContent.status'));
        self::assertSame(2, $skipRes->json('result.structuredContent.checkpoint.next_index'));
        self::assertSame($articleCountBeforeSkip, SeoArticle::query()->count());

        // Fingerprint mismatch when list actually changes -> 409 conflict
        SeoProjectTask::query()->create([
            'project_id' => $this->projectA->id,
            'site_id' => $this->siteA1->id,
            'user_id' => $this->ownerA->id,
            'type' => SeoProjectTask::TYPE_CREATE,
            'post_type' => SeoProjectTask::POST_TYPE_POST,
            'keyword' => 'drift item',
            'title' => 'Drift Item',
            'status' => SeoProjectTask::STATUS_PENDING,
        ]);
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 6,
            'method' => 'tools/call',
            'params' => [
                'name' => 'project.item_skip',
                'arguments' => [
                    'object_type' => 'month',
                    'object_id' => '2026-08',
                    'index' => 1,
                    'task_id' => $this->taskSkip->id,
                    'items_fingerprint' => $fpBefore,
                ],
            ],
        ], ['Authorization' => 'Bearer '.$agent2['raw_key']])->assertMcpError(409);
    }

    public function test_regenerate_validation_failure_conflict_single_mode_and_permissions(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $writer = $manager->create('Writer', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);
        $readOnly = $manager->create('ReadOnly', ExternalAgentScopeCatalog::readOnlyScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);

        $outline = "## Section One\nGợi ý triển khai.";
        $vocab = "### Synonyms\n- a\n- b\n- c\n- d\n- e";

        // 1. Read-only connection cannot write or skip
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => [
                'name' => 'article.result_write',
                'arguments' => [
                    'request_id' => 'req-ro-1',
                    'result_target' => ['article_id' => $this->existingArticle->id],
                    'outline' => $outline,
                    'vocabulary' => $vocab,
                    'article_body' => $this->sampleArticleMarkdown(1100),
                ],
            ],
        ], ['Authorization' => 'Bearer '.$readOnly['raw_key']])->assertMcpError(403);

        // 2. Validation failure (too short) preserves old content
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'tools/call',
            'params' => [
                'name' => 'article.result_write',
                'arguments' => [
                    'request_id' => 'req-short-1',
                    'result_target' => ['article_id' => $this->existingArticle->id],
                    'outline' => $outline,
                    'vocabulary' => $vocab,
                    'article_body' => 'Too short body.',
                ],
            ],
        ], ['Authorization' => 'Bearer '.$writer['raw_key']])->assertMcpError(422);
        self::assertSame('<p>Original body content preserved on failure.</p>', $this->existingArticle->fresh()->body);

        // 3. Document version conflict (409) preserves old content
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 12,
            'method' => 'tools/call',
            'params' => [
                'name' => 'article.result_write',
                'arguments' => [
                    'request_id' => 'req-conflict-1',
                    'result_target' => ['article_id' => $this->existingArticle->id],
                    'outline' => $outline,
                    'vocabulary' => $vocab,
                    'article_body' => $this->sampleArticleMarkdown(1100),
                    'expected_document_version' => 99,
                ],
            ],
        ], ['Authorization' => 'Bearer '.$writer['raw_key']])->assertMcpError(409);
        self::assertSame('<p>Original body content preserved on failure.</p>', $this->existingArticle->fresh()->body);

        // 4. Valid single regenerate succeeds, increments version, and does NOT touch bulk checkpoint
        $regen1 = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 13,
            'method' => 'tools/call',
            'params' => [
                'name' => 'article.result_write',
                'arguments' => [
                    'request_id' => 'req-regen-1',
                    'result_target' => ['article_id' => $this->existingArticle->id],
                    'outline' => $outline,
                    'vocabulary' => $vocab,
                    'article_body' => $this->sampleArticleMarkdown(1100),
                    'expected_document_version' => 1,
                ],
            ],
        ], ['Authorization' => 'Bearer '.$writer['raw_key']])->assertOk();
        self::assertSame(2, $regen1->json('result.structuredContent.document_version'));
        self::assertNull($regen1->json('result.structuredContent.checkpoint'));
        self::assertSame(0, ExternalAgentCheckpoint::query()->count());

        // 5. Second regenerate with new request_id is allowed (no limit on regenerations)
        $regen2 = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 14,
            'method' => 'tools/call',
            'params' => [
                'name' => 'article.result_write',
                'arguments' => [
                    'request_id' => 'req-regen-2',
                    'result_target' => ['article_id' => $this->existingArticle->id],
                    'outline' => $outline,
                    'vocabulary' => $vocab,
                    'article_body' => $this->sampleArticleMarkdown(1100),
                    'expected_document_version' => 2,
                ],
            ],
        ], ['Authorization' => 'Bearer '.$writer['raw_key']])->assertOk();
        self::assertSame(3, $regen2->json('result.structuredContent.document_version'));

        // 6. Cross-tenant article denied (403)
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 15,
            'method' => 'tools/call',
            'params' => [
                'name' => 'article.result_write',
                'arguments' => [
                    'request_id' => 'req-cross-tenant',
                    'result_target' => ['article_id' => $this->ownerBArticle->id],
                    'outline' => $outline,
                    'vocabulary' => $vocab,
                    'article_body' => $this->sampleArticleMarkdown(1100),
                ],
            ],
        ], ['Authorization' => 'Bearer '.$writer['raw_key']])->assertMcpError(403);
    }

    public function test_failed_persist_leaves_no_orphan_and_retry_after_missing_checkpoint_is_safe(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $agent = $manager->create('Agent', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);
        $auth = ['Authorization' => 'Bearer '.$agent['raw_key']];
        $outline = "## Section One\nGợi ý triển khai.";
        $vocab = "### Synonyms\n- a\n- b\n- c\n- d\n- e";
        $body = $this->sampleArticleMarkdown(1100);
        $call = fn (array $args, int $id) => $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call',
            'params' => ['name' => 'article.result_write', 'arguments' => $args],
        ], $auth);
        $bulk = ['object_type' => 'month', 'object_id' => '2026-08', 'index' => 0];
        $writeArgs = [
            'request_id' => 'req-safe-1',
            'result_target' => ['task_id' => $this->taskNew->id],
            'outline' => $outline, 'vocabulary' => $vocab, 'article_body' => $body,
            'bulk' => $bulk,
        ];

        // 1. Guarded body write fails (no write → hash mismatch): new Article is discarded, nothing else changes.
        $articlesBefore = SeoArticle::withTrashed()->count();
        app(PromptTestPublishService::class)->interceptBodyWriteForTests(
            static fn (array $input, array $state, callable $legacyWrite): array => []
        );
        $call($writeArgs, 30)->assertMcpError(422);
        self::assertSame($articlesBefore, SeoArticle::withTrashed()->count());
        self::assertNull($this->taskNew->fresh()->article_id);
        self::assertSame(SeoProjectTask::STATUS_PENDING, $this->taskNew->fresh()->status);
        self::assertSame(0, PromptResult::query()->count());
        self::assertSame(0, ExternalAgentCheckpoint::query()->count());

        // 2. Same request_id succeeds once the pipeline works (failed attempts leave no receipt).
        app(PromptTestPublishService::class)->interceptBodyWriteForTests(
            static fn (array $input, array $state, callable $legacyWrite): array => $legacyWrite()
        );
        $ok = $call($writeArgs, 31)->assertOk();
        $articleId = (int) $ok->json('result.structuredContent.article_id');
        self::assertSame(1, $ok->json('result.structuredContent.checkpoint.next_index'));
        $history = PromptResult::query()->findOrFail($ok->json('result.structuredContent.ai_history_id'));
        self::assertSame('bulk', $history->input_snapshot['mode']);
        self::assertSame(0, $history->input_snapshot['bulk_object']['index']);

        // 3. Article saved but checkpoint lost (Core DB write failed): retry re-advances without duplicates.
        ExternalAgentCheckpoint::query()->delete();
        $retry = $call($writeArgs, 32)->assertOk();
        self::assertSame('already_saved', $retry->json('result.structuredContent.status'));
        self::assertSame($articleId, (int) $retry->json('result.structuredContent.article_id'));
        self::assertSame(1, $retry->json('result.structuredContent.checkpoint.next_index'));
        self::assertSame($articlesBefore + 1, SeoArticle::withTrashed()->count());
        self::assertSame(1, PromptResult::query()->count());

        // 4. Reusing a request_id for a different target is rejected.
        $call(array_merge($writeArgs, ['result_target' => ['article_id' => $this->existingArticle->id], 'bulk' => null]), 33)
            ->assertMcpError(409);
        self::assertSame('<p>Original body content preserved on failure.</p>', $this->existingArticle->fresh()->body);

        // 5. Regenerate the Bulk-created Article via Single mode (new request_id): checkpoint untouched.
        $regen = $call([
            'request_id' => 'req-safe-regen',
            'result_target' => ['article_id' => $articleId],
            'outline' => $outline, 'vocabulary' => $vocab, 'article_body' => $body,
        ], 34)->assertOk();
        self::assertFalse($regen->json('result.structuredContent.is_new_article'));
        self::assertNull($regen->json('result.structuredContent.checkpoint'));
        self::assertSame(1, (int) ExternalAgentCheckpoint::query()->value('next_index'));
        self::assertSame($articlesBefore + 1, SeoArticle::withTrashed()->count());

        // 6. Skip of index 1 creates no AI History.
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => 35, 'method' => 'tools/call',
            'params' => ['name' => 'project.item_skip', 'arguments' => [
                'object_type' => 'month', 'object_id' => '2026-08', 'index' => 1, 'task_id' => $this->taskSkip->id,
            ]],
        ], $auth)->assertOk();
        self::assertSame(2, PromptResult::query()->count());
        self::assertNull($this->taskSkip->fresh()->article_id);
    }

    public function test_concurrent_write_for_same_new_task_creates_only_one_article(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $agent = $manager->create('Agent', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);

        // Simulate a concurrent agent winning the race: right after OUR Article row is created,
        // another write attaches its Article to the Task.
        $winnerId = (int) $this->existingArticle->id;
        $taskId = (int) $this->taskNew->id;
        SeoArticle::created(static function (SeoArticle $a) use ($winnerId, $taskId): void {
            SeoProjectTask::query()->whereKey($taskId)->whereNull('article_id')->update(['article_id' => $winnerId]);
        });

        $articlesBefore = SeoArticle::withTrashed()->count();
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => 40, 'method' => 'tools/call',
            'params' => ['name' => 'article.result_write', 'arguments' => [
                'request_id' => 'req-race-loser',
                'result_target' => ['task_id' => $taskId],
                'outline' => "## Section One\nGợi ý.", 'vocabulary' => "### Synonyms\n- a",
                'article_body' => $this->sampleArticleMarkdown(1100),
            ]],
        ], ['Authorization' => 'Bearer '.$agent['raw_key']])->assertMcpError(409);

        self::assertSame($articlesBefore, SeoArticle::withTrashed()->count());
        self::assertSame($winnerId, (int) $this->taskNew->fresh()->article_id);
        self::assertSame(0, PromptResult::query()->count());
        self::assertSame('<p>Original body content preserved on failure.</p>', $this->existingArticle->fresh()->body);
    }

    public function test_retry_after_ai_history_failure_does_not_bump_version_or_duplicate_history(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $agent = $manager->create('Agent', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);
        $args = [
            'request_id' => 'req-partial-1',
            'result_target' => ['article_id' => $this->existingArticle->id],
            'outline' => "## Section One\nGợi ý.", 'vocabulary' => "### Synonyms\n- a",
            'article_body' => $this->sampleArticleMarkdown(1100),
            'expected_document_version' => 1,
        ];
        $call = fn (int $id) => $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call',
            'params' => ['name' => 'article.result_write', 'arguments' => $args],
        ], ['Authorization' => 'Bearer '.$agent['raw_key']]);

        // Transient AI History failure (Core DB deadlock) right after the body commit.
        $fail = true;
        PromptResult::creating(function () use (&$fail): void {
            if ($fail) {
                $this->throwStorageError('40001', 1213, 'Deadlock found when trying to get lock');
            }
        });
        $failed = $call(50);
        $failed->assertMcpError(503);
        self::assertSame('temporary_error', $failed->json('error.data.error_code'));
        self::assertSame(2, (int) $this->existingArticle->fresh()->document_version);

        // Agent retries the SAME result with the SAME request_id and expected version.
        $fail = false;
        $retry = $call(51)->assertOk();
        self::assertSame('saved', $retry->json('result.structuredContent.status'));
        self::assertSame(2, $retry->json('result.structuredContent.document_version'));
        self::assertSame(2, (int) $this->existingArticle->fresh()->document_version);
        self::assertSame(1, PromptResult::query()->where('correlation_id', 'req-partial-1')->count());
        self::assertTrue(PromptResult::query()->first()->input_snapshot['recovered_partial_write']);

        // Third call is a pure idempotent replay.
        self::assertSame('already_saved', $call(52)->assertOk()->json('result.structuredContent.status'));
        self::assertSame(1, PromptResult::query()->count());
    }

    /**
     * Production 2026-12-01 (Article 4239): body committed (v27→28, request marker set), then the AI History
     * insert failed with a NOT NULL prompt_id error; every retry with the same request_id failed the same way.
     */
    public function test_production_partial_write_recovers_with_same_request_id_and_payload(): void
    {
        [$call, $args] = $this->singleWriteCall('t9283-a4239-prod-repro');
        $articleId = (int) $this->existingArticle->id;

        // Reproduce the old behaviour for real: the AI History row is inserted WITHOUT prompt_id.
        $breakHistory = true;
        PromptResult::creating(static function (PromptResult $row) use (&$breakHistory): void {
            if ($breakHistory) {
                $row->offsetUnset('prompt_id');
            }
        });

        $first = $call($args, 60);
        $first->assertMcpError(500);
        self::assertSame('storage_error', $first->json('error.data.error_code'));
        self::assertSame(-32603, $first->json('error.code'));
        $saved = $this->existingArticle->fresh();
        self::assertSame(2, (int) $saved->document_version);
        self::assertNotSame('<p>Original body content preserved on failure.</p>', $saved->body);
        $bodyAfterPartial = (string) $saved->body;
        self::assertSame(0, PromptResult::query()->count());

        // Production markers predate the version/payload metas: keep only the request_id marker.
        $saved->articleMetas()->whereIn('meta_key', [
            ExternalAgentResultWriteService::REQUEST_VERSION_META,
            ExternalAgentResultWriteService::REQUEST_PAYLOAD_META,
        ])->delete();

        // Retry while still broken: recovery path, no re-publish, no version bump.
        $call($args, 61)->assertMcpError(500);
        self::assertSame(2, (int) $this->existingArticle->fresh()->document_version);
        self::assertSame(0, PromptResult::query()->count());

        // After the fix: the SAME request_id + payload completes the submission.
        $breakHistory = false;
        $retry = $call($args, 62)->assertOk();
        self::assertSame('saved', $retry->json('result.structuredContent.status'));
        self::assertSame($articleId, (int) $retry->json('result.structuredContent.article_id'));
        self::assertSame(2, $retry->json('result.structuredContent.document_version'));
        self::assertNull($retry->json('result.structuredContent.checkpoint'));
        $fresh = $this->existingArticle->fresh();
        self::assertSame(2, (int) $fresh->document_version);
        self::assertSame($bodyAfterPartial, (string) $fresh->body, 'Recovery must not re-write the Article body');
        $history = PromptResult::query()->sole();
        self::assertSame(self::WRITING_PROMPT_ID, (int) $history->prompt_id);
        self::assertSame((int) $this->ownerA->id, (int) $history->user_id);
        self::assertTrue($history->input_snapshot['recovered_partial_write']);
        self::assertSame('single', $history->input_snapshot['mode']);
        self::assertSame(trim($args['article_body']), (string) $history->output_text);
        self::assertSame(1, SeoPromptResultLink::query()->where('prompt_result_id', $history->id)->where('article_id', $articleId)->count());

        // Replays are idempotent: no new history, no version bump.
        $replay = $call($args, 63)->assertOk();
        self::assertSame('already_saved', $replay->json('result.structuredContent.status'));
        self::assertSame((int) $history->id, (int) $replay->json('result.structuredContent.ai_history_id'));
        self::assertSame(2, $replay->json('result.structuredContent.document_version'));
        self::assertSame(1, PromptResult::query()->count());

        // Same request_id, different content → conflict.
        $call(array_merge($args, ['article_body' => $this->sampleArticleMarkdown(1200)]), 64)->assertMcpError(409);
        self::assertSame(1, PromptResult::query()->count());
        self::assertSame(0, ExternalAgentCheckpoint::query()->count());
    }

    public function test_partial_write_then_article_edited_is_never_overwritten(): void
    {
        [$call, $args] = $this->singleWriteCall('req-partial-edited');
        $this->failHistoryInsertOnce();
        $call($args, 70)->assertMcpError(500);
        self::assertSame(2, (int) $this->existingArticle->fresh()->document_version);

        // User edits the Article in the editor after the partial write.
        $this->existingArticle->fresh()->forceFill(['body' => '<p>User edit after partial write.</p>', 'document_version' => 3])->saveQuietly();

        $conflict = $call($args, 71);
        $conflict->assertMcpError(409);
        self::assertStringContainsString('changed after', (string) $conflict->json('error.message'));
        $fresh = $this->existingArticle->fresh();
        self::assertSame('<p>User edit after partial write.</p>', $fresh->body);
        self::assertSame(3, (int) $fresh->document_version);
        self::assertSame(0, PromptResult::query()->count());
    }

    public function test_partial_write_retry_with_different_payload_is_conflict_then_original_completes(): void
    {
        [$call, $args] = $this->singleWriteCall('req-partial-payload');
        $this->failHistoryInsertOnce();
        $call($args, 80)->assertMcpError(500);

        $call(array_merge($args, ['article_body' => $this->sampleArticleMarkdown(1300)]), 81)->assertMcpError(409);
        self::assertSame(2, (int) $this->existingArticle->fresh()->document_version);
        self::assertSame(0, PromptResult::query()->count());

        $ok = $call($args, 82)->assertOk();
        self::assertSame('saved', $ok->json('result.structuredContent.status'));
        self::assertSame(2, $ok->json('result.structuredContent.document_version'));
        self::assertSame(1, PromptResult::query()->count());
    }

    public function test_missing_writing_prompt_binding_refuses_before_any_write(): void
    {
        app(\Omnichannel\Addons\Seo\Services\SeoCreateArticleSettingsService::class)
            ->savePromptHookBindings(['article.content.generate' => null]);
        [$call, $args] = $this->singleWriteCall('req-no-binding');

        $res = $call($args, 90);
        $res->assertMcpError(424);
        self::assertSame('configuration_error', $res->json('error.data.error_code'));
        $fresh = $this->existingArticle->fresh();
        self::assertSame(1, (int) $fresh->document_version);
        self::assertSame('<p>Original body content preserved on failure.</p>', $fresh->body);
        self::assertSame(0, PromptResult::query()->count());
    }

    /**
     * Production 2026-12-01 (Article 4239): Result Write returned saved, yet the Editor showed the previous
     * FREE split article, the badge stayed FREE and the External Agent run was not recognisable in AI History.
     * Verifies every source the Editor / AI History UI reads, not just the MCP response.
     */
    public function test_single_regenerate_reaches_editor_sources_ai_history_and_badge(): void
    {
        $articleId = (int) $this->existingArticle->id;
        $schema = app(ArticleEditorDocumentSchema::class);
        $oldDoc = $schema->normalize(['type' => 'article_document', 'version' => 1, 'blocks' => [[
            'id' => 'b1', 'type' => 'text',
            'document' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Original body content preserved on failure.']]]]],
        ]]]);
        $oldHash = $schema->hash($oldDoc);
        // Article produced earlier by a FREE split Content Project run and saved from the Editor (JSON current).
        $this->existingArticle->forceFill([
            'editor_document' => $oldDoc, 'editor_document_hash' => $oldHash,
            'editor_document_status' => ArticleEditorDocumentSchema::STATUS_CURRENT, 'editor_document_schema_version' => 1,
        ])->saveQuietly();
        $this->taskNew->forceFill(['article_id' => $articleId, 'status' => SeoProjectTask::STATUS_COMPLETED, 'completed_at' => now()->subDay()])->save();
        $taskBefore = $this->taskNew->fresh();
        $free = PromptResult::query()->create([
            'prompt_id' => self::WRITING_PROMPT_ID, 'status' => 'completed', 'site_id' => $this->siteA1->id, 'user_id' => $this->ownerA->id,
            'input_snapshot' => ['article_id' => $articleId, 'sectioned_free_orchestrator' => true, 'hook_key' => 'article.content.generate',
                'generation_shape' => 'sectioned', 'shape_decision_cost_class' => 'free'],
        ]);
        app(PromptResultLinkService::class)->linkPromptResult((int) $free->id, $articleId, 'workflow_run', taskId: (int) $this->taskNew->id);
        self::assertTrue(ArticleContentGenerationBadge::forArticleId($articleId)['show_free_badge']);

        [$call, $args] = $this->singleWriteCall('req-editor-visibility');
        $res = $call($args, 100)->assertOk();
        self::assertSame('saved', $res->json('result.structuredContent.status'));
        self::assertSame((int) $this->taskNew->id, $res->json('result.structuredContent.task_id'));
        self::assertNull($res->json('result.structuredContent.checkpoint'));

        // The body it replaced can be restored from Version History; a retry of the same request adds no second copy.
        $call($args, 101)->assertOk();
        $kept = \Omnichannel\Addons\Content\Models\SeoArticleRevision::query()->where('article_id', $articleId)->get();
        self::assertCount(1, $kept);
        self::assertStringContainsString('Original body content', (string) $kept[0]->content);

        // Editor bootstrap: new body wins, the pre-write JSON is never served as the document.
        $fresh = $this->existingArticle->fresh();
        self::assertSame(2, (int) $fresh->document_version);
        self::assertSame(ArticleEditorDocumentSchema::STATUS_STALE, $fresh->editor_document_status);
        $boot = app(ArticleEditorDocumentWriter::class)->resolveForBootstrap($fresh);
        self::assertNotSame('editor_document', $boot['source']);
        self::assertNull($boot['document']);
        self::assertStringContainsString('Section Two', $boot['body_html']);
        self::assertStringNotContainsString('Original body content', $boot['body_html']);

        // A client still holding the pre-write JSON (old tab / restored local draft) cannot overwrite it.
        $writer = app(ArticleEditorDocumentWriter::class);
        foreach ([[$oldDoc, null], [$oldDoc, $oldHash]] as [$doc, $expected]) {
            try {
                $writer->applyCanonicalFields($fresh, $doc, $expected);
                self::fail('Stale editor document must be rejected');
            } catch (ArticleEditorDocumentException $e) {
                self::assertSame(ArticleEditorDocumentErrorCode::HASH_CONFLICT, $e->errorCode);
            }
        }
        $edited = $oldDoc;
        $edited['blocks'][0]['document']['content'][0]['content'][0]['text'] = 'Edited on top of the old draft.';
        try {
            $writer->applyCanonicalFields($fresh, $edited, $oldHash);
            self::fail('Save based on the stale hash must be rejected');
        } catch (ArticleEditorDocumentException $e) {
            self::assertSame(ArticleEditorDocumentErrorCode::HASH_CONFLICT, $e->errorCode);
        }
        self::assertStringContainsString('Section Two', (string) $this->existingArticle->fresh()->body);

        // Outline / Vocabulary skeleton stored where the Editor reads it.
        $outlineMeta = (string) $fresh->articleMetas()->where('meta_key', 'seo_article_outline')->value('meta_value');
        self::assertStringContainsString('Section One', $outlineMeta);

        // AI History: Paid Writing parent, output kept, attributed to the owning Task, linked to the Article.
        $history = PromptResult::query()->where('correlation_id', 'req-editor-visibility')->sole();
        self::assertSame(self::WRITING_PROMPT_ID, (int) $history->prompt_id);
        self::assertSame(trim($args['article_body']), (string) $history->output_text);
        self::assertSame((int) $this->taskNew->id, (int) $history->project_item_id);
        self::assertSame((int) $this->projectA->id, (int) $history->content_project_id);
        self::assertSame('article.content.generate', $history->input_snapshot['hook_key']);
        self::assertSame('single_pass', $history->input_snapshot['generation_shape']);
        self::assertArrayNotHasKey('shape_decision_cost_class', $history->input_snapshot);
        $link = SeoPromptResultLink::query()->where('prompt_result_id', $history->id)->sole();
        self::assertSame($articleId, (int) $link->article_id);
        self::assertSame((int) $this->taskNew->id, (int) $link->project_task_id);
        self::assertNull($link->project_run_id);

        $names = [];
        foreach (app(ArticlePromptRunHistoryService::class)->build($fresh, [(int) $this->projectA->id]) as $group) {
            foreach ((array) ($group['prompts'] ?? []) as $prompt) {
                $names[] = (string) ($prompt['prompt_name'] ?? '');
            }
        }
        self::assertContains('External Agent — Agent', $names, 'AI History list must show the External Agent run');

        // Generation badge follows the latest content generation (single pass), not the older FREE split run.
        $badge = ArticleContentGenerationBadge::forArticleId($articleId);
        self::assertFalse($badge['show_free_badge']);
        self::assertSame('single_pass', $badge['generation_shape']);
        self::assertSame('external_agent', $badge['generation_shape_source']);

        // Single regenerate leaves the Task row and Bulk checkpoint alone.
        $taskAfter = $this->taskNew->fresh();
        self::assertSame($taskBefore->status, $taskAfter->status);
        self::assertSame((string) $taskBefore->completed_at, (string) $taskAfter->completed_at);
        self::assertSame(0, ExternalAgentCheckpoint::query()->count());

        // Idempotent replay: no duplicate history or link.
        self::assertSame('already_saved', $call($args, 101)->assertOk()->json('result.structuredContent.status'));
        self::assertSame(2, PromptResult::query()->count());
        self::assertSame(1, SeoPromptResultLink::query()->where('prompt_result_id', $history->id)->count());
    }

    /**
     * Article 4239 follow-up: an Editor tab that restored a local draft written against v1 must not save it
     * over the v2 body written by External Agent, while normal saves based on v2 keep working.
     * Goes through ArticleEditorSessionService::saveDocument (real lock, version + content-base guards).
     */
    public function test_editor_save_of_draft_older_than_ai_write_is_refused_and_current_saves_still_work(): void
    {
        $conn = (new \Omnichannel\Addons\Content\Models\SeoArticleEditorSession)->getConnectionName();
        if (! Schema::connection($conn)->hasTable('article_editor_sessions')) {
            Schema::connection($conn)->create('article_editor_sessions', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->unsignedBigInteger('article_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('site_id')->nullable();
                $table->string('status', 32);
                $table->uuid('client_instance_id')->nullable();
                $table->timestamp('acquired_at');
                $table->timestamp('heartbeat_at');
                $table->timestamp('expires_at');
                $table->timestamp('released_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedBigInteger('takeover_by_user_id')->nullable();
                $table->string('user_agent')->nullable();
                $table->timestamps();
            });
        }

        [$call, $args] = $this->singleWriteCall('req-draft-guard');
        $call($args, 110)->assertOk();
        $article = $this->existingArticle->fresh();
        self::assertSame(2, (int) $article->document_version);
        $aiBody = (string) $article->body;
        $versions = app(\Omnichannel\Addons\Content\Services\ArticleEditor\ArticleDocumentVersionService::class);
        self::assertTrue($versions->systemContentNewerThanEditorSave($article));

        $sessions = app(\Omnichannel\Addons\Content\Services\ArticleEditor\ArticleEditorSessionService::class);
        $acquired = $sessions->acquire($article, $this->ownerA, (string) \Illuminate\Support\Str::uuid(), 2);
        $sessionId = (string) $acquired['session']['id'];
        $persisted = 0;
        $persist = function (SeoArticle $a, array $doc) use (&$persisted): array {
            $persisted++;
            $a->forceFill([
                'body' => (string) $doc['html'],
                'document_version' => (int) $a->document_version + 1,
                'last_manual_saved_at' => now()->addSecond(),
            ])->saveQuietly();

            return ['success' => true];
        };

        // Restored local draft (content based on v1) sent by a tab that acknowledged v2 → refused, body kept.
        try {
            $sessions->saveDocument($article, $sessionId, $this->ownerA,
                ['html' => '<p>Old draft content from before the AI write.</p>', 'content_base_version' => 1],
                2, null, 'autosave', $persist);
            self::fail('Draft based on a version older than the AI write must be refused');
        } catch (\Omnichannel\Addons\Content\Services\ArticleEditor\ArticleEditorSessionException $e) {
            self::assertSame(409, $e->httpStatus);
            self::assertSame('content_base_behind_system_write', $e->context['reason'] ?? null);
        }
        self::assertSame(0, $persisted);
        self::assertSame($aiBody, (string) $this->existingArticle->fresh()->body);
        self::assertSame(2, (int) $this->existingArticle->fresh()->document_version);

        // Normal autosave on top of the AI body (no lagging base) → saved.
        $ok = $sessions->saveDocument($article->fresh(), $sessionId, $this->ownerA,
            ['html' => '<p>User edit on top of the AI body.</p>'], 2, null, 'autosave', $persist);
        self::assertTrue($ok['saved']);
        self::assertSame(3, $ok['document_version']);
        self::assertFalse($versions->systemContentNewerThanEditorSave($this->existingArticle->fresh()));

        // After a manual save, an older content base is a plain version gap (no system write) → allowed by
        // this guard; stale tabs are still caught by expected_document_version as before.
        $ok2 = $sessions->saveDocument($this->existingArticle->fresh(), $sessionId, $this->ownerA,
            ['html' => '<p>Restored after user confirmed.</p>', 'content_base_version' => 2], 3, null, 'explicit', $persist);
        self::assertTrue($ok2['saved']);
        self::assertSame(2, $persisted);
    }

    /**
     * @return array{0: \Closure, 1: array<string, mixed>}
     */
    /** Task 1B.2: one Semantic retrieval per Native Generate, reused through the signed snapshot. */
    public function test_native_turn_retrieves_internal_vocabulary_once_and_reuses_snapshot_through_result_write(): void
    {
        config(['semantic.enabled' => true, 'semantic.url' => 'http://semantic.test', 'semantic.vocabulary_retrieval.enabled' => true]);
        $this->app->singleton(\Omnichannel\Addons\SearchIntelligence\Services\KeywordIntelligence\VocabularySemanticRetrievalService::class);
        \Illuminate\Support\Facades\Http::fake(['*/v1/vocabulary/search' => \Illuminate\Support\Facades\Http::response(['hits' => []])]);
        $searches = static fn (): int => \Illuminate\Support\Facades\Http::recorded(
            static fn ($request): bool => str_ends_with($request->url(), '/v1/vocabulary/search'),
        )->count();
        $agent = app(ExternalAgentConnectionManager::class)
            ->create('Agent', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);
        $key = $agent['raw_key'];
        $articleId = (int) $this->existingArticle->id;
        \Illuminate\Support\Facades\DB::connection('omi_seo_ai')->table('article_meta')->insert([
            'article_id' => $articleId, 'meta_key' => 'seo_focus_keyword', 'meta_value' => 'túi giữ nhiệt',
        ]);
        $outline = "## Section One\nGợi ý.\n## Section Two\nGợi ý.";

        $single = $this->mcp($key, 'article.single', ['article_id' => $articleId])->assertOk();
        self::assertTrue($single->json('result.structuredContent.internal_vocabulary.preview'));
        self::assertSame(0, $searches(), 'item view must not call Semantic');

        $vocab = $this->mcp($key, 'prompt.step_input', ['step' => 'vocabulary', 'article_id' => $articleId, 'outline' => $outline])->assertOk();
        self::assertNull($vocab->json('error'), (string) $vocab->getContent());
        $snapshot = (string) $vocab->json('result.structuredContent.vocabulary.internal_vocabulary_snapshot');
        self::assertNotSame('', $snapshot);
        self::assertSame(1, $searches());

        $writing = $this->mcp($key, 'prompt.step_input', [
            'step' => 'paid_writing', 'article_id' => $articleId, 'outline' => $outline,
            'vocabulary' => "### Synonyms\n- a", 'internal_vocabulary_snapshot' => $snapshot,
        ])->assertOk();
        self::assertNull($writing->json('error'), (string) $writing->getContent());
        self::assertTrue($writing->json('result.structuredContent.vocabulary.snapshot_reused'));

        [$call, $args] = $this->singleWriteCall('req-vocab-snapshot');
        $res = $call(array_merge($args, ['outline' => $outline, 'internal_vocabulary_snapshot' => $snapshot]), 101)->assertOk();
        self::assertSame('saved', $res->json('result.structuredContent.status'), (string) $res->getContent());
        self::assertTrue($res->json('result.structuredContent.vocabulary.snapshot_reused'));
        self::assertIsArray($res->json('result.structuredContent.vocabulary.supplement_stats'));
        self::assertSame(1, $searches(), 'whole turn = one Semantic retrieval');

        // Tampered snapshot is recomputed (not trusted); an older agent sending none still works.
        $tampered = $this->mcp($key, 'prompt.step_input', [
            'step' => 'paid_writing', 'article_id' => $articleId, 'outline' => $outline,
            'vocabulary' => "### Synonyms\n- a", 'internal_vocabulary_snapshot' => $snapshot.'x',
        ])->assertOk();
        self::assertSame('invalid_signature', $tampered->json('result.structuredContent.vocabulary.snapshot_status'));
        self::assertSame(2, $searches());
        $legacy = $this->mcp($key, 'prompt.step_input', [
            'step' => 'paid_writing', 'article_id' => $articleId, 'outline' => $outline, 'vocabulary' => "### Synonyms\n- a",
        ])->assertOk();
        self::assertNull($legacy->json('error'), (string) $legacy->getContent());
        self::assertSame('absent', $legacy->json('result.structuredContent.vocabulary.snapshot_status'));
    }

    private function singleWriteCall(string $requestId): array
    {
        $agent = app(ExternalAgentConnectionManager::class)
            ->create('Agent', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);
        $args = [
            'request_id' => $requestId,
            'result_target' => ['article_id' => $this->existingArticle->id],
            'outline' => "## Section One\nGợi ý.", 'vocabulary' => "### Synonyms\n- a",
            'article_body' => $this->sampleArticleMarkdown(1100),
            'prompt_bundle_sha256' => str_repeat('a', 64),
            'expected_document_version' => 1,
        ];
        $call = fn (array $a, int $id) => $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call',
            'params' => ['name' => 'article.result_write', 'arguments' => $a],
        ], ['Authorization' => 'Bearer '.$agent['raw_key']]);

        return [$call, $args];
    }

    /** Next AI History insert misses prompt_id (real NOT NULL violation, as in production). */
    private function failHistoryInsertOnce(): void
    {
        $remaining = 1;
        PromptResult::creating(static function (PromptResult $row) use (&$remaining): void {
            if ($remaining-- > 0) {
                $row->offsetUnset('prompt_id');
            }
        });
    }

    private function throwStorageError(string $sqlState, int $driverCode, string $message): never
    {
        $pdo = new \PDOException($message);
        $pdo->errorInfo = [$sqlState, $driverCode, $message];

        throw new \Illuminate\Database\QueryException('sqlite', 'insert into prompt_results', [], $pdo);
    }

    public function test_live_contract_errors_are_http_200_and_single_returns_stored_body_and_variables_status(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $agent = $manager->create('RO', ExternalAgentScopeCatalog::readOnlyScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);
        $call = fn (string $tool, array $args) => $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => 70, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args],
        ], ['Authorization' => 'Bearer '.$agent['raw_key']]);

        // Out-of-range index: JSON-RPC error in HTTP 200 (reverse proxies replace non-2xx bodies, e.g. nginx error_page 404).
        $oor = $call('project.object_item', ['object_type' => 'month', 'object_id' => '2026-08', 'index' => 99])->assertOk();
        self::assertSame(-32004, $oor->json('error.code'));
        self::assertSame(404, $oor->json('error.data.http_status'));
        self::assertSame('not_found', $oor->json('error.data.error_code'));
        self::assertNull($oor->json('result'));

        // Stored HTML body is exposed (articles.body), not the legacy empty `content` column.
        $single = $call('article.single', ['article_id' => $this->existingArticle->id])->assertOk();
        self::assertSame('<p>Original body content preserved on failure.</p>', $single->json('result.structuredContent.current_content.content'));
        self::assertSame('html', $single->json('result.structuredContent.current_content.content_format'));
        self::assertSame(1, $single->json('result.structuredContent.current_content.document_version'));
        self::assertIsBool($single->json('result.structuredContent.variables_status.complete'));

        $item = $call('project.object_item', ['object_type' => 'month', 'object_id' => '2026-08', 'index' => 0])->assertOk();
        $status = $item->json('result.structuredContent.variables_status');
        self::assertSame(['complete', 'missing', 'resolution_error', 'handoff_errors'], array_keys($status));
        // Fixture DB lacks full prompt/site tables: resolution falls back and must say so instead of hiding it.
        if ($status['complete'] === false) {
            self::assertTrue($status['resolution_error'] !== null || $status['missing'] !== [] || $status['handoff_errors'] !== []);
        }
    }

    public function test_domain_neutral_project_uses_task_site_and_hides_other_tenant_tasks(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $agent = $manager->create('Agent', ExternalAgentScopeCatalog::readOnlyScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);
        $auth = ['Authorization' => 'Bearer '.$agent['raw_key']];

        // Production shape: project.site_id NULL, ownership on task.site_id; one task belongs to another tenant.
        $neutral = SeoProject::query()->create([
            'site_id' => null, 'user_id' => $this->ownerA->id, 'name' => 'Sep 2026 neutral',
            'month' => '2026-09-01', 'kind' => SeoProject::KIND_MONTHLY, 'status' => SeoProject::STATUS_PENDING,
        ]);
        $mine = SeoProjectTask::query()->create([
            'project_id' => $neutral->id, 'site_id' => $this->siteA1->id, 'user_id' => $this->ownerA->id,
            'type' => SeoProjectTask::TYPE_CREATE, 'post_type' => SeoProjectTask::POST_TYPE_POST,
            'keyword' => 'mine', 'title' => 'Mine', 'status' => SeoProjectTask::STATUS_PENDING,
        ]);
        SeoProjectTask::query()->create([
            'project_id' => $neutral->id, 'site_id' => $this->siteB1->id, 'user_id' => $this->ownerB->id,
            'type' => SeoProjectTask::TYPE_CREATE, 'post_type' => SeoProjectTask::POST_TYPE_POST,
            'keyword' => 'theirs', 'title' => 'Theirs', 'status' => SeoProjectTask::STATUS_PENDING,
        ]);
        $call = fn (string $tool, array $args) => $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => 60, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args],
        ], $auth);

        foreach ([['month', '2026-09'], ['project', (string) $neutral->id]] as [$type, $id]) {
            $info = $call('project.object_info', ['object_type' => $type, 'object_id' => $id])->assertOk();
            self::assertSame(1, $info->json('result.structuredContent.items.total'), "{$type} scope");
            $item = $call('project.object_item', ['object_type' => $type, 'object_id' => $id, 'index' => 0])->assertOk();
            self::assertSame((int) $mine->id, $item->json('result.structuredContent.identity.task_id'));
            $call('project.object_item', ['object_type' => $type, 'object_id' => $id, 'index' => 1])->assertMcpError(404);
        }

        // Owner B cannot see owner A's part of the neutral project, and vice versa only its own task.
        $agentB = $manager->create('B', ExternalAgentScopeCatalog::readOnlyScopes(), (int) $this->ownerB->id, (int) $this->ownerB->id);
        $infoB = $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => 61, 'method' => 'tools/call',
            'params' => ['name' => 'project.object_info', 'arguments' => ['object_type' => 'project', 'object_id' => (string) $neutral->id]],
        ], ['Authorization' => 'Bearer '.$agentB['raw_key']])->assertOk();
        self::assertSame(1, $infoB->json('result.structuredContent.items.total'));
    }

    // ---------------------------------------------------------------------------------------------
    // Bulk eligibility & seek (project.object_item seek, pass_from_index, eligibility re-checks)
    // ---------------------------------------------------------------------------------------------

    /**
     * Month 2026-10, one project, ten items in id order:
     * 0 completed · 1 reviewing · 2 pending CREATE with written Article · 3 pending CREATE Article shell ·
     * 4 failed with Article · 5 writing (with Article) · 6 pending + processing run item · 7 blocked ·
     * 8 completed · 9 completed.
     *
     * @return array{tasks: list<SeoProjectTask>, articles: array<int, SeoArticle>, key: string, project: SeoProject}
     */
    private function seedEligibilityScope(): array
    {
        $this->bootEligibilityTables();
        $project = SeoProject::query()->create([
            'site_id' => $this->siteA1->id, 'user_id' => $this->ownerA->id, 'name' => 'Oct 2026 - Site A1',
            'month' => '2026-10-01', 'kind' => SeoProject::KIND_MONTHLY, 'status' => SeoProject::STATUS_PENDING,
        ]);
        $plan = [
            ['completed', '<p>Written zero.</p>', []],
            ['reviewing', '<p>Written one.</p>', []],
            ['pending', '<p>Written two by the internal Generator.</p>', ['last_ai' => true]],
            ['pending', '', []],
            ['failed', '<p>Partial four.</p>', []],
            ['writing', '<p>Old five.</p>', []],
            ['pending', null, ['processing_run' => true]],
            ['pending', null, ['blocked' => true]],
            ['completed', '<p>Written eight.</p>', []],
            ['completed', '<p>Written nine.</p>', []],
        ];
        $tasks = [];
        $articles = [];
        foreach ($plan as $i => [$status, $body, $flags]) {
            $article = null;
            if ($body !== null) {
                $article = SeoArticle::query()->create([
                    'site_id' => $this->siteA1->id, 'title' => "Oct item {$i}", 'slug' => "oct-item-{$i}",
                    'post_type' => 'post', 'status' => 'draft', 'language' => 'vi', 'body' => $body,
                    'document_version' => 1,
                    'last_ai_content_at' => ($flags['last_ai'] ?? false) || in_array($status, ['completed', 'reviewing'], true) ? now()->subDay() : null,
                ]);
                $articles[$i] = $article;
            }
            $task = SeoProjectTask::query()->create([
                'project_id' => $project->id, 'site_id' => $this->siteA1->id, 'user_id' => $this->ownerA->id,
                'type' => SeoProjectTask::TYPE_CREATE, 'post_type' => SeoProjectTask::POST_TYPE_POST,
                'keyword' => "oct keyword {$i}", 'title' => "Oct Title {$i}", 'status' => $status,
                'article_id' => $article?->id,
            ]);
            if ($flags['blocked'] ?? false) {
                SeoProjectTask::query()->whereKey($task->id)->update(['generation_blocked_at' => now()]);
            }
            if ($flags['processing_run'] ?? false) {
                \Omnichannel\Addons\ContentProjects\Models\SeoProjectRunItem::query()->forceCreate([
                    'run_id' => 1, 'task_id' => $task->id, 'status' => 'processing', 'started_at' => now(),
                ]);
            }
            $tasks[] = $task->fresh();
        }
        $agent = app(ExternalAgentConnectionManager::class)
            ->create('Bulk agent', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->ownerA->id, (int) $this->ownerA->id);

        return ['tasks' => $tasks, 'articles' => $articles, 'key' => $agent['raw_key'], 'project' => $project];
    }

    /** Outline / Vocabulary / Paid Writing bound to prompts whose item placeholders all resolve. */
    private function seedCompleteStepPrompts(): void
    {
        $db = \Illuminate\Support\Facades\DB::connection((new PromptResult)->getConnectionName());
        $hooks = \Omnichannel\Addons\ContentProjects\Services\ExternalAgent\ExternalAgentGenerationInputService::HOOKS;
        $db->table('prompts')->updateOrInsert(['id' => 11], ['name' => 'Outline', 'hook_key' => $hooks['outline'], 'markdown_content' => 'Write an outline.']);
        $db->table('prompts')->updateOrInsert(['id' => 12], ['name' => 'Vocabulary', 'hook_key' => $hooks['vocabulary'], 'markdown_content' => 'List vocabulary.']);
        $db->table('prompts')->where('id', self::WRITING_PROMPT_ID)->update(['markdown_content' => 'Write the article from {{input}}']);
        app(\Omnichannel\Addons\Seo\Services\SeoCreateArticleSettingsService::class)->savePromptHookBindings([
            $hooks['outline'] => 11, $hooks['vocabulary'] => 12, $hooks['paid_writing'] => self::WRITING_PROMPT_ID,
        ]);
    }

    private function bootRevisionTable(): void
    {
        $schema = Schema::connection('omi_seo_ai');
        $schema->dropIfExists('seo_article_revisions');
        $schema->create('seo_article_revisions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('article_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('title', 500)->nullable();
            $table->longText('content')->nullable();
            $table->json('seo_meta')->nullable();
            $table->timestamps();
        });
    }

    private function bootEligibilityTables(): void
    {
        foreach (array_unique([(string) config('database.default'), 'mysql', 'omi_seo_ai']) as $conn) {
            Schema::connection($conn)->dropIfExists('seo_project_run_items');
            Schema::connection($conn)->create('seo_project_run_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('run_id')->nullable();
                $table->unsignedBigInteger('task_id')->nullable();
                $table->unsignedBigInteger('article_id')->nullable();
                $table->string('action')->nullable();
                $table->string('status')->default('pending');
                $table->json('input_snapshot')->nullable();
                $table->json('output_snapshot')->nullable();
                $table->text('error_message')->nullable();
                $table->text('message')->nullable();
                $table->unsignedInteger('attempt')->default(0);
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
            });
            if (! Schema::connection($conn)->hasColumn('seo_project_tasks', 'generation_blocked_at')) {
                Schema::connection($conn)->table('seo_project_tasks', function (Blueprint $table): void {
                    $table->timestamp('generation_blocked_at')->nullable();
                });
            }
        }
    }

    private function mcp(string $key, string $tool, array $args, int $id = 500): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args],
        ], ['Authorization' => 'Bearer '.$key]);
    }

    private function seek(string $key, int $index, array $extra = []): array
    {
        $res = $this->mcp($key, 'project.object_item', array_merge(
            ['object_type' => 'month', 'object_id' => '2026-10', 'index' => $index, 'seek' => 'next_eligible'],
            $extra,
        ))->assertOk();
        self::assertNull($res->json('error'), (string) $res->getContent());

        return (array) $res->json('result.structuredContent');
    }

    /**
     * @return array<string, mixed>
     */
    private function bulkWriteArgs(SeoProjectTask $task, int $index, string $requestId, string $fingerprint, array $bulkExtra = [], array $extra = []): array
    {
        $article = (int) $task->article_id > 0 ? SeoArticle::query()->find($task->article_id) : null;

        return array_merge([
            'request_id' => $requestId,
            'result_target' => ['task_id' => $task->id, 'article_id' => $article?->id],
            'outline' => "## Section One\nGợi ý.", 'vocabulary' => "### Synonyms\n- a",
            'article_body' => $this->sampleArticleMarkdown(1100),
            'prompt_bundle_sha256' => str_repeat('b', 64),
            'expected_document_version' => $article !== null ? (int) $article->document_version : null,
            'bulk' => array_merge(['object_type' => 'month', 'object_id' => '2026-10', 'index' => $index, 'items_fingerprint' => $fingerprint], $bulkExtra),
        ], $extra);
    }

    /** @return list<string> */
    private function captureWrites(callable $fn): array
    {
        $writes = [];
        \Illuminate\Support\Facades\DB::listen(static function (\Illuminate\Database\Events\QueryExecuted $q) use (&$writes): void {
            $sql = strtolower(ltrim($q->sql));
            if (preg_match('/^(insert|update|delete|replace|create|drop|alter)\b/', $sql) === 1
                && ! str_contains($sql, 'external_agent_connections')) {
                $writes[] = $q->sql;
            }
        });
        $fn();

        return $writes;
    }

    public function test_seek_passes_generated_items_and_stops_at_each_kind_of_item_read_only(): void
    {
        $this->seedCompleteStepPrompts();
        $s = $this->seedEligibilityScope();
        $key = $s['key'];
        $results = [];

        $writes = $this->captureWrites(function () use ($key, &$results): void {
            foreach ([0, 4, 5, 6, 7, 8, 10] as $from) {
                $results[$from] = $this->seek($key, $from);
            }
            $results['limit'] = $this->seek($key, 8, ['max_scan' => 1]);
            $results['regen0'] = $this->seek($key, 0, ['regenerate_existing' => true]);
            $results['regen5'] = $this->seek($key, 5, ['regenerate_existing' => true]);
            $results['plain0'] = (array) $this->mcp($key, 'project.object_item', ['object_type' => 'month', 'object_id' => '2026-10', 'index' => 0])
                ->assertOk()->json('result.structuredContent');
        });
        self::assertSame([], $writes, 'Read tools must not write: '.implode(' | ', $writes));
        self::assertSame(0, ExternalAgentCheckpoint::query()->count());

        // completed + reviewing + pending CREATE with written Article are passed server-side; the shell is not.
        $r = $results[0];
        self::assertSame(10, $r['total_items']);
        self::assertSame(3, $r['index']);
        self::assertSame(3, $r['scan']['stop_index']);
        self::assertSame(3, $r['scan']['passed_count']);
        self::assertSame(['task_status_completed', 'task_status_reviewing', 'valid_article_output'], array_column($r['scan']['passed'], 'reason'));
        self::assertSame(0, $r['scan']['pass_from_index']);
        self::assertSame((int) $s['tasks'][3]->id, $r['identity']['task_id']);
        self::assertSame('eligible', $r['eligibility']['state'], (string) json_encode($r['variables_status'] ?? null));
        self::assertSame('article_shell', $r['eligibility']['reason']);
        self::assertSame('eligible', $r['scan']['stop_reason']);
        self::assertTrue($r['generation_context_included']);
        self::assertTrue($r['variables_status']['complete']);
        self::assertArrayHasKey('variables', $r);
        self::assertArrayHasKey('json_idea', $r);
        self::assertArrayHasKey('specialized_features', $r);
        self::assertSame((int) $s['articles'][3]->id, $r['result_target']['article_id']);

        // Variables incomplete: stops on the same item, reports why, never with generation context.
        \Illuminate\Support\Facades\DB::connection((new PromptResult)->getConnectionName())->table('prompts')
            ->where('id', self::WRITING_PROMPT_ID)->update(['markdown_content' => 'Write about {{missing_business_field}} using {{input}}']);
        $inc = $this->seek($key, 0);
        self::assertSame('variables_incomplete', $inc['scan']['stop_reason']);
        self::assertSame('variables_incomplete', $inc['eligibility']['state']);
        self::assertSame('article_shell', $inc['eligibility']['eligible_reason']);
        self::assertSame(3, $inc['index']);
        self::assertFalse($inc['generation_context_included']);
        self::assertFalse($inc['variables_status']['complete']);
        self::assertArrayNotHasKey('variables', $inc);
        self::assertArrayNotHasKey('json_idea', $inc);

        // Failed with an Article: eligible for retry (write is protected by expected_document_version).
        self::assertSame(4, $results[4]['index']);
        self::assertSame('failed_retry', $results[4]['eligibility']['reason']);
        self::assertTrue($results[4]['eligibility']['has_existing_article']);
        self::assertNull($results[4]['scan']['pass_from_index']);

        // In progress (task writing / processing run item) and blocked: compact, no generation context.
        foreach ([5 => 'task_status_writing', 6 => 'run_item_processing'] as $from => $reason) {
            self::assertSame('in_progress', $results[$from]['scan']['stop_reason']);
            self::assertSame($reason, $results[$from]['eligibility']['reason']);
            self::assertFalse($results[$from]['generation_context_included']);
            self::assertArrayNotHasKey('variables', $results[$from]);
            self::assertArrayNotHasKey('json_idea', $results[$from]);
            self::assertArrayHasKey('result_target', $results[$from]);
        }
        self::assertSame('blocked', $results[7]['scan']['stop_reason']);
        self::assertSame('generation_blocked', $results[7]['eligibility']['reason']);

        // End of scope: 8 and 9 passed, nothing returned.
        self::assertSame('end', $results[8]['scan']['stop_reason']);
        self::assertNull($results[8]['index']);
        self::assertSame(2, $results[8]['scan']['passed_count']);
        self::assertSame(9, $results[8]['scan']['last_passed']['index']);
        self::assertSame(8, $results[8]['scan']['pass_from_index']);
        self::assertSame('end', $results[10]['scan']['stop_reason']);
        self::assertSame(0, $results[10]['scan']['passed_count']);

        // Scan limit: continue from next_seek_index.
        self::assertSame('scan_limit', $results['limit']['scan']['stop_reason']);
        self::assertSame(9, $results['limit']['scan']['next_seek_index']);
        self::assertSame(8, $results['limit']['scan']['last_passed']['index']);

        // regenerate_existing: generated items become eligible, in_progress never does.
        self::assertSame(0, $results['regen0']['index']);
        self::assertSame('regenerate_existing:task_status_completed', $results['regen0']['eligibility']['reason']);
        self::assertTrue($results['regen0']['eligibility']['regenerate']);
        self::assertSame('in_progress', $results['regen5']['scan']['stop_reason']);

        // Old clients (no seek): unchanged full item + eligibility.
        self::assertArrayHasKey('json_idea', $results['plain0']);
        self::assertArrayHasKey('variables', $results['plain0']);
        self::assertArrayNotHasKey('scan', $results['plain0']);
        self::assertSame('generated', $results['plain0']['eligibility']['state']);

        // Bounds / validation.
        $this->mcp($key, 'project.object_item', ['object_type' => 'month', 'object_id' => '2026-10', 'index' => 11, 'seek' => 'next_eligible'])->assertMcpError(404);
        $this->mcp($key, 'project.object_item', ['object_type' => 'month', 'object_id' => '2026-10', 'index' => 0, 'seek' => 'everything'])->assertMcpError(422);
    }

    public function test_step_input_refuses_ineligible_items_before_compiling(): void
    {
        $s = $this->seedEligibilityScope();
        $key = $s['key'];
        $t = $s['tasks'];
        $step = fn (array $a) => $this->mcp($key, 'prompt.step_input', array_merge(['step' => 'outline'], $a));
        $code = fn ($res) => $res->json('error.data.http_status');

        $writes = $this->captureWrites(function () use ($step, $t, $s, $code): void {
            $gen = $step(['task_id' => $t[0]->id])->assertMcpError(409);
            self::assertStringContainsString('ITEM_ALREADY_GENERATED', (string) $gen->json('error.message'));
            self::assertNotSame(409, $code($step(['task_id' => $t[0]->id, 'regenerate_existing' => true])));

            foreach ([5, 6] as $i) {
                $busy = $step(['task_id' => $t[$i]->id, 'regenerate_existing' => true])->assertMcpError(409);
                self::assertStringContainsString('ITEM_IN_PROGRESS', (string) $busy->json('error.message'));
            }
            $blocked = $step(['task_id' => $t[7]->id])->assertMcpError(409);
            self::assertStringContainsString('ITEM_GENERATION_BLOCKED', (string) $blocked->json('error.message'));

            self::assertNotSame(409, $code($step(['task_id' => $t[3]->id])));
            self::assertNotSame(409, $code($step(['task_id' => $t[4]->id])));

            // Single (article_id) is an explicit regenerate: allowed for a generated item, never for one in progress.
            self::assertNotSame(409, $code($step(['article_id' => $s['articles'][0]->id])));
            $single = $step(['article_id' => $s['articles'][5]->id])->assertMcpError(409);
            self::assertStringContainsString('ITEM_IN_PROGRESS', (string) $single->json('error.message'));
        });
        self::assertSame([], $writes, 'prompt.step_input must not write: '.implode(' | ', $writes));
    }

    /** The Desktop Agent writes its own unreviewed article again: same slug and keyword, new Meta Description, old body kept. */
    public function test_native_regenerate_replaces_its_own_meta_but_keeps_slug_and_the_old_body(): void
    {
        $scope = $this->seedEligibilityScope();
        [$task, $article] = [$scope['tasks'][8], $scope['articles'][8]];
        $article->forceFill(['review_status' => 'draft'])->saveQuietly();
        $context = new \App\Api\ExternalAgent\ExternalAgentContext(\App\Models\ExternalAgentConnection::query()->latest('id')->firstOrFail(), (int) $this->siteA1->id);
        $svc = app(\Omnichannel\Addons\ContentProjects\Services\ExternalAgent\NativeManagerGenerationService::class);
        $send = function (string $id, string $meta, array $extra = []) use ($svc, $context, $task): array {
            return $svc->submit($context, (int) $this->siteA1->id, $extra + [
                'task_id' => (int) $task->id, 'request_id' => $id, 'outline' => "## Section One\nGợi ý.", 'vocabulary' => "### Synonyms\n- a\n- b\n- c\n- d\n- e",
                'article_body' => 'Meta description: '.$meta."\n\n".$this->sampleArticleMarkdown(1100),
            ], (int) $this->ownerA->id);
        };
        $meta = fn (): string => (string) $article->articleMetas()->where('meta_key', 'seo_meta_description')->value('meta_value');
        foreach (['seo_meta_description', 'meta_description'] as $key) {
            $article->articleMetas()->updateOrCreate(['meta_key' => $key], ['meta_value' => 'Meta sai chủ đề']);
        }

        try {
            $send('nm-regen-0001', 'Meta đúng chủ đề');
            self::fail('A written item needs the explicit request');
        } catch (\RuntimeException $e) {
            self::assertStringStartsWith('ITEM_ALREADY_GENERATED', $e->getMessage());
        }
        self::assertSame('Meta sai chủ đề', $meta());

        self::assertSame('saved', $send('nm-regen-0002', 'Meta đúng chủ đề', ['regenerate_existing' => true])['status']);
        $fresh = $article->fresh();
        self::assertSame('Meta đúng chủ đề', $meta());
        self::assertSame('oct-item-8', $fresh->slug);
        self::assertStringContainsString('Section Two', (string) $fresh->body);
        self::assertSame('draft', $fresh->review_status);
        $kept = \Omnichannel\Addons\Content\Models\SeoArticleRevision::query()->where('article_id', $article->id)->get();
        self::assertSame(['<p>Written eight.</p>'], $kept->pluck('content')->all());

        // Restoring brings back the text with its own Meta Description; a revision without one leaves the current value.
        Schema::connection('omi_seo_ai')->dropIfExists('article_editor_sessions');
        (require base_path('../addons/content/database/migrations/2026_08_02_140100_create_article_editor_sessions_table.php'))->up();
        $revisions = app(\Omnichannel\Addons\Content\Services\SeoArticleRevisionService::class);
        $revisions->restoreRevisionToArticle($fresh, $kept[0]);
        self::assertSame(['<p>Written eight.</p>', 'Meta sai chủ đề', 'oct-item-8'], [$article->fresh()->body, $meta(), $article->fresh()->slug]);
        $kept[0]->forceFill(['seo_meta' => ['origin' => 'older revision']])->saveQuietly();
        $revisions->restoreRevisionToArticle($article->fresh(), $kept[0]->fresh());
        self::assertSame('Meta sai chủ đề', $meta());

        // The article of a rewrite is the live page: its Meta Description stays protected.
        $task->forceFill(['type' => SeoProjectTask::TYPE_REWRITE])->saveQuietly();
        // An item without its own keyword (only the old title in source_content) keeps the keyword the page targets.
        $article->articleMetas()->updateOrCreate(['meta_key' => 'seo_focus_keyword'], ['meta_value' => 'từ khóa đang nhắm']);
        $task->forceFill(['keyword' => null, 'source_content' => 'Tiêu đề cũ của bài'])->saveQuietly();
        $target = fn (): string => app(\Omnichannel\Addons\ContentProjects\Services\ContentProject\ContentProjectRewriteKeywordCanonicalizer::class)->selectTarget($task->fresh(), $article->fresh());
        self::assertSame('từ khóa đang nhắm', $target());
        $send('nm-regen-0003', 'Meta khác', ['regenerate_existing' => true]);
        self::assertSame('Meta sai chủ đề', $meta());
        self::assertSame('từ khóa đang nhắm', $article->articleMetas()->where('meta_key', 'seo_focus_keyword')->value('meta_value'));
        $task->forceFill(['keyword' => 'từ khóa của kế hoạch'])->saveQuietly();
        self::assertSame('từ khóa của kế hoạch', $target(), 'the keyword set on the item stays the authority');
        $task->forceFill(['keyword' => null])->saveQuietly();
        self::assertSame('Tiêu đề cũ của bài', app(\Omnichannel\Addons\ContentProjects\Services\ContentProject\ContentProjectRewriteKeywordCanonicalizer::class)->selectTarget($task->fresh(), new \Omnichannel\Addons\Content\Models\SeoArticle(['title' => 'Bài khác'])), 'an article without any keyword');
    }

    public function test_bulk_write_and_skip_with_pass_from_index_reverify_and_never_overwrite(): void
    {
        $s = $this->seedEligibilityScope();
        $key = $s['key'];
        $t = $s['tasks'];
        $fp = $this->seek($key, 0)['items_fingerprint'];
        $shell = $s['articles'][3];

        // Ahead of the checkpoint without pass_from_index: refused, nothing written.
        $this->mcp($key, 'article.result_write', $this->bulkWriteArgs($t[3], 3, 'req-ahead', $fp))->assertMcpError(409);
        // pass_from_index requires the fingerprint; a stale fingerprint is a conflict.
        $noFp = $this->bulkWriteArgs($t[3], 3, 'req-nofp', $fp, ['pass_from_index' => 0]);
        unset($noFp['bulk']['items_fingerprint']);
        $this->mcp($key, 'article.result_write', $noFp)->assertMcpError(422);
        $this->mcp($key, 'article.result_write', $this->bulkWriteArgs($t[3], 3, 'req-stalefp', str_repeat('0', 64), ['pass_from_index' => 0]))->assertMcpError(409);

        // The passed range changed after the seek (item 1 failed meanwhile): refused before any write.
        SeoProjectTask::query()->whereKey($t[1]->id)->update(['status' => 'failed']);
        $changed = $this->mcp($key, 'article.result_write', $this->bulkWriteArgs($t[3], 3, 'req-changed', $fp, ['pass_from_index' => 0]))->assertMcpError(409);
        self::assertStringContainsString('PASS_RANGE_CHANGED', (string) $changed->json('error.message'));
        self::assertStringContainsString('index 1', (string) $changed->json('error.message'));
        SeoProjectTask::query()->whereKey($t[1]->id)->update(['status' => 'reviewing']);
        self::assertSame('', (string) $shell->fresh()->body);
        self::assertSame('pending', $t[3]->fresh()->status);
        self::assertSame(0, PromptResult::query()->count());
        self::assertSame(0, ExternalAgentCheckpoint::query()->count());

        // Valid: write the shell item passing 0..2; checkpoint moves to 4 only after the full write.
        $args3 = $this->bulkWriteArgs($t[3], 3, 'req-shell', $fp, ['pass_from_index' => 0]);
        $ok = $this->mcp($key, 'article.result_write', $args3)->assertOk();
        self::assertSame('saved', $ok->json('result.structuredContent.status'), (string) $ok->getContent());
        self::assertSame((int) $shell->id, (int) $ok->json('result.structuredContent.article_id'));
        self::assertSame(4, $ok->json('result.structuredContent.checkpoint.next_index'));
        self::assertSame(3, $ok->json('result.structuredContent.checkpoint.last_processed_index'));
        self::assertSame('completed', $t[3]->fresh()->status);

        // Replay of the saved submission: the item is generated now, yet the replay is never blocked.
        $replay = $this->mcp($key, 'article.result_write', $args3)->assertOk();
        self::assertSame('already_saved', $replay->json('result.structuredContent.status'));
        self::assertFalse($replay->json('result.structuredContent.checkpoint.advanced'));

        // A generated item is never overwritten by Bulk without an explicit regenerate request.
        $a0 = $s['articles'][0];
        $over = $this->mcp($key, 'article.result_write', $this->bulkWriteArgs($t[0], 0, 'req-over', $fp))->assertMcpError(409);
        self::assertStringContainsString('ITEM_ALREADY_GENERATED', (string) $over->json('error.message'));
        self::assertSame('<p>Written zero.</p>', (string) $a0->fresh()->body);
        $regen = $this->mcp($key, 'article.result_write', $this->bulkWriteArgs($t[0], 0, 'req-regen', $fp, [], ['regenerate_existing' => true]))->assertOk();
        self::assertSame('saved', $regen->json('result.structuredContent.status'), (string) $regen->getContent());
        self::assertSame(2, (int) $a0->fresh()->document_version);
        self::assertSame(4, $regen->json('result.structuredContent.checkpoint.next_index'), 'Regenerate behind the checkpoint never moves it');

        // regenerate_existing never bypasses an item in progress (nor the version lock).
        $busy = $this->mcp($key, 'article.result_write', $this->bulkWriteArgs($t[5], 5, 'req-busy', $fp, ['pass_from_index' => 4], ['regenerate_existing' => true]))->assertMcpError(409);
        self::assertStringContainsString('ITEM_IN_PROGRESS', (string) $busy->json('error.message'));
        self::assertSame('<p>Old five.</p>', (string) $s['articles'][5]->fresh()->body);

        // Failed with an Article: retry allowed, protected by expected_document_version.
        $this->mcp($key, 'article.result_write', $this->bulkWriteArgs($t[4], 4, 'req-failed-v', $fp, [], ['expected_document_version' => 7]))->assertMcpError(409);
        self::assertSame('<p>Partial four.</p>', (string) $s['articles'][4]->fresh()->body);
        $failedOk = $this->mcp($key, 'article.result_write', $this->bulkWriteArgs($t[4], 4, 'req-failed', $fp))->assertOk();
        self::assertSame(5, $failedOk->json('result.structuredContent.checkpoint.next_index'));

        // In progress: never skipped automatically; only an explicit user decision skips it.
        $skip = fn (int $i, array $extra = []) => $this->mcp($key, 'project.item_skip', array_merge([
            'object_type' => 'month', 'object_id' => '2026-10', 'index' => $i, 'task_id' => $t[$i]->id, 'items_fingerprint' => $fp,
        ], $extra));
        $refused = $skip(5, ['reason' => 'in_progress_elsewhere'])->assertMcpError(409);
        self::assertStringContainsString('ITEM_IN_PROGRESS', (string) $refused->json('error.message'));
        self::assertSame(5, (int) ExternalAgentCheckpoint::query()->sole()->next_index);
        $confirmed = $skip(5, ['reason' => 'user_decided', 'confirm_user_decision' => true])->assertOk();
        self::assertTrue($confirmed->json('result.structuredContent.user_confirmed'));
        self::assertSame('in_progress', $confirmed->json('result.structuredContent.eligibility.state'));
        self::assertSame(6, $confirmed->json('result.structuredContent.checkpoint.next_index'));
        $skip(6, ['confirm_user_decision' => true])->assertOk();
        $blocked = $skip(7, ['reason' => 'blocked: generation_blocked'])->assertOk();
        self::assertSame('blocked', $blocked->json('result.structuredContent.eligibility.state'));

        // Scope whose rest is generated: one skip with pass_from_index closes it.
        $end = $this->seek($key, 8);
        self::assertSame('end', $end['scan']['stop_reason']);
        $close = $skip(9, ['reason' => 'already_generated', 'pass_from_index' => $end['scan']['pass_from_index']])->assertOk();
        self::assertSame(10, $close->json('result.structuredContent.checkpoint.next_index'));
        self::assertSame(10, (int) ExternalAgentCheckpoint::query()->sole()->next_index);
        self::assertSame((int) $s['articles'][9]->document_version, (int) $s['articles'][9]->fresh()->document_version);

        // Another tenant cannot seek, write or skip in this scope.
        $other = app(ExternalAgentConnectionManager::class)
            ->create('B', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->ownerB->id, (int) $this->ownerB->id);
        $this->mcp($other['raw_key'], 'project.object_item', ['object_type' => 'project', 'object_id' => (string) $s['project']->id, 'index' => 0, 'seek' => 'next_eligible'])->assertMcpError(403);
        $foreign = $this->mcp($other['raw_key'], 'project.item_skip', ['object_type' => 'project', 'object_id' => (string) $s['project']->id, 'index' => 0, 'task_id' => $t[0]->id]);
        self::assertContains($foreign->json('error.data.http_status'), [403, 404]);
    }

    public function test_pass_range_changed_after_body_saved_keeps_result_but_not_checkpoint(): void
    {
        $s = $this->seedEligibilityScope();
        $key = $s['key'];
        $t = $s['tasks'];
        $fp = $this->seek($key, 0)['items_fingerprint'];

        // The internal Generator picks item 1 up while this write is persisting (after the pre-check).
        $flip = true;
        PromptResult::creating(static function () use (&$flip, $t): void {
            if ($flip) {
                $flip = false;
                SeoProjectTask::query()->whereKey($t[1]->id)->update(['status' => 'writing']);
            }
        });
        $res = $this->mcp($key, 'article.result_write', $this->bulkWriteArgs($t[3], 3, 'req-race', $fp, ['pass_from_index' => 0]))->assertOk();
        self::assertSame('saved', $res->json('result.structuredContent.status'), (string) $res->getContent());
        self::assertFalse($res->json('result.structuredContent.checkpoint.advanced'));
        self::assertSame(0, $res->json('result.structuredContent.checkpoint.next_index'));
        self::assertSame(1, $res->json('result.structuredContent.checkpoint.pass_blocked.index'));
        self::assertSame('completed', $t[3]->fresh()->status);
        self::assertSame(0, ExternalAgentCheckpoint::query()->count());

        // Next seek stops at the in-progress item; once it is done, item 3 is passed as generated.
        self::assertSame('in_progress', $this->seek($key, 0)['scan']['stop_reason']);
        SeoProjectTask::query()->whereKey($t[1]->id)->update(['status' => 'reviewing']);
        $next = $this->seek($key, 0);
        self::assertSame(4, $next['scan']['stop_index']);
        self::assertSame(4, $next['scan']['passed_count']);
    }

    public function test_bulk_partial_write_recovers_even_though_item_now_looks_generated_but_not_when_in_progress(): void
    {
        $s = $this->seedEligibilityScope();
        $key = $s['key'];
        $t = $s['tasks'];
        $fp = $this->seek($key, 0)['items_fingerprint'];
        $args = $this->bulkWriteArgs($t[3], 3, 'req-partial-bulk', $fp, ['pass_from_index' => 0]);

        $this->failHistoryInsertOnce();
        $this->mcp($key, 'article.result_write', $args)->assertMcpError(500);
        $shell = $s['articles'][3]->fresh();
        self::assertNotSame('', (string) $shell->body, 'Body persisted by the partial write');
        self::assertSame(0, ExternalAgentCheckpoint::query()->count(), 'Checkpoint never moves on a partial write');
        self::assertSame('generated', \Omnichannel\Addons\ContentProjects\Services\ExternalAgent\ExternalAgentItemEligibility::classify((int) $t[3]->id)['state']);

        // The internal Generator took the item meanwhile: recovery waits, nothing is changed.
        SeoProjectTask::query()->whereKey($t[3]->id)->update(['status' => 'writing']);
        $busy = $this->mcp($key, 'article.result_write', $args)->assertMcpError(409);
        self::assertStringContainsString('ITEM_IN_PROGRESS', (string) $busy->json('error.message'));
        self::assertSame((int) $shell->document_version, (int) $shell->fresh()->document_version);
        SeoProjectTask::query()->whereKey($t[3]->id)->update(['status' => 'pending']);

        // Same request_id + payload finishes the write (no re-publish) and only then advances the checkpoint.
        $done = $this->mcp($key, 'article.result_write', $args)->assertOk();
        self::assertSame('saved', $done->json('result.structuredContent.status'), (string) $done->getContent());
        self::assertSame((int) $shell->document_version, (int) $done->json('result.structuredContent.document_version'));
        self::assertSame(4, $done->json('result.structuredContent.checkpoint.next_index'));
        self::assertSame(1, PromptResult::query()->where('correlation_id', 'req-partial-bulk')->count());
        self::assertSame('completed', $t[3]->fresh()->status);
    }

    public function test_single_final_submit_is_refused_while_owning_task_is_in_progress(): void
    {
        $s = $this->seedEligibilityScope();
        $article = $s['articles'][5];
        $res = $this->mcp($s['key'], 'article.result_write', [
            'request_id' => 'req-single-busy',
            'result_target' => ['article_id' => $article->id],
            'outline' => "## A\nB.", 'vocabulary' => "### S\n- a",
            'article_body' => $this->sampleArticleMarkdown(1100),
            'expected_document_version' => 1,
        ])->assertMcpError(409);
        self::assertStringContainsString('ITEM_IN_PROGRESS', (string) $res->json('error.message'));
        self::assertSame('<p>Old five.</p>', (string) $article->fresh()->body);

        // Single regenerate of a generated Article stays allowed (no bulk, no regenerate flag needed).
        $ok = $this->mcp($s['key'], 'article.result_write', [
            'request_id' => 'req-single-ok',
            'result_target' => ['article_id' => $s['articles'][0]->id],
            'outline' => "## A\nB.", 'vocabulary' => "### S\n- a",
            'article_body' => $this->sampleArticleMarkdown(1100),
            'expected_document_version' => 1,
        ])->assertOk();
        self::assertSame('saved', $ok->json('result.structuredContent.status'), (string) $ok->getContent());
        self::assertNull($ok->json('result.structuredContent.checkpoint'));
    }

    private function sampleArticleMarkdown(int $words): string
    {
        $chunk = 'This is a comprehensive SEO article section covering technical optimization, structured headings, and semantic clarity. ';
        $repeat = max(1, (int) ceil($words / 16));

        return "## Section One\n\n".str_repeat($chunk, (int) ceil($repeat / 2))
            ."\n\n## Section Two\n\n".str_repeat($chunk, (int) ceil($repeat / 2));
    }

    private function createPromptResultsTable(): void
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
    private function seedWritingPromptBinding(int $promptId = self::WRITING_PROMPT_ID): void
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
            ['id' => self::WRITING_PROMPT_ID],
            ['name' => 'Paid Writing', 'hook_key' => 'article.content.generate', 'markdown_content' => 'x'],
        );
        app(\Omnichannel\Addons\Seo\Services\SeoCreateArticleSettingsService::class)
            ->savePromptHookBindings(['article.content.generate' => $promptId]);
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
                $table->boolean('is_system')->default(false);
                $table->timestamps();
                $table->softDeletes();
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
