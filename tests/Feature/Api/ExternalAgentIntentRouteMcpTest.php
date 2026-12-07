<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Api\ExternalAgent\ExternalAgentConnectionManager;
use App\Http\Middleware\EnsureApplicationInstalled;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Omnichannel\Addons\AgentRuntime\AgentRuntimeServiceProvider;
use Omnichannel\Addons\AgentRuntime\Model\PreparedModelInput;
use Omnichannel\Addons\AgentRuntime\Retrieval\SeoAccessCredential;
use Omnichannel\Addons\AgentRuntime\Retrieval\SeoAccessExecutor;
use Omnichannel\Addons\AgentRuntime\Retrieval\SeoAccessTransport;
use Omnichannel\Addons\AgentRuntime\Retrieval\SeoAccessUrlPolicy;
use Omnichannel\Addons\AgentRuntime\Routing\WeightedEvaluation;
use Omnichannel\Addons\AgentRuntime\Routing\WeightedRouteEvaluator;
use Omnichannel\Addons\AiPrompt\Models\SeoPrompt;
use Omnichannel\Addons\Seo\Contracts\ResolvesSettingsPromptHook;
use Tests\TestCase;

/**
 * R-1 Unified Semantic Skill Routing: seo.intent_route runs the Internal Agent's router, implicit skill and
 * context preparation through the MCP endpoint. Isolated: scripted router evaluator (no semantic service),
 * in-memory SEO Access transport, model gateways that fail the test if they are ever called.
 */
final class ExternalAgentIntentRouteMcpTest extends TestCase
{
    private User $owner;

    private IntentRouteTransport $transport;

