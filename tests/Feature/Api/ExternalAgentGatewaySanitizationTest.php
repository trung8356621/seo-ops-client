<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Api\ExternalAgent\Contracts\ExternalAgentObjectDataProvider;
use App\Api\ExternalAgent\Contracts\ExternalAgentPromptMcpProvider;
use App\Api\ExternalAgent\Contracts\ExternalAgentSeoAnalysisProvider;
use App\Api\ExternalAgent\ExternalAgentConnectionManager;
use App\Api\ExternalAgent\ExternalAgentContext;
use App\Http\Middleware\EnsureApplicationInstalled;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Gateway boundary: no raw infrastructure message, minted SEO Access URL, access token, connection key or
 * server path reaches the External Agent (Content Project and SEO Analysis tools alike), while business
 * error codes and safe validation messages stay unchanged.
 */
final class ExternalAgentGatewaySanitizationTest extends TestCase
{
    private const LEAKY_URL = 'https://seo-ops.test/api/v1/access/access_tmp_f53dcc27_MVrlqn1PjLHwZ_AoExCKv2WoaN5n/articles?task=low_score';

    private const FORBIDDEN = ['access_tmp_', '/api/v1/access/', 'MVrlqn1PjLHwZ', 'ext_agent_deadbeef_', '/www/wwwroot', 'super-secret-db-pass', 'sk-live'];

    private User $owner;

    private GatewayFakeObjectData $objects;

    private GatewayFakePrompt $prompts;

