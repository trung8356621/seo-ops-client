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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Omnichannel\Addons\AiPrompt\Models\PromptResult;
use Omnichannel\Addons\AiPrompt\Models\SeoPromptResultLink;
use Omnichannel\Addons\AiPrompt\Models\SeoTask;
use Omnichannel\Addons\AiPrompt\PromptHooks\Provider\PromptProviderAdapter;
use Omnichannel\Addons\AiPrompt\PromptHooks\Provider\PromptProviderCapabilities;
use Omnichannel\Addons\AiPrompt\PromptHooks\Provider\PromptProviderResponse;
use Omnichannel\Addons\AiPrompt\PromptHooks\Provider\PromptStructuredStrategy;
use Omnichannel\Addons\AiPrompt\PromptHooks\Runtime\RenderedPromptRequest;
use Omnichannel\Addons\AiPrompt\Services\PromptTestPublishService;
use Omnichannel\Addons\AiPrompt\Services\TaskWorkflowTestRunner;
use Omnichannel\Addons\Content\Models\SeoArticle;
use Omnichannel\Addons\Content\Models\SeoFaq;
use Omnichannel\Addons\ContentProjects\Models\SeoProject;
use Omnichannel\Addons\ContentProjects\Models\SeoProjectTask;
use Omnichannel\Addons\ContentProjects\Services\ExternalAgent\ExternalAgentGenerationInputService;
use Omnichannel\Addons\ContentProjects\Services\ExternalAgent\ExternalAgentSpecializedFeatureService;
use Omnichannel\Addons\ContentProjects\Support\SpecializedWorkflow\FaqOutlineRequestInstruction;
use Omnichannel\Addons\Seo\Services\SeoCreateArticleSettingsService;
use Tests\Feature\Api\Concerns\ExternalAgentSeoSchema;
use Tests\TestCase;

/**
 * External Agent — Specialized features (Featured Snippet / FAQ / Meta Description), Single Final Submit.
 * No Model API is ever called: the hook provider adapter is replaced by a recorder that fails the test.
 */
final class ExternalAgentSpecializedFeaturesMcpTest extends TestCase
{
    use ExternalAgentSeoSchema;

    private const FAQ_PROMPT_ID = 6;

    private const FS_PROMPT_ID = 7;

    private const META_PROMPT_ID = 13;

    private const META_TEXT = 'Balo laptop chống nước bền đẹp, nhiều ngăn tiện lợi, phù hợp dân văn phòng và sinh viên.';

    public static int $providerCalls = 0;

    private User $owner;

    private Site $site;

    private SeoProject $project;

    private SeoProjectTask $task;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Feature\Api\Concerns\McpAssertions::register();
        $this->withoutMiddleware(EnsureApplicationInstalled::class);
        $this->bootSchemas();
        $this->bootExtraSchemas();

        $this->app->bind(
            \Omnichannel\Addons\Agent\Automation\Contracts\ActionExecutionLoggerContract::class,
            \Omnichannel\Addons\Agent\Automation\Runtime\ActionExecutionLogger::class,
        );
        $this->app->bind(
            \Omnichannel\Addons\Agent\Automation\Contracts\AutomationEventDispatcher::class,
            \Omnichannel\Addons\Agent\Automation\Events\LoggingAutomationEventDispatcher::class,
        );
        $publishService = app(PromptTestPublishService::class);
        $publishService->interceptBodyWriteForTests(static fn (array $i, array $s, callable $w): array => $w());
        $publishService->interceptSeoMetaWriteForTests(static fn (array $i, array $s, callable $w): array => $w());
        $this->app->instance(PromptTestPublishService::class, $publishService);

        // Prompt-hook runtime bindings production registers in SeoContentAiServiceProvider.
        $this->app->singleton(\Omnichannel\Addons\AiPrompt\PromptHooks\Runtime\PromptBudgetStore::class, \Omnichannel\Addons\AiPrompt\PromptHooks\Runtime\InMemoryPromptBudgetStore::class);
        $this->app->singleton(\Omnichannel\Addons\AiPrompt\PromptHooks\Runtime\PromptHookBudgetGuard::class, fn ($app) => new \Omnichannel\Addons\AiPrompt\PromptHooks\Runtime\InMemoryPromptHookBudgetGuard(
            $app->make(\Omnichannel\Addons\AiPrompt\PromptHooks\Runtime\PromptBudgetStore::class),
        ));
        $this->app->singleton(\Omnichannel\Addons\AiPrompt\PromptHooks\Provider\PromptCostEstimator::class, \Omnichannel\Addons\AiPrompt\PromptHooks\Provider\ConfigPromptCostEstimator::class);
        $this->app->singleton(\Omnichannel\Addons\AiPrompt\PromptHooks\Contracts\PromptOutputContractCatalog::class, fn () => new \Omnichannel\Addons\AiPrompt\PromptHooks\Contracts\PromptOutputContractCatalog(
            \Omnichannel\Addons\AiPrompt\PromptHooks\Contracts\PromptOutputContractCatalog::defaultDirectory(),
        ));