    private IntentRouteModelSpy $models;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureApplicationInstalled::class);
        $this->bootSchemas();
        $this->owner = User::query()->create([
            'name' => 'Owner', 'email' => 'route-'.uniqid('', true).'@example.test',
            'password' => Hash::make('password'), 'role' => User::ROLE_OWNER, 'status' => User::STATUS_NORMAL,
        ]);
        Site::query()->forceCreate(['id' => 301, 'user_id' => $this->owner->id, 'domain' => 'a1.test', 'status' => 'active', 'ssl' => true]);
        Site::query()->forceCreate(['id' => 302, 'user_id' => $this->owner->id, 'domain' => 'a2.test', 'status' => 'active', 'ssl' => true]);

        config()->set('agent-runtime-structured-rag.internal', ['mode' => 'off', 'site_ids' => '', 'shadow_sample_rate' => 0.0]);
        $this->app->register(AgentRuntimeServiceProvider::class);
        $this->transport = new IntentRouteTransport();
        $this->app->instance(SeoAccessExecutor::class, new SeoAccessExecutor(
            $this->transport,
            new class implements SeoAccessCredential {
                public function bearer(): ?string { return 'server-test-token'; }
            },
            new SeoAccessUrlPolicy(),
            'https://seo-ops.test',
        ));
        $this->app->instance(ResolvesSettingsPromptHook::class, new class implements ResolvesSettingsPromptHook {
            public function resolveSettingsHook(string $hookKey): SeoPrompt
            {
                return (new SeoPrompt())->forceFill(['hook_key' => $hookKey, 'markdown_content' => 'Use only the structured retrieval evidence.']);
            }
        });
        $this->models = new IntentRouteModelSpy();
        // The retired server Decision/Answer gateways no longer exist: no read can reach a server answer model.
        self::assertFalse($this->app->bound('Omnichannel\Addons\AgentRuntime\Decision\DecisionModelGateway'));
        self::assertFalse($this->app->bound('Omnichannel\Addons\AgentRuntime\Answer\AnswerModelGateway'));
    }

    public function test_tool_is_listed_for_seo_analysis_scope_in_both_name_styles(): void
    {
        $key = $this->key(301);
        self::assertContains('seo.intent_route', array_column($this->rpc($key, 'tools/list')->json('result.tools'), 'name'));
        $native = $this->rpc($key, 'tools/list', [], ['X-SEO-OPS-Tool-Names' => 'native'])->json('result.tools');
        self::assertContains('seo_intent_route', array_column($native, 'name'));
    }

    public function test_confident_keyword_route_prepares_context_once_without_any_model(): void
    {
        $this->route(['keywords', 'keywords.landscape']);
        $result = $this->payload($this->tool($this->key(301), 'seo.intent_route', ['question' => 'Cho xem bức tranh từ khóa của website']));

        self::assertSame('confident', $result['routing']['outcome']);
        self::assertSame('keywords.landscape', $result['routing']['capability']);
        self::assertSame('keyword-intelligence', $result['skill']['id']);
        self::assertSame('provider_with_context', $result['provider_policy']);
        self::assertContains($result['context']['status'], ['evidence', 'direct_response']);
        self::assertSame(1, $result['execution_trace']['routing_passes']);
        self::assertSame(1, $result['execution_trace']['context_retrievals']);
        self::assertContains('/keywords', $this->transport->paths, 'context came from the same SEO Access resource the Internal Agent reads');
        self::assertSame(0, $this->models->calls, 'routing-only: no Decision or Answer model call');
        self::assertFalse($result['model_execution']['answer_model_called']);
        self::assertFalse($result['mutated']);
        self::assertSame([301], array_values(array_unique($this->transport->mintedSites)), 'site scope travels to retrieval');
        self::assertStringNotContainsString('server-test-token', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function test_ambiguous_route_is_answered_by_the_router_and_fetches_nothing(): void
    {
        $this->evaluator([new WeightedEvaluation('ambiguous', null, [
            $this->candidate('keywords', 0.7), $this->candidate('articles', 0.69),
        ])]);
        $result = $this->payload($this->tool($this->key(301), 'seo.intent_route', ['question' => 'xem cái đó giúp tôi']));

        self::assertSame('answer_from_routing', $result['provider_policy']);
        self::assertContains($result['context']['status'], ['clarification', 'out_of_scope', 'not_answerable']);
        self::assertSame([], $this->transport->paths);
        self::assertSame(0, $this->models->calls);
    }

    public function test_router_unavailable_lets_the_provider_use_tools_itself(): void
    {
        $this->evaluator([new WeightedEvaluation('unavailable', null, [])]);
        $result = $this->payload($this->tool($this->key(301), 'seo.intent_route', ['question' => 'Tổng quan SEO website']));

        self::assertSame('provider_without_context', $result['provider_policy']);
        self::assertSame('router_unavailable', $result['context']['status']);
        self::assertSame(0, $this->models->calls);
    }

    public function test_business_capability_route_keeps_skill_and_runs_no_model(): void
    {
        // Wave 2 access seam (tests bind a fixed context): the connection owner is a manager of site 301.
        $owner = (int) $this->owner->id;
        $this->app->instance(\Omnichannel\Addons\AgentRuntime\Business\BusinessCapabilityAccess::class, new class($owner) extends \Omnichannel\Addons\AgentRuntime\Business\BusinessCapabilityAccess {
            public function __construct(private readonly int $owner) {}

            public function contextFor(int $userId): \Omnichannel\Addons\AgentRuntime\Access\AgentActorAccessContext
            {
                return new \Omnichannel\Addons\AgentRuntime\Access\AgentActorAccessContext($userId, $userId === $this->owner ? 'manager' : 'content_manager', [], $userId === $this->owner ? [301] : [], false, false);
            }
        });
        $this->route(['keywords', 'keywords.landscape']);
        $result = $this->payload($this->tool($this->key(301), 'seo.intent_route', ['question' => 'Có bao nhiêu nhóm từ khóa?']));

        self::assertSame('biz.keyword.clusters', $result['routing']['capability']);
        self::assertSame('deterministic', $result['routing']['evidence_kind']);
        self::assertSame('keyword-intelligence', $result['skill']['id']);
        self::assertSame(0, $this->models->calls);
    }

    public function test_site_outside_connection_scope_is_refused_before_routing(): void
    {
        $this->route(['keywords', 'keywords.landscape']);
        $this->tool($this->key(301), 'seo.intent_route', ['question' => 'Từ khóa của website', 'site_id' => 302])
            ->assertJsonPath('error.code', 'external_agent_site_scope_denied');
        self::assertSame([], $this->transport->paths);
    }

    public function test_structured_rag_site_uses_the_shared_pipeline_with_the_same_single_route(): void
    {
        config()->set('agent-runtime-structured-rag.internal', ['mode' => 'on', 'site_ids' => '301', 'shadow_sample_rate' => 0.0]);
        $this->route(['keywords', 'keywords.landscape']);
        $result = $this->payload($this->tool($this->key(301), 'seo.intent_route', [
            'question' => 'Website nên tối ưu bài cũ hay phát triển nội dung mới theo topic và từ khóa?',
        ]));

        self::assertSame('on', $result['routing']['structured_rag_mode']);
        self::assertSame(1, $result['execution_trace']['routing_passes']);
        self::assertNotNull($result['execution_trace']['structured_rag']);
        self::assertSame(0, $this->models->calls);
    }

    public function test_change_request_on_a_structured_rag_site_carries_read_mode(): void
    {
        config()->set('agent-runtime-structured-rag.internal', ['mode' => 'on', 'site_ids' => '301', 'shadow_sample_rate' => 0.0]);
        $this->route(['keywords', 'keywords.landscape']);
        $result = $this->payload($this->tool($this->key(301), 'seo.intent_route', [
            'question' => 'Xóa các từ khóa trùng trong bức tranh từ khóa của website',
        ]));

        self::assertSame('on', $result['routing']['structured_rag_mode']);
        self::assertTrue($result['read_mode']['change_requested']);
        self::assertFalse($result['read_mode']['changes_applied']);
        self::assertStringStartsWith('Chế độ đọc: chưa có thay đổi nào được áp dụng.', $result['read_mode']['notice']);
        self::assertSame(0, $this->models->calls);
    }

    public function test_read_question_has_no_read_mode(): void
    {
        $this->route(['keywords', 'keywords.landscape']);
        $result = $this->payload($this->tool($this->key(301), 'seo.intent_route', ['question' => 'Bức tranh từ khóa của website']));
        self::assertNull($result['read_mode'] ?? null);
    }

    public function test_missing_question_is_a_validation_error(): void
    {
        $this->tool($this->key(301), 'seo.intent_route', [])->assertOk()->assertJsonPath('error.code', -32602);
    }

    /** @param array{0: string, 1: string} $moduleAndOperation */
    private function route(array $moduleAndOperation): void
    {
        [$module, $operation] = $moduleAndOperation;
        $this->evaluator([
            new WeightedEvaluation('confident', $module, [$this->candidate($module, 0.91)]),
            new WeightedEvaluation('confident', $operation, [$this->candidate($operation, 0.88)]),
        ]);
    }

    /** @param list<WeightedEvaluation> $steps */
    private function evaluator(array $steps): void
    {
        $this->app->forgetInstance(\Omnichannel\Addons\AgentRuntime\Routing\LocalAgentToolRouter::class);
        $this->app->instance(WeightedRouteEvaluator::class, new IntentRouteScriptedEvaluator($steps));
    }

    /** @return array{ref: string, semantic_relevance: float, weight: float, score: float, group_id: string, example: string} */
    private function candidate(string $ref, float $score): array
    {
        return ['ref' => $ref, 'semantic_relevance' => $score, 'weight' => 1.0, 'score' => $score, 'group_id' => 'g', 'example' => 'e'];
    }

    private function key(?int $siteId): string
    {
        return app(ExternalAgentConnectionManager::class)
            ->create('Route '.uniqid(), ['seo:analysis:read'], (int) $this->owner->id, (int) $this->owner->id, $siteId)['raw_key'];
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
    }
}

final class IntentRouteScriptedEvaluator implements WeightedRouteEvaluator
{
    private int $index = 0;

    /** @param list<WeightedEvaluation> $steps */
    public function __construct(private readonly array $steps) {}

    public function evaluate(string $query, array $groups): WeightedEvaluation
    {
        $step = $this->steps[$this->index] ?? $this->steps[array_key_last($this->steps)];
        $this->index++;

        return $step;
    }
}

/** Counter kept for the routing-only assertions; nothing in the runtime can call a server model now. */
final class IntentRouteModelSpy
{
    public int $calls = 0;
}

final class IntentRouteTransport implements SeoAccessTransport
{
    /** @var list<string> */
    public array $paths = [];

    /** @var list<int> */
    public array $mintedSites = [];

    public function request(string $method, string $url, array $query = [], ?string $bearer = null, ?array $jsonBody = null): array
    {
        if ($method === 'POST') {
            $this->mintedSites[] = (int) ($jsonBody['site_id'] ?? 0);

            return ['status' => 200, 'json' => ['data' => ['access_url' => 'https://seo-ops.test/api/v1/access/test', 'expires_at' => '2026-12-05T16:00:00+07:00']]];
        }
        $path = str_replace('/api/v1/access/test', '', (string) parse_url($url, PHP_URL_PATH));
        $this->paths[] = $path;
        $data = match ($path) {
            '/keywords' => ['site_ref' => 'site:301', 'topics' => [['topic_ref' => 'topic:5', 'name' => 'Balo', 'keyword_count' => 4, 'coverage' => 'covered']], 'coverage_counts' => ['covered' => 1, 'uncovered' => 0]],
            '/articles' => ['site_ref' => 'site:301', 'items' => [['article_ref' => 'article:10', 'title' => 'Balo laptop', 'status' => 'publish']], 'total' => 1, 'pagination' => ['total' => 1]],
            default => ['site_ref' => 'site:301', 'items' => []],
        };

        return ['status' => 200, 'json' => ['data' => $data]];
    }
}
