<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Api\ExternalAgent\ExternalAgentConnectionManager;
use App\Api\ExternalAgent\ExternalAgentScopeCatalog;
use App\Http\Middleware\EnsureApplicationInstalled;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Omnichannel\Addons\AgentRuntime\AgentRuntimeServiceProvider;
use Omnichannel\Addons\AgentRuntime\Retrieval\SeoAccessCredential;
use Omnichannel\Addons\AgentRuntime\Retrieval\SeoAccessExecutor;
use Omnichannel\Addons\AgentRuntime\Retrieval\SeoAccessTransport;
use Omnichannel\Addons\AgentRuntime\Retrieval\SeoAccessUrlPolicy;
use Omnichannel\Addons\AgentRuntime\StructuredRag\DatasetPackageWriter;
use Omnichannel\Addons\AiPrompt\Models\SeoPrompt;
use Omnichannel\Addons\Seo\Contracts\ResolvesSettingsPromptHook;
use Omnichannel\Addons\WordPress\Services\SitePrimaryLanguageService;
use Tests\TestCase;

/** External Agent SEO Analysis MCP tools: scope gate, site isolation, shared retrieval, datasets, no mutation. */
final class ExternalAgentSeoAnalysisMcpTest extends TestCase
{
    private User $ownerA;

    private FakeSeoAccessTransport $transport;

