<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Api\ExternalAgent\ExternalAgentConnectionManager;
use App\Api\ExternalAgent\ExternalAgentScopeCatalog;
use App\Http\Middleware\EnsureApplicationInstalled;
use App\Models\Site;
use App\Models\User;
use App\Models\WpOption;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Omnichannel\Addons\AiPrompt\Models\SeoPrompt;
use Omnichannel\Addons\AiPrompt\Services\ArticleOutlineVocabularySplitExecutor;
use Omnichannel\Addons\Content\Services\ArticleWritingExecutionService;
use Omnichannel\Addons\Seo\Services\SeoCreateArticleSettingsService;
use Tests\TestCase;

final class ExternalAgentPromptMcpTest extends TestCase
{
    private User $owner;

    private Site $site1;

    private Site $site2;

    private SeoPrompt $outlinePrompt;

    private SeoPrompt $vocabPrompt;

    private SeoPrompt $writingPrompt;

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Feature\Api\Concerns\McpAssertions::register();

        $this->withoutMiddleware(EnsureApplicationInstalled::class);
        $this->bootSchemas();

        $this->owner = User::query()->create([
            'name' => 'Owner Prompt MCP',
            'email' => 'owner-prompt-mcp-'.uniqid('', true).'@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);

        $this->site1 = Site::query()->forceCreate([
            'id' => 101,
            'user_id' => $this->owner->id,
            'domain' => 'site1.test',
            'status' => 'active',
            'ssl' => true,
        ]);

        $this->site2 = Site::query()->forceCreate([
            'id' => 102,
            'user_id' => $this->owner->id,
            'domain' => 'site2.test',
            'status' => 'active',
            'ssl' => true,
        ]);

        $this->outlinePrompt = SeoPrompt::query()->create([
            'name' => 'Test Outline Prompt',
            'hook_key' => ArticleOutlineVocabularySplitExecutor::OUTLINE_STRUCTURE_HOOK,
            'markdown_content' => "## Role\nOutline for {{input}} length {{article_length}} lang {{language}}",
            'variables' => [['name' => 'input'], ['name' => 'article_length'], ['name' => 'language']],
            'is_active' => true,
        ]);

        $this->vocabPrompt = SeoPrompt::query()->create([
            'name' => 'Test Vocabulary Prompt',
            'hook_key' => ArticleOutlineVocabularySplitExecutor::VOCABULARY_HOOK,
            'markdown_content' => "## Role\nVocabulary for {{input}} using {{outline}} in {{language}}",
            'variables' => [['name' => 'input'], ['name' => 'outline'], ['name' => 'language']],
            'is_active' => true,
        ]);

        $this->writingPrompt = SeoPrompt::query()->create([
            'name' => 'Test Paid Writing Prompt',
            'hook_key' => ArticleWritingExecutionService::HOOK_KEY,
            'markdown_content' => "## Role\nWrite {{post_title}} ({{focus_keyword}}) {{article_length}} words.\n{{input}}\nTone: {{tone}}\nDensity: {{keyword_density}}",
            'variables' => [['name' => 'input'], ['name' => 'post_title'], ['name' => 'article_length']],
            'is_active' => true,
        ]);

        WpOption::set(SeoCreateArticleSettingsService::OPTION_KEY, [
            SeoCreateArticleSettingsService::KEY_PROMPT_HOOK_BINDINGS => [
                ArticleOutlineVocabularySplitExecutor::OUTLINE_STRUCTURE_HOOK => (int) $this->outlinePrompt->id,
                ArticleOutlineVocabularySplitExecutor::VOCABULARY_HOOK => (int) $this->vocabPrompt->id,
                ArticleWritingExecutionService::HOOK_KEY => (int) $this->writingPrompt->id,
            ],
        ]);
    }

    public function test_tools_list_filters_prompt_get_by_prompt_read_scope(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $withRead = $manager->create('ReadOnly', ExternalAgentScopeCatalog::readOnlyScopes(), (int) $this->owner->id, (int) $this->owner->id);
        $withoutPromptRead = $manager->create('ProjectOnly', [ExternalAgentScopeCatalog::SCOPE_PROJECT_READ], (int) $this->owner->id, (int) $this->owner->id);

        $res1 = $this->withHeader('Authorization', 'Bearer '.$withRead['raw_key'])
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertOk();
        $names1 = array_column($res1->json('result.tools'), 'name');
        self::assertContains('connection.ping', $names1);
        self::assertContains('prompt.get', $names1);

        $res2 = $this->withHeader('Authorization', 'Bearer '.$withoutPromptRead['raw_key'])
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])
            ->assertOk();
        $names2 = array_column($res2->json('result.tools'), 'name');
        self::assertContains('connection.ping', $names2);
        self::assertNotContains('prompt.get', $names2);
    }

    public function test_prompt_get_returns_full_contract_from_live_source_of_truth(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $readOnly = $manager->create('Audit Agent', ExternalAgentScopeCatalog::readOnlyScopes(), (int) $this->owner->id, (int) $this->owner->id, (int) $this->site1->id);

        $res = $this->withHeaders([
            'Authorization' => 'Bearer '.$readOnly['raw_key'],
            'X-Site-Ref' => 'site:'.$this->site1->id,
        ])->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => [
                'name' => 'prompt.get',
                'arguments' => ['content_type' => 'post'],
            ],
        ]);
        if ($res->getStatusCode() !== 200) {
            self::fail('Unexpected status '.$res->getStatusCode().': '.$res->getContent());
        }
        $res->assertOk();

        $sc = $res->json('result.structuredContent');
        self::assertSame('paid_single', $sc['execution_mode']);
        self::assertSame(['outline', 'vocabulary', 'paid_writing'], $sc['pipeline_order']);
        self::assertFalse($sc['business_rules']['free_split_allowed']);

        // Raw prompts preserve {{...}} placeholders verbatim
        self::assertStringContainsString('{{input}}', $sc['steps']['outline']['raw_prompt']);
        self::assertStringContainsString('{{article_length}}', $sc['steps']['outline']['raw_prompt']);
        self::assertStringContainsString('{{outline}}', $sc['steps']['vocabulary']['raw_prompt']);
        self::assertStringContainsString('{{post_title}}', $sc['steps']['paid_writing']['raw_prompt']);

        // Content type rules & output contract resolved from SoT
        self::assertSame(2000, $sc['content_type_rules']['default']['target_words']);
        self::assertSame(1000, $sc['content_type_rules']['product']['target_words']);
        self::assertStringContainsString('MARKDOWN ARTICLE OUTPUT CONTRACT', $sc['output_contracts']['markdown_article']['text']);

        // Intermediate handoff & result submission rules present
        self::assertSame('outline', $sc['intermediate_handoff']['outline_to_vocabulary']['target_variable']);
        self::assertSame('input', $sc['intermediate_handoff']['outline_and_vocabulary_to_paid_writing']['target_variable']);
        self::assertSame(['outline', 'vocabulary', 'article_body'], $sc['result_submission_rules']['required_artifacts']);

        $initialSha = $sc['versioning']['bundle_sha256'];

        // Live SoT update: updating SeoPrompt immediately reflects in prompt.get
        $this->writingPrompt->forceFill([
            'markdown_content' => "## Role\nUpdated Paid Writing {{input}} {{article_length}}",
        ])->save();

        $resUpdated = $this->withHeaders([
            'Authorization' => 'Bearer '.$readOnly['raw_key'],
            'X-Site-Ref' => 'site:'.$this->site1->id,
        ])->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'tools/call',
            'params' => ['name' => 'prompt.get', 'arguments' => []],
        ])->assertOk();

        self::assertStringContainsString('Updated Paid Writing', $resUpdated->json('result.structuredContent.steps.paid_writing.raw_prompt'));
        self::assertNotSame($initialSha, $resUpdated->json('result.structuredContent.versioning.bundle_sha256'));

        // Handoff follows the ACTIVE prompt: a Vocabulary prompt without {{outline}} (production shape)
        // must not advertise an {{outline}} target, and no FAQ rule contradicting the prompts remains.
        $this->vocabPrompt->forceFill(['markdown_content' => "## Đầu vào\n{{input}}\nNgôn ngữ {{language}}"])->save();
        $live = $this->withHeaders([
            'Authorization' => 'Bearer '.$readOnly['raw_key'],
            'X-Site-Ref' => 'site:'.$this->site1->id,
        ])->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => 12, 'method' => 'tools/call',
            'params' => ['name' => 'prompt.get', 'arguments' => []],
        ])->assertOk()->json('result.structuredContent');
        self::assertNull($live['intermediate_handoff']['outline_to_vocabulary']['target_variable']);
        self::assertFalse($live['intermediate_handoff']['outline_to_vocabulary']['outline_referenced_by_prompt']);
        self::assertSame('input', $live['intermediate_handoff']['outline_and_vocabulary_to_paid_writing']['target_variable']);
        self::assertSame(['input', 'language'], $live['placeholder_consistency']['item_resolved']['vocabulary']);
        self::assertSame([], $live['placeholder_consistency']['from_intermediate']['vocabulary']);
        self::assertSame(['input'], $live['placeholder_consistency']['from_intermediate']['paid_writing']);
        self::assertTrue($live['placeholder_consistency']['ok']);
        self::assertFalse($live['vocabulary_rules']['internal_vocabulary_in_prompt']);
        self::assertStringNotContainsString('FAQ question headings only', json_encode($live['business_rules'], JSON_UNESCAPED_UNICODE));
    }

    public function test_prompt_get_denies_missing_scope_and_out_of_scope_site_and_keeps_ping_working(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $noPromptRead = $manager->create('NoPromptRead', [ExternalAgentScopeCatalog::SCOPE_PROJECT_READ], (int) $this->owner->id, (int) $this->owner->id);
        $site1Only = $manager->create('Site1Only', ExternalAgentScopeCatalog::readOnlyScopes(), (int) $this->owner->id, (int) $this->owner->id, (int) $this->site1->id);

        // Missing prompt:read -> 403 / -32003
        $this->withHeader('Authorization', 'Bearer '.$noPromptRead['raw_key'])
            ->postJson('/api/v1/external-agent/mcp', [
                'jsonrpc' => '2.0',
                'id' => 20,
                'method' => 'tools/call',
                'params' => ['name' => 'prompt.get', 'arguments' => []],
            ])
            ->assertMcpError(403)
            ->assertJsonPath('error.code', -32003);

        // Out-of-scope site -> 403 external_agent_site_scope_denied
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 21,
            'method' => 'tools/call',
            'params' => ['name' => 'prompt.get', 'arguments' => []],
        ], [
            'Authorization' => 'Bearer '.$site1Only['raw_key'],
            'X-Site-Ref' => 'site:'.$this->site2->id,
        ])
            ->assertMcpError(403)
            ->assertJsonPath('error.code', 'external_agent_site_scope_denied');

        // connection.ping still works
        $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 22,
            'method' => 'tools/call',
            'params' => ['name' => 'connection.ping', 'arguments' => []],
        ], [
            'Authorization' => 'Bearer '.$site1Only['raw_key'],
        ])
            ->assertOk()
            ->assertJsonPath('result.structuredContent.ok', true);
    }

    private function bootSchemas(): void
    {
        foreach (array_unique([(string) config('database.default'), 'mysql', 'omi_seo_ai']) as $conn) {
            Schema::connection($conn)->dropIfExists('prompts');
            Schema::connection($conn)->create('prompts', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('hook_key')->nullable();
                $table->string('portable_uuid')->nullable();
                $table->longText('markdown_content')->nullable();
                $table->json('variables')->nullable();
                $table->json('settings')->nullable();
                $table->boolean('is_active')->default(true);
                $table->softDeletes();
                $table->timestamps();
            });

            Schema::connection($conn)->dropIfExists('wp_options');
            Schema::connection($conn)->create('wp_options', function (Blueprint $table): void {
                $table->id();
                $table->string('option_name')->unique();
                $table->longText('option_value')->nullable();
                $table->string('autoload')->nullable();
                $table->timestamps();
            });
        }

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
    }
}