        // Any provider call = an internal Model API call → the test fails.
        self::$providerCalls = 0;
        $this->app->singleton(PromptProviderAdapter::class, static fn () => new class implements PromptProviderAdapter
        {
            public function capabilities(): PromptProviderCapabilities
            {
                return new PromptProviderCapabilities(textGeneration: true, jsonMode: true, nativeStructuredOutput: false);
            }

            public function generate(RenderedPromptRequest $request, PromptStructuredStrategy $strategy): PromptProviderResponse
            {
                ExternalAgentSpecializedFeaturesMcpTest::$providerCalls++;
                throw new \LogicException('Model API must never be called by External Agent flows.');
            }
        });

        $this->seedWritingPromptBinding();
        $this->seedSpecializedPrompts();

        $this->owner = User::query()->create([
            'name' => 'Owner', 'email' => 'spec-'.uniqid('', true).'@example.test',
            'password' => Hash::make('password'), 'role' => User::ROLE_OWNER, 'status' => User::STATUS_NORMAL,
        ]);
        $this->site = Site::query()->forceCreate([
            'id' => 301, 'user_id' => $this->owner->id, 'domain' => 'balo.test', 'status' => 'active', 'ssl' => true,
        ]);
        $this->project = SeoProject::query()->create([
            'site_id' => $this->site->id, 'user_id' => $this->owner->id, 'name' => 'Sep 2026',
            'month' => '2026-09-01', 'kind' => SeoProject::KIND_MONTHLY, 'status' => SeoProject::STATUS_PENDING,
        ]);
        $this->task = SeoProjectTask::query()->create([
            'project_id' => $this->project->id, 'site_id' => $this->site->id, 'user_id' => $this->owner->id,
            'type' => SeoProjectTask::TYPE_CREATE, 'post_type' => SeoProjectTask::POST_TYPE_POST,
            'keyword' => 'balo laptop chống nước', 'title' => 'Balo laptop chống nước tốt nhất',
            'status' => SeoProjectTask::STATUS_PENDING,
        ]);
        $this->key = app(ExternalAgentConnectionManager::class)
            ->create('Agent', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->owner->id, (int) $this->owner->id)['raw_key'];
    }

    protected function tearDown(): void
    {
        self::assertSame(0, self::$providerCalls, 'An internal Model API call was attempted.');
        parent::tearDown();
    }

    // -----------------------------------------------------------------------------------------
    // Activation
    // -----------------------------------------------------------------------------------------

    public function test_workflow_without_specialized_nodes_keeps_the_accepted_contract(): void
    {
        $this->configureWorkflow([]);

        $item = $this->tool('project.object_item', ['object_type' => 'month', 'object_id' => '2026-09', 'index' => 0])->assertOk();
        $sf = $item->json('result.structuredContent.specialized_features');
        self::assertFalse($sf['any_required']);
        foreach (['featured_snippet', 'faq', 'meta_description'] as $f) {
            self::assertFalse($sf[$f]['required'], $f);
            self::assertSame('not_requested', $sf[$f]['decision'], $f);
        }

        // A specialized result that the workflow does not require is refused before any write.
        $before = $this->dbSnapshot();
        $this->write('req-none-1', ['specialized' => ['faq' => ['status' => 'completed', 'output' => $this->faqJson()]]])
            ->assertMcpError(422);
        self::assertSame($before, $this->dbSnapshot());

        // Without specialized → saved exactly as before.
        $res = $this->write('req-none-2')->assertOk();
        self::assertSame('saved', $res->json('result.structuredContent.status'));
        self::assertSame('not_requested', $res->json('result.structuredContent.specialized.faq.status'));
        self::assertSame(0, SeoFaq::query()->count());
        self::assertSame(SeoProjectTask::STATUS_COMPLETED, $this->task->fresh()->status);
        self::assertSame(1, ExternalAgentCheckpoint::query()->value('next_index'));
    }

    public function test_flags_off_means_no_specialized_step_even_with_workflow_nodes(): void
    {
        $this->configureWorkflow(['faq', 'featured_snippet', 'meta_description'], flags: false);
        $sf = $this->tool('project.object_item', ['object_type' => 'month', 'object_id' => '2026-09', 'index' => 0])
            ->json('result.structuredContent.specialized_features');
        self::assertFalse($sf['any_required']);
        self::assertSame('legacy', $sf['faq']['decision']);
    }

    public function test_outline_input_gets_faq_slot_request_only_when_faq_is_required(): void
    {
        $service = app(ExternalAgentGenerationInputService::class);
        $method = new \ReflectionMethod($service, 'withFaqOutlineRequest');

        $this->configureWorkflow(['featured_snippet']);
        self::assertSame(['input' => 'Base'], $method->invoke($service, ['input' => 'Base']));

        $this->configureWorkflow(['faq']);
        $out = $method->invoke($service, ['input' => 'Base']);
        self::assertStringContainsString(FaqOutlineRequestInstruction::TEXT, $out['input']);
        self::assertSame($out, $method->invoke($service, $out), 'idempotent');

        config(['specialized-workflow.faq_enabled' => false]);
        self::assertSame(['input' => 'Base'], $method->invoke($service, ['input' => 'Base']));
    }

    // -----------------------------------------------------------------------------------------
    // FAQ only
    // -----------------------------------------------------------------------------------------

    public function test_faq_only_compile_validate_persist_history_and_idempotency(): void
    {
        $this->configureWorkflow(['faq']);
        $sf = $this->tool('project.object_item', ['object_type' => 'month', 'object_id' => '2026-09', 'index' => 0])
            ->json('result.structuredContent.specialized_features');
        self::assertTrue($sf['faq']['required']);
        self::assertFalse($sf['featured_snippet']['required']);
        self::assertFalse($sf['meta_description']['required']);

        // Compile is read-only and returns only the required prompts.
        $before = $this->dbSnapshot();
        $this->tool('prompt.step_input', ['step' => 'featured_snippet', 'task_id' => $this->task->id, 'article_body' => $this->body()])
            ->assertMcpError(422);
        $compiled = $this->tool('prompt.step_input', ['step' => 'post_snippet', 'task_id' => $this->task->id, 'article_body' => $this->body()])
            ->assertOk()->json('result.structuredContent');
        self::assertSame($before, $this->dbSnapshot(), 'step_input must not write');
        self::assertFalse($compiled['mutated']);
        self::assertSame(['faq'], array_keys($compiled['prompts']));
        self::assertSame(self::FAQ_PROMPT_ID, $compiled['prompts']['faq']['prompt_id']);
        self::assertStringContainsString('Tạo FAQ cho Balo laptop chống nước tốt nhất', $compiled['prompts']['faq']['compiled_prompt']);
        self::assertStringContainsString('FAQ_JSON_OUTPUT_CONTRACT_V1', $compiled['prompts']['faq']['compiled_prompt']);
        self::assertSame($sf['fingerprint'], $compiled['specialized_features_fingerprint']);

        // Missing / invalid → 422, nothing written, checkpoint untouched.
        $this->write('req-faq-missing')->assertMcpError(422);
        $this->write('req-faq-bad', ['specialized' => ['faq' => ['status' => 'completed', 'output' => 'not json']]])->assertMcpError(422);
        $this->write('req-faq-nostatus', ['specialized' => ['faq' => ['output' => $this->faqJson()]]])->assertMcpError(422);
        $this->write('req-faq-fp', ['specialized' => ['faq' => ['status' => 'completed', 'output' => $this->faqJson()]], 'specialized_features_fingerprint' => 'stale'])
            ->assertMcpError(409);
        self::assertSame($before, $this->dbSnapshot());

        $res = $this->write('req-faq-ok', [
            'specialized' => ['faq' => ['status' => 'completed', 'output' => $this->faqJson()]],
            'specialized_features_fingerprint' => $sf['fingerprint'],
        ])->assertOk()->json('result.structuredContent');
        self::assertSame('saved', $res['status']);
        self::assertSame('generated', $res['specialized']['faq']['status']);
        self::assertSame(2, SeoFaq::query()->where('article_id', $res['article_id'])->count());
        self::assertStringContainsString('[omi_faq]', (string) SeoArticle::query()->find($res['article_id'])->body);
        self::assertSame(SeoProjectTask::STATUS_COMPLETED, $this->task->fresh()->status);
        self::assertSame(1, ExternalAgentCheckpoint::query()->value('next_index'));

        $faqHistory = PromptResult::query()->where('correlation_id', 'req-faq-ok:faq')->first();
        self::assertSame('article.faq.generate', $faqHistory->canonical_prompt_key);
        self::assertSame(self::FAQ_PROMPT_ID, (int) $faqHistory->prompt_id);
        self::assertSame('valid', $faqHistory->input_snapshot['faq_result_status']);
        self::assertTrue(SeoPromptResultLink::query()->where('prompt_result_id', $faqHistory->id)->where('source', 'article_faq_generate')->exists());
        self::assertSame('generated', PromptResult::query()->where('correlation_id', 'req-faq-ok')->first()->input_snapshot['specialized']['faq']['status']);

        // Idempotent replay: no duplicate FAQ, history or version.
        $version = (int) SeoArticle::query()->find($res['article_id'])->document_version;
        $counts = [PromptResult::query()->count(), SeoFaq::query()->count()];
        $replay = $this->write('req-faq-ok', [
            'specialized' => ['faq' => ['status' => 'completed', 'output' => $this->faqJson()]],
            'specialized_features_fingerprint' => $sf['fingerprint'],
        ])->assertOk();
        self::assertSame('already_saved', $replay->json('result.structuredContent.status'));
        self::assertSame($counts, [PromptResult::query()->count(), SeoFaq::query()->count()]);
        self::assertSame($version, (int) SeoArticle::query()->find($res['article_id'])->document_version);

        // Same request_id, different specialized result → conflict.
        $this->write('req-faq-ok', ['specialized' => ['faq' => ['status' => 'failed', 'error' => 'x']]])->assertMcpError(409);
    }

    public function test_faq_executed_but_empty_or_failed_is_recorded_not_treated_as_missing(): void
    {
        $this->configureWorkflow(['faq']);
        $res = $this->write('req-faq-empty', ['specialized' => ['faq' => ['status' => 'completed', 'output' => ['faqs' => []]]]])
            ->assertOk()->json('result.structuredContent');
        self::assertSame('empty', $res['specialized']['faq']['status']);
        self::assertSame(0, SeoFaq::query()->count());
        self::assertSame('empty', PromptResult::query()->where('correlation_id', 'req-faq-empty:faq')->first()->input_snapshot['faq_result_status'] ?? null);

        $article = SeoArticle::query()->find($res['article_id']);
        $failed = $this->write('req-faq-failed', [
            'result_target' => ['task_id' => $this->task->id, 'article_id' => $article->id],
            'expected_document_version' => (int) $article->document_version,
            'specialized' => ['faq' => ['status' => 'failed', 'error' => 'model timeout']],
            'bulk' => null,
        ])->assertOk()->json('result.structuredContent');
        self::assertSame('failed', $failed['specialized']['faq']['status']);
        self::assertSame('failed', PromptResult::query()->where('correlation_id', 'req-faq-failed:faq')->value('status'));
    }

    // -----------------------------------------------------------------------------------------
    // FS only / Meta only
    // -----------------------------------------------------------------------------------------

    public function test_featured_snippet_only(): void
    {
        $this->configureWorkflow(['featured_snippet']);
        $before = $this->dbSnapshot();
        $compiled = $this->tool('prompt.step_input', ['step' => 'featured_snippet', 'task_id' => $this->task->id, 'article_body' => $this->body()])
            ->assertOk()->json('result.structuredContent.prompts.featured_snippet');
        self::assertStringContainsString('Featured Snippet cho balo laptop chống nước', $compiled['compiled_prompt']);
        $this->tool('prompt.step_input', ['step' => 'post_snippet', 'task_id' => $this->task->id, 'article_body' => $this->body()])
            ->assertMcpError(422);
        self::assertSame($before, $this->dbSnapshot());

        $res = $this->write('req-fs', ['specialized' => ['featured_snippet' => ['status' => 'completed', 'output' => "**Balo laptop chống nước** là balo có lớp vải phủ PU giúp bảo vệ laptop."]]])
            ->assertOk()->json('result.structuredContent');
        self::assertSame('applied', $res['specialized']['featured_snippet']['status']);
        $body = (string) SeoArticle::query()->find($res['article_id'])->body;
        self::assertSame(1, substr_count($body, 'data-omi-featured-snippet="phase2"'));
        $history = PromptResult::query()->where('correlation_id', 'req-fs:featured_snippet')->first();
        self::assertSame(self::FS_PROMPT_ID, (int) $history->prompt_id);
        self::assertTrue(SeoPromptResultLink::query()->where('prompt_result_id', $history->id)->where('source', 'article_featured_snippet_generate')->exists());
    }

    public function test_meta_description_only(): void
    {
        $this->configureWorkflow(['meta_description']);
        $compiled = $this->tool('prompt.step_input', ['step' => 'post_snippet', 'task_id' => $this->task->id, 'article_body' => $this->body()])
            ->assertOk()->json('result.structuredContent.prompts');
        self::assertSame(['meta_description'], array_keys($compiled));
        self::assertStringContainsString('Title: Balo laptop chống nước tốt nhất', $compiled['meta_description']['compiled_prompt']);

        $this->write('req-meta-short', ['specialized' => ['meta_description' => ['status' => 'completed', 'output' => 'quá ngắn']]])
            ->assertMcpError(422);

        $res = $this->write('req-meta', ['specialized' => ['meta_description' => ['status' => 'completed', 'output' => self::META_TEXT]]])
            ->assertOk()->json('result.structuredContent');
        self::assertSame('applied', $res['specialized']['meta_description']['status']);
        self::assertSame(self::META_TEXT, SeoArticle::query()->find($res['article_id'])->articleMetas()->where('meta_key', 'seo_meta_description')->value('meta_value'));
        self::assertTrue(SeoPromptResultLink::query()->where('source', 'prompt_hook')->where('workflow_step_title', 'Gen description')->exists());
    }

    // -----------------------------------------------------------------------------------------
    // All three + partial write recovery + checkpoint
    // -----------------------------------------------------------------------------------------

    public function test_all_three_partial_write_recovery_and_checkpoint(): void
    {
        $this->configureWorkflow(['featured_snippet', 'faq', 'meta_description']);
        $sf = $this->tool('project.object_item', ['object_type' => 'month', 'object_id' => '2026-09', 'index' => 0])
            ->json('result.structuredContent.specialized_features');
        self::assertTrue($sf['any_required']);

        $this->tool('prompt.step_input', ['step' => 'post_snippet', 'task_id' => $this->task->id, 'article_body' => $this->body()])
            ->assertMcpError(422); // featured_snippet output required first
        $prompts = $this->tool('prompt.step_input', [
            'step' => 'post_snippet', 'task_id' => $this->task->id, 'article_body' => $this->body(), 'featured_snippet' => $this->fsOutput(),
        ])->assertOk()->json('result.structuredContent.prompts');
        self::assertSame(['faq', 'meta_description'], array_keys($prompts));
        // FAQ reads the body after the Featured Snippet (internal order). post_content is capped at 8000
        // chars like the internal builder, so prove it on a body short enough to keep the appended snippet.
        $short = $this->tool('prompt.step_input', [
            'step' => 'post_snippet', 'task_id' => $this->task->id, 'article_body' => $this->body(12), 'featured_snippet' => $this->fsOutput(),
        ])->assertOk()->json('result.structuredContent.prompts.faq.compiled_prompt');
        self::assertStringContainsString('lớp vải phủ PU', $short);

        $payload = [
            'specialized' => [
                'featured_snippet' => ['status' => 'completed', 'output' => $this->fsOutput()],
                'faq' => ['status' => 'completed', 'output' => $this->faqJson()],
                'meta_description' => ['status' => 'completed', 'output' => self::META_TEXT],
            ],
            'specialized_features_fingerprint' => $sf['fingerprint'],
        ];

        // FAQ persistence fails once after body + FS were committed.
        $fail = true;
        $this->failFaqInsertOnce($fail);

        $first = $this->write('req-all', $payload);
        $first->assertMcpError(409);
        $articleId = (int) $this->task->fresh()->article_id;
        self::assertGreaterThan(0, $articleId, 'body kept for recovery');
        $article = SeoArticle::query()->find($articleId);
        self::assertSame(1, substr_count((string) $article->body, 'data-omi-featured-snippet'));
        self::assertSame(0, SeoFaq::query()->count());
        self::assertNotSame(SeoProjectTask::STATUS_COMPLETED, $this->task->fresh()->status);
        self::assertSame(0, ExternalAgentCheckpoint::query()->count(), 'checkpoint must not move');
        self::assertNull(PromptResult::query()->where('correlation_id', 'req-all')->first(), 'no receipt yet');

        // Retry the identical submission → only the missing steps run.
        $fail = false;
        $res = $this->write('req-all', $payload)->assertOk()->json('result.structuredContent');
        self::assertSame('saved', $res['status']);
        self::assertTrue($res['specialized']['featured_snippet']['replayed'] ?? false);
        self::assertSame('generated', $res['specialized']['faq']['status']);
        self::assertSame('applied', $res['specialized']['meta_description']['status']);
        $article = SeoArticle::query()->find($articleId);
        self::assertSame(1, substr_count((string) $article->body, 'data-omi-featured-snippet'));
        self::assertSame(2, SeoFaq::query()->where('article_id', $articleId)->count());
        self::assertSame(SeoProjectTask::STATUS_COMPLETED, $this->task->fresh()->status);
        self::assertSame(1, ExternalAgentCheckpoint::query()->value('next_index'));
        foreach (['featured_snippet', 'faq', 'meta_description'] as $f) {
            self::assertSame(1, PromptResult::query()->where('correlation_id', 'req-all:'.$f)->count(), $f);
        }
        self::assertSame(1, PromptResult::query()->where('correlation_id', 'req-all')->count());

        // Replay after completion: nothing duplicated.
        $snap = $this->dbSnapshot();
        self::assertSame('already_saved', $this->write('req-all', $payload)->assertOk()->json('result.structuredContent.status'));
        self::assertSame($snap['faqs'], $this->dbSnapshot()['faqs']);
        self::assertSame($snap['prompt_results'], $this->dbSnapshot()['prompt_results']);
    }

    public function test_partial_write_then_user_edit_is_never_overwritten(): void
    {
        $this->configureWorkflow(['featured_snippet', 'faq']);
        $payload = ['specialized' => [
            'featured_snippet' => ['status' => 'completed', 'output' => $this->fsOutput()],
            'faq' => ['status' => 'completed', 'output' => $this->faqJson()],
        ]];
        $fail = true;
        $this->failFaqInsertOnce($fail);
        $this->write('req-edit', $payload)->assertMcpError(409);

        $article = SeoArticle::query()->find((int) $this->task->fresh()->article_id);
        $article->update(['body' => '<p>User edited body.</p>']);
        $fail = false;
        $this->write('req-edit', $payload)->assertMcpError(409);
        self::assertSame('<p>User edited body.</p>', $article->fresh()->body);
        self::assertSame(0, SeoFaq::query()->count());
        self::assertSame(0, ExternalAgentCheckpoint::query()->count());
    }

    // -----------------------------------------------------------------------------------------
    // Single regenerate / CTA purity / runner skip / prompt.get
    // -----------------------------------------------------------------------------------------

    public function test_single_regenerate_uses_owning_task_workflow_and_never_touches_checkpoint(): void
    {
        $this->configureWorkflow(['faq']);
        $article = SeoArticle::query()->create([
            'site_id' => $this->site->id, 'title' => 'Old', 'slug' => 'old', 'post_type' => 'post',
            'status' => 'draft', 'language' => 'vi', 'body' => '<p>Old body</p>', 'document_version' => 1,
        ]);
        $this->task->forceFill(['article_id' => $article->id])->save();

        $sf = $this->tool('article.single', ['article_id' => $article->id])->assertOk()
            ->json('result.structuredContent.specialized_features');
        self::assertTrue($sf['faq']['required']);

        $res = $this->tool('article.result_write', [
            'request_id' => 'req-single',
            'result_target' => ['article_id' => $article->id],
            'outline' => $this->outline(), 'vocabulary' => $this->vocab(), 'article_body' => $this->body(),
            'expected_document_version' => 1,
            'specialized' => ['faq' => ['status' => 'completed', 'output' => $this->faqJson()]],
            'specialized_features_fingerprint' => $sf['fingerprint'],
        ])->assertOk()->json('result.structuredContent');
        self::assertSame('saved', $res['status']);
        self::assertNull($res['checkpoint']);
        self::assertSame(0, ExternalAgentCheckpoint::query()->count());
        self::assertSame(2, SeoFaq::query()->where('article_id', $article->id)->count());

        // Standalone article (no Content Project task) → no specialized step (Editor regenerate path).
        $standalone = SeoArticle::query()->create([
            'site_id' => $this->site->id, 'title' => 'Alone', 'slug' => 'alone', 'post_type' => 'post',
            'status' => 'draft', 'language' => 'vi', 'body' => '<p>x</p>', 'document_version' => 1,
        ]);
        $alone = $this->tool('article.single', ['article_id' => $standalone->id])->json('result.structuredContent.specialized_features');
        self::assertSame('no_content_project_task', $alone['source']);
        self::assertFalse($alone['any_required']);
    }

    public function test_dry_run_compile_and_rejection_never_register_blank_cta_types(): void
    {
        $this->configureWorkflow(['faq']);
        $bodyWithCta = $this->body()."\n\nGọi ngay [[cta:phone]] để được tư vấn.";
        $siteMeta = fn (): array => DB::table('site_meta')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $before = $siteMeta();

        $this->tool('prompt.step_input', ['step' => 'post_snippet', 'task_id' => $this->task->id, 'article_body' => $bodyWithCta])->assertOk();
        $this->write('req-cta-missing', ['article_body' => $bodyWithCta])->assertMcpError(422);
        self::assertSame($before, $siteMeta(), 'read / rejected paths must not touch the Site CTA configuration');

        // Real publish keeps registering the blank CTA type (unchanged business behaviour).
        $this->write('req-cta-ok', ['article_body' => $bodyWithCta, 'specialized' => ['faq' => ['status' => 'completed', 'output' => $this->faqJson()]]])->assertOk();
        self::assertNotSame($before, $siteMeta());
    }

    public function test_runner_skips_generic_execution_only_when_specialized_integration_owns_the_hook(): void
    {
        $runner = (new \ReflectionClass(TaskWorkflowTestRunner::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod($runner, 'specializedFeatureOwningNode');
        $prompt = fn (string $hook) => (new \Omnichannel\Addons\AiPrompt\Models\SeoPrompt)->forceFill(['id' => 1, 'hook_key' => $hook]);
        $requested = ['specialized_features' => ['faq' => ['requested' => true], 'featured_snippet' => ['requested' => true], 'meta_description' => ['requested' => true]]];

        $this->setFlags(true);
        self::assertSame('faq', $method->invoke($runner, $prompt('article.faq.generate'), $requested)['feature']);
        self::assertSame('featured_snippet', $method->invoke($runner, $prompt('article.featured_snippet.generate@0.1.0'), $requested)['feature']);
        self::assertSame('meta_description', $method->invoke($runner, $prompt('article.meta_description_suggestion'), $requested)['feature']);
        self::assertNull($method->invoke($runner, $prompt('article.content.generate'), $requested), 'other hooks always run');
        self::assertNull($method->invoke($runner, $prompt('article.faq.generate'), []), 'no request → generic node keeps running');

        config(['specialized-workflow.faq_enabled' => false]);
        self::assertNull($method->invoke($runner, $prompt('article.faq.generate'), $requested), 'integration disabled → node keeps running');
    }

    public function test_prompt_get_bundle_includes_specialized_prompts_and_configuration(): void
    {
        $this->configureWorkflow([]);
        $raw = $this->tool('prompt.get', [])->assertOk();
        self::assertNull($raw->json('error'), (string) $raw->getContent());
        $a = $raw->json('result.structuredContent');
        self::assertSame(['outline', 'vocabulary', 'paid_writing'], $a['pipeline_order']);
        self::assertFalse($a['specialized']['steps']['faq']['required_by_workflow']);

        $this->configureWorkflow(['faq', 'meta_description']);
        $b = $this->tool('prompt.get', [])->assertOk()->json('result.structuredContent');
        self::assertSame(['outline', 'vocabulary', 'paid_writing', 'faq', 'meta_description'], $b['pipeline_order']);
        self::assertSame(self::FAQ_PROMPT_ID, $b['steps']['faq']['prompt_id']);
        self::assertNotSame($a['versioning']['bundle_sha256'], $b['versioning']['bundle_sha256']);
        self::assertSame(0, PromptResult::query()->count());
    }

    // -----------------------------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------------------------

    private function failFaqInsertOnce(bool &$fail): void
    {
        // seo_faqs rows are bulk inserted (no model events): fail at the connection level.
        DB::connection((new SeoFaq)->getConnectionName())->beforeExecuting(static function (string $query) use (&$fail): void {
            if ($fail && preg_match('/^\s*insert\s+into\s+["`]?seo_faqs/i', $query) === 1) {
                throw new \RuntimeException('simulated FAQ storage outage');
            }
        });
    }

    /** @param list<string> $features */
    private function configureWorkflow(array $features, bool $flags = true): void
    {
        $this->setFlags($flags);
        $nodes = [
            ['id' => 'n_outline', 'type' => 'prompt', 'data' => ['promptId' => 22]],
            ['id' => 'n_writing', 'type' => 'prompt', 'data' => ['promptId' => 5]],
        ];
        $ids = ['featured_snippet' => self::FS_PROMPT_ID, 'faq' => self::FAQ_PROMPT_ID, 'meta_description' => self::META_PROMPT_ID];
        foreach ($features as $f) {
            $nodes[] = ['id' => 'n_'.$f, 'type' => 'prompt', 'data' => ['promptId' => $ids[$f]]];
        }
        SeoTask::query()->delete();
        $wf = SeoTask::query()->forceCreate(['id' => 1, 'name' => 'Quy trình đăng bài viết', 'is_active' => true, 'flow_data' => ['nodes' => $nodes, 'edges' => []]]);
        app(SeoCreateArticleSettingsService::class)->saveSettings([SeoCreateArticleSettingsService::KEY_PUBLISH_ARTICLE => (int) $wf->id]);
    }

    private function setFlags(bool $on): void
    {
        config([
            'specialized-workflow.requests_enabled' => $on,
            'specialized-workflow.faq_enabled' => $on,
            'specialized-workflow.metadata_enabled' => $on,
            'specialized-workflow.featured_snippet_enabled' => $on,
            'specialized-workflow.cta_terminal_enabled' => $on,
        ]);
    }

    private function seedSpecializedPrompts(): void
    {
        $conn = (new PromptResult)->getConnectionName();
        $rows = [
            self::FAQ_PROMPT_ID => ['Tạo FAQ', 'article.faq.generate', "Tạo FAQ cho {{post_title}}.\n\nNội dung: {{post_content}}\n\nĐã có: {{existing_faqs}}"],
            self::FS_PROMPT_ID => ['Featured Snippet', 'article.featured_snippet.generate', "Viết Featured Snippet cho {{focus_keyword}}.\n\nNội dung: {{post_content}}"],
            self::META_PROMPT_ID => ['Gen description', 'article.meta_description_suggestion', 'Gen description'],
            22 => ['Outline', 'article.outline.structure.generate', 'Outline {{input}}'],
            23 => ['Vocabulary', 'article.vocabulary.generate', 'Vocabulary {{input}} {{outline}}'],
        ];
        foreach ($rows as $id => [$name, $hook, $md]) {
            DB::connection($conn)->table('prompts')->updateOrInsert(
                ['id' => $id],
                ['name' => $name, 'hook_key' => $hook, 'hook_version' => '0.1.0', 'markdown_content' => $md, 'is_active' => true],
            );
        }
        app(SeoCreateArticleSettingsService::class)->savePromptHookBindings([
            'article.content.generate' => 5,
            'article.outline.structure.generate' => 22,
            'article.vocabulary.generate' => 23,
            'article.faq.generate' => self::FAQ_PROMPT_ID,
            'article.featured_snippet.generate' => self::FS_PROMPT_ID,
            'article.meta_description_suggestion' => self::META_PROMPT_ID,
        ]);
    }

    private function bootExtraSchemas(): void
    {
        foreach (array_unique([(string) config('database.default'), 'mysql']) as $conn) {
            Schema::connection($conn)->dropIfExists('seo_tasks');
            Schema::connection($conn)->create('seo_tasks', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->json('flow_data')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        foreach (array_unique([(string) config('database.default'), 'mysql', 'omi_seo_ai']) as $conn) {
            if (! Schema::connection($conn)->hasColumn('seo_faqs', 'more')) {
                Schema::connection($conn)->table('seo_faqs', fn (Blueprint $t) => $t->longText('more')->nullable());
            }
            Schema::connection($conn)->dropIfExists('article_editor_sessions');
            Schema::connection($conn)->create('article_editor_sessions', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->unsignedBigInteger('article_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('site_id')->nullable();
                $table->string('status', 32);
                $table->uuid('client_instance_id')->nullable();
                $table->timestamp('acquired_at')->nullable();
                $table->timestamp('heartbeat_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedBigInteger('takeover_by_user_id')->nullable();
                $table->string('user_agent')->nullable();
                $table->timestamps();
            });
        }
    }

    /** @return array<string, int> */
    private function dbSnapshot(): array
    {
        return [
            'articles' => SeoArticle::query()->count(),
            'article_meta' => DB::connection((new SeoArticle)->getConnectionName())->table('article_meta')->count(),
            'faqs' => SeoFaq::query()->count(),
            'prompt_results' => PromptResult::query()->count(),
            'links' => SeoPromptResultLink::query()->count(),
            'site_meta' => DB::table('site_meta')->count(),
            'checkpoints' => ExternalAgentCheckpoint::query()->count(),
            'task_status' => crc32((string) $this->task->fresh()->status.'|'.(string) $this->task->fresh()->article_id),
        ];
    }

    /** @param array<string, mixed> $arguments */
    private function tool(string $name, array $arguments): TestResponse
    {
        return $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => random_int(1, 99999), 'method' => 'tools/call',
            'params' => ['name' => $name, 'arguments' => $arguments],
        ], ['Authorization' => 'Bearer '.$this->key]);
    }

    /** @param array<string, mixed> $overrides */
    private function write(string $requestId, array $overrides = []): TestResponse
    {
        $args = array_merge([
            'request_id' => $requestId,
            'result_target' => ['task_id' => $this->task->id],
            'outline' => $this->outline(),
            'vocabulary' => $this->vocab(),
            'article_body' => $this->body(),
            'bulk' => ['object_type' => 'month', 'object_id' => '2026-09', 'index' => 0],
        ], $overrides);
        if (array_key_exists('bulk', $args) && $args['bulk'] === null) {
            unset($args['bulk']);
        }

        return $this->tool('article.result_write', $args);
    }

    private function outline(): string
    {
        return "## Balo laptop chống nước là gì\nGợi ý triển khai.\n\n## Câu hỏi thường gặp\nGợi ý triển khai: 0 từ.";
    }

    private function vocab(): string
    {
        return "### Từ đồng nghĩa\n- balo\n- ba lô\n- túi laptop\n- chống nước\n- vải PU";
    }

    private function body(int $repeat = 40): string
    {
        $chunk = 'Balo laptop chống nước giúp bảo vệ thiết bị khỏi mưa và bụi, phù hợp người đi làm và sinh viên hằng ngày. ';

        return "## Balo laptop chống nước là gì\n\n".str_repeat($chunk, $repeat)
            ."\n\n## Cách chọn balo\n\n".str_repeat($chunk, $repeat)
            ."\n\n## Câu hỏi thường gặp\n\n[omi_faq]";
    }

    private function fsOutput(): string
    {
        return '**Balo laptop chống nước** là balo có lớp vải phủ PU giúp bảo vệ laptop khỏi nước mưa.';
    }

    private function faqJson(): string
    {
        return (string) json_encode(['faqs' => [
            ['question' => 'Balo chống nước có giặt được không?', 'answer' => 'Có, nên giặt tay nhẹ nhàng.'],
            ['question' => 'Balo đựng laptop bao nhiêu inch?', 'answer' => 'Phổ biến từ 14 đến 15.6 inch.'],
        ]], JSON_UNESCAPED_UNICODE);
    }
}