    private string $datasetDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureApplicationInstalled::class);
        $this->bootSchemas();

        $this->ownerA = $this->owner('a');
        $ownerB = $this->owner('b');
        Site::query()->forceCreate(['id' => 301, 'user_id' => $this->ownerA->id, 'domain' => 'a1.test', 'status' => 'active', 'ssl' => true]);
        Site::query()->forceCreate(['id' => 302, 'user_id' => $this->ownerA->id, 'domain' => 'a2.test', 'status' => 'active', 'ssl' => true]);
        Site::query()->forceCreate(['id' => 401, 'user_id' => $ownerB->id, 'domain' => 'b1.test', 'status' => 'active', 'ssl' => true]);
        // Explicit primary data language per website (SitePrimaryLanguageService::META_KEY): reads default to it.
        foreach ([301, 302, 401] as $siteId) {
            DB::table('site_meta')->insert(['site_id' => $siteId, 'meta_key' => SitePrimaryLanguageService::META_KEY, 'meta_value' => 'vi']);
        }

        // Addon providers are discovered at runtime; feature tests register the owning provider explicitly.
        $this->app->register(AgentRuntimeServiceProvider::class);
        $this->transport = new FakeSeoAccessTransport();
        $this->app->instance(SeoAccessExecutor::class, new SeoAccessExecutor(
            $this->transport,
            new class implements SeoAccessCredential {
                public function bearer(): ?string { return 'server-test-token'; }
            },
            new SeoAccessUrlPolicy(),
            'https://seo-ops.test',
        ));
        // Prompt binding storage is outside this contract; a fixed system prompt keeps Model Input real but local.
        $this->app->instance(ResolvesSettingsPromptHook::class, new class implements ResolvesSettingsPromptHook {
            public function resolveSettingsHook(string $hookKey): SeoPrompt
            {
                return (new SeoPrompt())->forceFill(['hook_key' => $hookKey, 'markdown_content' => 'Use only the structured retrieval evidence.']);
            }
        });
        $this->datasetDir = storage_path('app/private/agent-qa-datasets');
    }

    public function test_tools_are_hidden_and_denied_without_seo_analysis_scope(): void
    {
        $key = $this->key(ExternalAgentScopeCatalog::defaultScopes());
        $names = array_column($this->rpc($key, 'tools/list')->json('result.tools'), 'name');
        self::assertNotContains('seo.data_read', $names);

        $this->tool($key, 'seo.data_read', ['resource' => 'articles', 'site_id' => 301])
            ->assertOk()->assertJsonPath('error.code', -32003)
            ->assertJsonPath('error.data.required_scope', 'seo:analysis:read');
        self::assertSame([], $this->transport->paths);
    }

    public function test_read_only_seo_connection_lists_tools_and_sites_within_account(): void
    {
        $key = $this->key(['seo:analysis:read']);
        $names = array_column($this->rpc($key, 'tools/list')->json('result.tools'), 'name');
        sort($names);
        self::assertSame(['connection.ping', 'seo.context_prepare', 'seo.data_read', 'seo.dataset_export', 'seo.dataset_read', 'seo.intent_route', 'seo.site_list'], $names);

        $sites = $this->payload($this->tool($key, 'seo.site_list'));
        self::assertSame([301, 302], array_column($sites['sites'], 'site_id'));
        self::assertFalse($sites['mutated']);
    }

    public function test_data_read_reuses_seo_access_with_validated_parameters_and_site_scope(): void
    {
        $key = $this->key(['seo:analysis:read']);

        $result = $this->payload($this->tool($key, 'seo.data_read', ['site_id' => 301, 'resource' => 'articles', 'task' => 'low_score', 'limit' => 10]));
        self::assertSame('ok', $result['status']);
        self::assertSame('seo_audit.worst_articles', $result['capability']);
        self::assertSame(['/articles'], $this->transport->paths);
        self::assertSame(['language' => 'vi', 'task' => 'low_score', 'limit' => '10'], $this->transport->queries[0]);
        self::assertSame(301, $this->transport->mintedSites[0]);
        self::assertSame('confirmed', $result['data']['relationships']['article_coverage'][0]['focus_binding']);

        // Ambiguous site (account has two) → ask; other account's site → forbidden; bad args → validation.
        $this->tool($key, 'seo.data_read', ['resource' => 'articles'])->assertJsonPath('error.code', -32602);
        // Out-of-account site: rejected by the existing External Agent auth middleware before the tool runs.
        $this->tool($key, 'seo.data_read', ['resource' => 'articles', 'site_id' => 401])->assertJsonPath('error.code', 'external_agent_site_scope_denied');
        $this->tool($key, 'seo.data_read', ['resource' => 'keywords', 'site_id' => 301, 'task' => 'low_score'])->assertJsonPath('error.code', -32602);
        $this->tool($key, 'seo.data_read', ['resource' => 'articles', 'site_id' => 301, 'article_ref' => 'article:abc'])->assertJsonPath('error.code', -32602);
        self::assertCount(1, $this->transport->paths);
    }

    public function test_list_reads_are_paged_within_the_delivery_limit_with_exact_continuation(): void
    {
        $key = $this->key(['seo:analysis:read'], 301);

        foreach ([25 => false, 50 => true, 100 => true, 250 => true] as $requested => $capped) {
            $page = $this->payload($this->tool($key, 'seo.data_read', ['resource' => 'articles', 'task' => 'high_score', 'limit' => $requested, 'offset' => 50]))['pagination'];
            self::assertSame(25, $page['effective_limit'], "limit {$requested}");
            self::assertSame($capped, $page['limit_capped'], "limit {$requested}");
            self::assertSame(min($requested, 100), $page['requested_limit']);
            self::assertSame('offset', $page['style']);
            self::assertSame(50, $page['offset']);
            self::assertArrayHasKey('delivered_count', $page);
            self::assertArrayHasKey('retrieved_count', $page);
        }
        self::assertSame(['language' => 'vi', 'task' => 'high_score', 'limit' => '25', 'offset' => '50'], $this->transport->queries[3]);

        $topics = $this->payload($this->tool($key, 'seo.data_read', ['resource' => 'topics', 'page' => 2]))['pagination'];
        self::assertSame('page', $topics['style']);
        self::assertSame(2, $topics['page']);
        self::assertSame(['language' => 'vi', 'per_page' => '25', 'page' => '2'], $this->transport->queries[4]);

        // Wrong continuation style for the resource, negative offset and zero page are rejected before any read.
        $this->tool($key, 'seo.data_read', ['resource' => 'topics', 'offset' => 25])->assertJsonPath('error.code', -32602);
        $this->tool($key, 'seo.data_read', ['resource' => 'articles', 'page' => 2])->assertJsonPath('error.code', -32602);
        $this->tool($key, 'seo.data_read', ['resource' => 'articles', 'offset' => -5])->assertJsonPath('error.code', -32602);
        $this->tool($key, 'seo.data_read', ['resource' => 'keyword_inventory', 'page' => 0])->assertJsonPath('error.code', -32602);
        self::assertCount(5, $this->transport->paths);
    }

    public function test_transport_failure_never_echoes_internal_access_url(): void
    {
        $key = $this->key(['seo:analysis:read']);
        $this->transport->failGets = true;

        $response = $this->tool($key, 'seo.data_read', ['site_id' => 301, 'resource' => 'articles', 'task' => 'low_score']);
        $response->assertOk()->assertJsonPath('error.code', -32000)->assertJsonPath('error.data.http_status', 503);
        self::assertStringNotContainsString('access_tmp', (string) $response->getContent());
        self::assertStringNotContainsString('/api/v1/access/', (string) $response->getContent());
    }

    public function test_site_scoped_connection_cannot_read_sibling_site(): void
    {
        $key = $this->key(['seo:analysis:read'], 301);
        $this->tool($key, 'seo.data_read', ['resource' => 'keyword_inventory', 'query' => 'balo'])
            ->assertJsonPath('result.structuredContent.site_ref', 'site:301');
        self::assertSame(['language' => 'vi', 'phrase' => 'balo'], $this->transport->queries[0]);
        $this->tool($key, 'seo.data_read', ['resource' => 'articles', 'site_id' => 302])->assertJsonPath('error.code', 'external_agent_site_scope_denied');
    }

    public function test_context_prepare_returns_structured_evidence_without_model_calls(): void
    {
        $key = $this->key(['seo:analysis:read'], 301);
        $result = $this->payload($this->tool($key, 'seo.context_prepare', [
            'question' => 'Website nên tối ưu bài cũ hay phát triển nội dung mới theo topic và từ khóa?',
        ]));

        self::assertSame('model_input_ready', $result['status']);
        self::assertArrayNotHasKey('model_input', $result);
        self::assertNotEmpty($result['retrieved_evidence']['sources']);
        self::assertFalse($result['model_execution']['answer_model_called']);
        self::assertFalse($result['model_execution']['decision_model_called']);
        self::assertGreaterThan(0, $result['runtime_metrics']['php_peak_memory_bytes']);
    }

    public function test_context_prepare_model_input_is_sent_once_with_export_text_derivation_rule(): void
    {
        $key = $this->key(['seo:analysis:read'], 301);
        $result = $this->payload($this->tool($key, 'seo.context_prepare', [
            'question' => 'Website nên tối ưu bài cũ hay phát triển nội dung mới theo topic và từ khóa?',
            'include_model_input' => true,
        ]));
        $input = $result['model_input'];
        $rebuilt = implode("\n\n", array_map(static fn (array $m): string => strtoupper($m['role'])."\n".$m['content'], $input['messages']));

        self::assertArrayNotHasKey('export_text', $input);
        self::assertSame('duplicate_of_messages', $input['export_text_omitted']['reason']);
        self::assertSame(strlen($rebuilt), $input['export_text_omitted']['bytes'], 'derivation rule rebuilds the omitted text exactly');
    }

    public function test_dataset_export_and_paged_read_are_site_bound(): void
    {
        DB::connection('omi_seo_ai')->table('articles')->insert(array_map(
            static fn (int $i): array => ['id' => $i, 'site_id' => 301, 'title' => 'Bài '.$i, 'slug' => 'bai-'.$i, 'status' => $i % 2 ? 'publish' : 'published'],
            range(1, 7),
        ));
        $key = $this->key(['seo:analysis:read'], 301);
        $dataset = $this->payload($this->tool($key, 'seo.dataset_export', ['status' => 'published']))['dataset'];
        self::assertSame(7, $dataset['matched_total']);
        self::assertSame(7, $dataset['exported']);
        self::assertArrayNotHasKey('download_url', $dataset);

        $page = $this->payload($this->tool($key, 'seo.dataset_read', ['dataset_id' => $dataset['id'], 'offset' => 5, 'limit' => 10]));
        self::assertSame(['article:6', 'article:7'], array_column($page['rows'], 'article_ref'));
        self::assertNull($page['next_offset']);

        $other = $this->key(['seo:analysis:read'], 302);
        $this->tool($other, 'seo.dataset_read', ['dataset_id' => $dataset['id']])->assertJsonPath('error.code', -32003);
        $this->tool($key, 'seo.dataset_read', ['dataset_id' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ'])->assertJsonPath('error.code', -32004);

        foreach (['.jsonl', '.manifest.json'] as $suffix) {
            @unlink($this->datasetDir.DIRECTORY_SEPARATOR.$dataset['id'].$suffix);
        }
    }

    public function test_seo_analysis_skill_documents_every_live_tool_field_and_scope(): void
    {
        $tools = $this->rpc($this->key(['seo:analysis:read']), 'tools/list')->json('result.tools');
        $skill = (string) file_get_contents(\App\Api\ExternalAgent\ExternalAgentGuidePackage::basePath().'/seo-analysis/SKILL.md');
        foreach ($tools as $tool) {
            if (! str_starts_with($tool['name'], 'seo.')) {
                continue;
            }
            self::assertStringContainsString('### `'.$tool['name'].'`', $skill);
            foreach (array_keys((array) ($tool['inputSchema']['properties'] ?? [])) as $field) {
                self::assertStringContainsString('`'.$field.'`', $skill, "{$tool['name']}.{$field} not documented");
            }
            foreach ((array) ($tool['inputSchema']['properties']['resource']['enum'] ?? []) as $resource) {
                self::assertStringContainsString('`'.$resource.'`', $skill);
            }
        }
        self::assertStringContainsString('`seo:analysis:read`', $skill);
        self::assertStringContainsString('../content-project/generator-regenerate.md', $skill);
    }

    public function test_default_catalog_keeps_canonical_dotted_names_for_existing_agents(): void
    {
        $key = $this->key(['seo:analysis:read']);
        $default = $this->rpc($key, 'tools/list')->json('result.tools');
        $explicit = $this->rpc($key, 'tools/list', [], ['X-SEO-OPS-Tool-Names' => 'canonical'])->json('result.tools');
        self::assertSame($default, $explicit);
        self::assertContains('seo.site_list', array_column($default, 'name'));
        self::assertSame('canonical', $this->rpc($key, 'initialize')->json('result.toolNameStyle'));
    }

    public function test_native_opt_in_lists_only_dot_free_names_with_identical_schemas(): void
    {
        $key = $this->key(['seo:analysis:read']);
        $canonical = $this->rpc($key, 'tools/list')->json('result.tools');
        foreach ([['X-SEO-OPS-Tool-Names' => 'native'], []] as $i => $headers) {
            $native = $i === 0
                ? $this->rpc($key, 'tools/list', [], $headers)->json('result.tools')
                : $this->postJson('/api/v1/external-agent/mcp?tool_names=native', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => []], ['Authorization' => 'Bearer '.$key])->json('result.tools');
            $names = array_column($native, 'name');
            sort($names);
            self::assertSame(['connection_ping', 'seo_context_prepare', 'seo_data_read', 'seo_dataset_export', 'seo_dataset_read', 'seo_intent_route', 'seo_site_list'], $names);
            foreach ($native as $j => $tool) {
                self::assertMatchesRegularExpression('/^[a-zA-Z0-9_-]{1,64}$/', $tool['name']);
                // agy prefixes "mcp_<server>_": the longest alias must still fit 64 characters with a short server name.
                self::assertLessThanOrEqual(64, strlen('mcp_seo-ops_'.$tool['name']));
                self::assertStringNotContainsString('seo.', (string) ($tool['description'] ?? ''));
                self::assertSame(array_keys($canonical[$j]['inputSchema']['properties'] ?? []), array_keys($tool['inputSchema']['properties'] ?? []));
                self::assertSame($canonical[$j]['inputSchema']['required'] ?? [], $tool['inputSchema']['required'] ?? []);
                self::assertSame(\App\Api\ExternalAgent\ExternalAgentToolNaming::alias($canonical[$j]['name']), $tool['name']);
            }
        }
        self::assertSame('native', $this->rpc($key, 'initialize', [], ['X-SEO-OPS-Tool-Names' => 'native'])->json('result.toolNameStyle'));
    }

    public function test_both_names_dispatch_to_the_same_tool_with_unchanged_scope_and_site_enforcement(): void
    {
        $key = $this->key(['seo:analysis:read']);
        $native = ['X-SEO-OPS-Tool-Names' => 'native'];

        $viaAlias = $this->payload($this->rpc($key, 'tools/call', ['name' => 'seo_site_list', 'arguments' => []], $native));
        $viaCanonical = $this->payload($this->tool($key, 'seo.site_list'));
        $viaAliasDefault = $this->payload($this->tool($key, 'seo_site_list'));
        self::assertSame($viaCanonical['sites'], $viaAlias['sites']);
        self::assertSame($viaCanonical['sites'], $viaAliasDefault['sites']);
        self::assertFalse($viaAlias['mutated']);

        // Site scope and validation are the canonical tool's: out-of-account site and bad args are still rejected.
        $this->rpc($key, 'tools/call', ['name' => 'seo_data_read', 'arguments' => ['resource' => 'articles', 'site_id' => 401]], $native)
            ->assertJsonPath('error.code', 'external_agent_site_scope_denied');
        $this->rpc($key, 'tools/call', ['name' => 'seo_data_read', 'arguments' => ['resource' => 'articles']], $native)
            ->assertJsonPath('error.code', -32602);

        // Scope gate unchanged: a connection without seo:analysis:read cannot call the alias either.
        $plain = $this->key(ExternalAgentScopeCatalog::defaultScopes());
        $this->rpc($plain, 'tools/call', ['name' => 'seo_data_read', 'arguments' => ['resource' => 'articles', 'site_id' => 301]], $native)
            ->assertJsonPath('error.code', -32003);
        // Write tools stay unavailable to a read-only connection under any spelling.
        $this->rpc($key, 'tools/call', ['name' => 'article_result_write', 'arguments' => []], $native)->assertJsonPath('error.code', -32003);
        $this->rpc($key, 'tools/call', ['name' => 'seo_unknown_tool', 'arguments' => []], $native)->assertJsonPath('error.code', -32602);
        self::assertSame([], $this->transport->paths);
    }

    public function test_dataset_writer_is_the_shared_qa_writer(): void
    {
        self::assertInstanceOf(DatasetPackageWriter::class, app(DatasetPackageWriter::class));
    }

    /** @param list<string> $scopes */
    private function key(array $scopes, ?int $siteId = null): string
    {
        return app(ExternalAgentConnectionManager::class)
            ->create('SEO '.uniqid(), $scopes, (int) $this->ownerA->id, (int) $this->ownerA->id, $siteId)['raw_key'];
    }

    /** @param array<string, string> $headers */
    private function rpc(string $key, string $method, array $params = [], array $headers = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], ['Authorization' => 'Bearer '.$key] + $headers);
    }

    private function tool(string $key, string $name, array $arguments = []): \Illuminate\Testing\TestResponse
    {
        return $this->rpc($key, 'tools/call', ['name' => $name, 'arguments' => $arguments]);
    }

    /** @return array<string, mixed> */
    private function payload(\Illuminate\Testing\TestResponse $response): array
    {
        $response->assertOk();
        self::assertNull($response->json('error'), (string) json_encode($response->json('error')));

        return $response->json('result.structuredContent');
    }

    private function owner(string $suffix): User
    {
        return User::query()->create([
            'name' => 'Owner '.$suffix, 'email' => 'seo-'.$suffix.'-'.uniqid('', true).'@example.test',
            'password' => Hash::make('password'), 'role' => User::ROLE_OWNER, 'status' => User::STATUS_NORMAL,
        ]);
    }

    private function bootSchemas(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $t): void {
                $t->id(); $t->string('name'); $t->string('email')->unique(); $t->string('password');
                $t->string('role')->default(User::ROLE_OWNER); $t->string('status')->default(User::STATUS_NORMAL);
                $t->unsignedBigInteger('parent_id')->nullable(); $t->timestamps();
            });
        }
        if (! Schema::hasTable('sites')) {
            Schema::create('sites', function (Blueprint $t): void {
                $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('subscription_id')->nullable(); $t->string('domain');
                $t->string('status')->default('active'); $t->boolean('ssl')->default(true); $t->boolean('h1_is_anchor')->default(false);
                $t->softDeletes(); $t->timestamps();
            });
        }
        // seo.site_list resolves each site's primary data language from site meta (seo_primary_language),
        // same columns as the site_meta migration.
        Schema::dropIfExists('site_meta');
        Schema::create('site_meta', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('site_id'); $t->string('meta_key'); $t->longText('meta_value')->nullable(); $t->timestamps();
        });
        Schema::dropIfExists('external_agent_connections');
        Schema::create('external_agent_connections', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->unsignedBigInteger('account_owner_id')->nullable();
            $t->unsignedBigInteger('site_id')->nullable(); $t->string('name', 120); $t->string('key_prefix', 64)->nullable();
            $t->string('key_hash', 128)->nullable(); $t->json('scopes')->nullable(); $t->string('status', 32)->default('active');
            $t->timestamp('key_revoked_at')->nullable(); $t->timestamp('last_connected_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps();
        });
        $seo = Schema::connection('omi_seo_ai');
        $seo->dropIfExists('articles');
        $seo->create('articles', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('site_id'); $t->string('title'); $t->string('slug')->nullable(); $t->string('status'); $t->softDeletes();
        });
    }
}