    private GatewayFakeSeo $seo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureApplicationInstalled::class);
        $this->bootSchemas();
        $this->owner = User::query()->create([
            'name' => 'Gateway owner', 'email' => 'gw-'.uniqid('', true).'@example.test',
            'password' => Hash::make('password'), 'role' => User::ROLE_OWNER, 'status' => User::STATUS_NORMAL,
        ]);
        Site::query()->forceCreate(['id' => 501, 'user_id' => $this->owner->id, 'domain' => 'gw.test', 'status' => 'active', 'ssl' => true]);

        $this->objects = new GatewayFakeObjectData();
        $this->prompts = new GatewayFakePrompt();
        $this->seo = new GatewayFakeSeo();
        $this->app->instance(ExternalAgentObjectDataProvider::class, $this->objects);
        $this->app->instance(ExternalAgentPromptMcpProvider::class, $this->prompts);
        $this->app->instance(ExternalAgentSeoAnalysisProvider::class, $this->seo);
    }

    public function test_content_project_transport_failures_return_safe_temporary_error(): void
    {
        $key = $this->key(['prompt:read', 'project:read']);
        $this->objects->throw = new ConnectionException('cURL error 28: timed out for '.self::LEAKY_URL);
        $this->prompts->throw = new ConnectionException('cURL error 7: refused '.self::LEAKY_URL);

        foreach ([
            ['project.object_info', ['object_type' => 'month', 'object_id' => '2026-12']],
            ['article.single', ['article_id' => 7]],
            ['prompt.step_input', ['step' => 'outline', 'article_id' => 7]],
            ['prompt.get', []],
        ] as [$tool, $args]) {
            $response = $this->tool($key, $tool, $args);
            $response->assertOk()->assertJsonPath('error.code', -32000)
                ->assertJsonPath('error.data.http_status', 503)
                ->assertJsonPath('error.data.error_code', 'temporary_error');
            $this->assertNoLeak($response, $tool);
        }
    }

    public function test_engine_errors_return_generic_internal_error_without_paths(): void
    {
        $key = $this->key(['project:read']);
        $this->objects->throw = new \TypeError('Argument #1 must be of type int, string given, called in /www/wwwroot/seo-ops-addons/content-projects/src/X.php on line 42');

        $response = $this->tool($key, 'article.single', ['article_id' => 7]);
        $response->assertJsonPath('error.code', -32603)->assertJsonPath('error.data.error_code', 'internal_error');
        self::assertStringNotContainsString('Argument #1', (string) $response->getContent());
        $this->assertNoLeak($response, 'article.single');
    }

    public function test_business_error_codes_and_safe_messages_are_unchanged(): void
    {
        $key = $this->key(['prompt:read', 'project:read']);

        $this->objects->throw = new \RuntimeException('Article 7 is not in this connection scope.', 404);
        $this->tool($key, 'article.single', ['article_id' => 7])
            ->assertJsonPath('error.code', -32004)
            ->assertJsonPath('error.message', 'Article 7 is not in this connection scope.')
            ->assertJsonPath('error.data.error_code', 'not_found');

        $this->objects->throw = new \InvalidArgumentException('step must be one of: outline, article, faq.');
        $this->tool($key, 'prompt.step_input', ['step' => 'x', 'article_id' => 7])
            ->assertJsonPath('error.code', -32602)
            ->assertJsonPath('error.message', 'step must be one of: outline, article, faq.');

        $this->objects->throw = new \RuntimeException('Project item is locked by another run.', 409);
        $this->tool($key, 'project.object_info', ['object_type' => 'month', 'object_id' => '2026-12'])
            ->assertJsonPath('error.code', -32009)
            ->assertJsonPath('error.message', 'Project item is locked by another run.');

        $this->prompts->throw = new \RuntimeException('No prompt is bound for content_type faq.');
        $this->tool($key, 'prompt.get', ['content_type' => 'faq'])
            ->assertJsonPath('error.code', -32002)
            ->assertJsonPath('error.message', 'No prompt is bound for content_type faq.');

        // Gateway-level validation and scope errors are untouched.
        $this->tool($key, 'article.single', ['article_id' => 'abc'])
            ->assertJsonPath('error.code', -32602)->assertJsonPath('error.message', 'Positive integer article_id is required.');
        $this->tool($key, 'seo.site_list')
            ->assertJsonPath('error.code', -32003)->assertJsonPath('error.data.required_scope', 'seo:analysis:read');
    }

    public function test_business_messages_keep_their_code_but_lose_embedded_secrets(): void
    {
        $key = $this->key(['project:read']);
        $this->objects->throw = new \RuntimeException(
            'Upstream refused Bearer abcdefghijklmnopqrstuvwxyz0123 for ext_agent_deadbeef_ABCDEFGHIJKLMNOPQRSTUV via '
            .self::LEAKY_URL.' (password=super-secret-db-pass, sk-liveABCDEFGHIJKLMNOPQRSTUVWX) in /www/wwwroot/seo-ops-client/app/Y.php',
            409,
        );

        $response = $this->tool($key, 'project.object_info', ['object_type' => 'month', 'object_id' => '2026-12']);
        $response->assertJsonPath('error.code', -32009);
        self::assertStringContainsString('Upstream refused', (string) $response->json('error.message'));
        self::assertStringContainsString('[redacted]', (string) $response->json('error.message'));
        $this->assertNoLeak($response, 'project.object_info');
    }

    public function test_seo_analysis_failures_share_the_same_boundary(): void
    {
        $key = $this->key(['seo:analysis:read']);

        $this->seo->throw = new ConnectionException('cURL error 28: timed out for '.self::LEAKY_URL);
        $response = $this->tool($key, 'seo.data_read', ['site_id' => 501, 'resource' => 'articles']);
        $response->assertJsonPath('error.code', -32000)->assertJsonPath('error.data.error_code', 'temporary_error');
        $this->assertNoLeak($response, 'seo.data_read');

        $this->seo->throw = new \RuntimeException('Dataset belongs to another site.', 403);
        $this->tool($key, 'seo.dataset_read', ['dataset_id' => 'x'])
            ->assertJsonPath('error.code', -32003)->assertJsonPath('error.message', 'Dataset belongs to another site.');

        $this->seo->throw = new \InvalidArgumentException('resource must be one of: site, articles.');
        $this->tool($key, 'seo.data_read', ['site_id' => 501])
            ->assertJsonPath('error.code', -32602)->assertJsonPath('error.message', 'resource must be one of: site, articles.');
    }

    public function test_tool_results_never_carry_internal_access_urls_or_keys(): void
    {
        $key = $this->key(['project:read', 'seo:analysis:read']);
        $this->objects->result = [
            'note' => 'source '.self::LEAKY_URL,
            'nested' => ['key' => 'ext_agent_deadbeef_ABCDEFGHIJKLMNOPQRSTUV'],
            'article_html' => '<a href="https://example.com/?key=public-value">Bearer tokens explained</a>',
        ];
        $response = $this->tool($key, 'project.object_info', ['object_type' => 'month', 'object_id' => '2026-12']);
        $this->assertNoLeak($response, 'project.object_info');
        // Legitimate article content is not altered (an agent may write it back).
        self::assertSame($this->objects->result['article_html'], $response->json('result.structuredContent.article_html'));

        $this->seo->result = ['request' => 'GET '.self::LEAKY_URL];
        $this->assertNoLeak($this->tool($key, 'seo.site_list'), 'seo.site_list');
    }

    public function test_failure_log_names_tool_and_class_but_never_the_message(): void
    {
        $key = $this->key(['project:read']);
        $connectionId = (int) \App\Models\ExternalAgentConnection::query()->latest('id')->value('id');
        Log::spy();
        $this->objects->throw = new ConnectionException('cURL error 28: timed out for '.self::LEAKY_URL);

        $this->tool($key, 'project.object_info', ['object_type' => 'month', 'object_id' => '2026-12'])->assertJsonPath('error.code', -32000);

        Log::shouldHaveReceived('warning')->withArgs(function (string $event, array $context) use ($connectionId): bool {
            $encoded = (string) json_encode($context);

            return $event === 'external_agent.mcp.tool_failed'
                && $context['tool'] === 'project.object_info'
                && $context['connection_id'] === $connectionId
                && $context['exception'] === ConnectionException::class
                && ! str_contains($encoded, 'access_tmp') && ! str_contains($encoded, 'cURL');
        })->once();
    }

    private function assertNoLeak(TestResponse $response, string $tool): void
    {
        $body = (string) $response->getContent();
        foreach (self::FORBIDDEN as $needle) {
            self::assertStringNotContainsString($needle, $body, "{$tool} response leaks {$needle}");
        }
    }

    /** @param list<string> $scopes */
    private function key(array $scopes): string
    {
        return app(ExternalAgentConnectionManager::class)
            ->create('GW '.uniqid(), $scopes, (int) $this->owner->id, (int) $this->owner->id, null)['raw_key'];
    }

    private function tool(string $key, string $name, array $arguments = []): TestResponse
    {
        return $this->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments],
        ], ['Authorization' => 'Bearer '.$key]);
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