final class FakeSeoAccessTransport implements SeoAccessTransport
{
    /** @var list<string> */
    public array $paths = [];

    /** @var list<array<string, mixed>> */
    public array $queries = [];

    /** @var list<int> */
    public array $mintedSites = [];

    public bool $failGets = false;

    public function request(string $method, string $url, array $query = [], ?string $bearer = null, ?array $jsonBody = null): array
    {
        if ($method === 'POST') {
            $this->mintedSites[] = (int) ($jsonBody['site_id'] ?? 0);

            return ['status' => 200, 'json' => ['data' => ['access_url' => 'https://seo-ops.test/api/v1/access/test', 'expires_at' => '2026-12-03T16:00:00+07:00']]];
        }
        if ($this->failGets) {
            throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: timed out for https://seo-ops.test/api/v1/access/access_tmp_secret123/articles');
        }
        $path = str_replace('/api/v1/access/test', '', (string) parse_url($url, PHP_URL_PATH));
        $this->paths[] = $path;
        $this->queries[] = $query;
        $data = match ($path) {
            '/articles' => [
                'schema' => 'seo.access.articles.audit-ranked.v1',
                'site_ref' => 'site:301',
                'items' => [['article_ref' => 'article:10', 'title' => 'Balo laptop', 'ranking_score' => 41.0]],
                'total' => 1,
                'relationships' => [
                    'schema' => 'seo.access.relationships.v2',
                    'edges' => [['article_ref' => 'article:10', 'keyword_ref' => 'keyword:1', 'type' => 'keyword_focus_article', 'status' => 'confirmed', 'provenance' => ['focus' => 'keyword_meta']]],
                    'article_coverage' => [['article_ref' => 'article:10', 'focus_binding' => 'confirmed', 'confirmed_keyword_count' => 1]],
                ],
                'pagination' => ['requested' => 10, 'returned' => 1, 'total' => 1],
            ],
            '/keywords' => ['site_ref' => 'site:301', 'topics' => [['topic_ref' => 'topic:5', 'name' => 'Balo']]],
            default => ['site_ref' => 'site:301', 'items' => []],
        };

        return ['status' => 200, 'json' => ['data' => $data]];
    }
}