final class GatewayFakeObjectData implements ExternalAgentObjectDataProvider
{
    public ?\Throwable $throw = null;

    /** @var array<string, mixed> */
    public array $result = ['ok' => true];

    public function getObjectInfo(ExternalAgentContext $context, string $objectType, string $objectId): array { return $this->run(); }

    public function getObjectItem(ExternalAgentContext $context, string $objectType, string $objectId, int $index, array $options = []): array { return $this->run(); }

    public function getSingleArticle(ExternalAgentContext $context, int $articleId): array { return $this->run(); }

    public function getStepInput(ExternalAgentContext $context, array $arguments): array { return $this->run(); }

    private function run(): array
    {
        if ($this->throw !== null) {
            throw $this->throw;
        }

        return $this->result;
    }
}

final class GatewayFakePrompt implements ExternalAgentPromptMcpProvider
{
    public ?\Throwable $throw = null;

    public function getPromptBundle(ExternalAgentContext $context, ?string $contentType = null): array
    {
        if ($this->throw !== null) {
            throw $this->throw;
        }

        return ['versioning' => ['bundle_sha256' => 'x']];
    }
}

final class GatewayFakeSeo implements ExternalAgentSeoAnalysisProvider
{
    public ?\Throwable $throw = null;

    /** @var array<string, mixed> */
    public array $result = ['sites' => []];

    public function listSites(ExternalAgentContext $context): array { return $this->run(); }

    public function readData(ExternalAgentContext $context, array $arguments): array { return $this->run(); }

    public function prepareContext(ExternalAgentContext $context, array $arguments): array { return $this->run(); }

    public function exportDataset(ExternalAgentContext $context, array $arguments): array { return $this->run(); }

    public function readDataset(ExternalAgentContext $context, array $arguments): array { return $this->run(); }

    private function run(): array
    {
        if ($this->throw !== null) {
            throw $this->throw;
        }

        return $this->result;
    }
}
