<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Api\Auth\ServiceApiCredentialManager;
use App\Api\ExternalAgent\ExternalAgentConnectionManager;
use App\Api\ExternalAgent\ExternalAgentScopeCatalog;
use App\Http\Middleware\EnsureApplicationInstalled;
use App\Models\ApiConnection;
use App\Models\Service;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Omnichannel\Addons\AiPrompt\Enums\ApiConnectionType;
use Omnichannel\Addons\AiPrompt\Services\AiConnectionInventoryService;
use Omnichannel\Addons\AiPrompt\Services\ApiConnectionsListService;
use Omnichannel\Addons\AiPrompt\Support\ApiConnectionProviders;
use Tests\TestCase;
use Tests\Unit\Api\UsesServiceApiCredentialSchema;

final class ExternalAgentConnectionTest extends TestCase
{
    use UsesServiceApiCredentialSchema;

    private User $ownerA;

    private User $ownerB;

    private Site $siteA1;

    private Site $siteA2;

    private Site $siteB1;

    private Service $seoService;

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Feature\Api\Concerns\McpAssertions::register();

        $this->withoutMiddleware(EnsureApplicationInstalled::class);
        $this->bootServiceApiCredentialSchema();
        $this->bootExternalAgentSchemas();

        $this->ownerA = User::query()->create([
            'name' => 'Owner A',
            'email' => 'owner-a-'.uniqid('', true).'@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);

        $this->ownerB = User::query()->create([
            'name' => 'Owner B',
            'email' => 'owner-b-'.uniqid('', true).'@example.test',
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

        $this->seoService = Service::query()->create([
            'name' => 'SEO',
            'slug' => 'seo-content-ai',
            'addon_namespace' => 'App\\Addons\\SeoContentAi\\SeoContentAiServiceProvider',
            'db_connection' => 'omi_seo_ai',
            'is_active' => true,
            'config' => [],
            'service_key' => 'ops-server-secret-key-12345',
        ]);
    }

    public function test_create_stores_hash_only_and_authenticates_mcp_handshake(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $created = $manager->create(
            name: 'Claude Workspace Agent',
            scopes: ExternalAgentScopeCatalog::defaultScopes(),
            userId: (int) $this->ownerA->id,
            accountOwnerId: (int) $this->ownerA->id,
        );

        $connection = $created['connection'];
        $rawKey = $created['raw_key'];

        self::assertStringStartsWith('ext_agent_', $rawKey);
        self::assertNotSame($rawKey, $connection->key_hash);
        self::assertArrayNotHasKey('key_hash', $connection->toArray());

        $row = DB::table('external_agent_connections')->where('id', $connection->id)->first();
        self::assertNotNull($row);
        self::assertSame($connection->key_prefix, $row->key_prefix);
        self::assertNotSame($rawKey, $row->key_hash);

        // Discovery GET
        $this->withHeader('Authorization', 'Bearer '.$rawKey)
            ->getJson('/api/v1/external-agent/mcp')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('connection.id', $connection->id)
            ->assertJsonPath('connection.name', 'Claude Workspace Agent')
            ->assertJsonPath('connection.read_only', false);

        // JSON-RPC initialize
        $this->withHeader('Authorization', 'Bearer '.$rawKey)
            ->postJson('/api/v1/external-agent/mcp', [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'initialize',
                'params' => [],
            ])
            ->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'seo-ops-external-agent-mcp')
            ->assertJsonPath('result.connection.id', $connection->id);

        // JSON-RPC tools/call connection.ping
        $this->withHeader('Authorization', 'Bearer '.$rawKey)
            ->postJson('/api/v1/external-agent/mcp', [
                'jsonrpc' => '2.0',
                'id' => 2,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'connection.ping',
                    'arguments' => [],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('result.structuredContent.ok', true)
            ->assertJsonPath('result.structuredContent.mutated', false)
            ->assertJsonPath('result.structuredContent.connection.id', $connection->id);

        self::assertNotNull($connection->fresh()?->last_connected_at);
    }

    public function test_rejects_invalid_revoked_disabled_ops_key_and_service_api_key(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $created = $manager->create(
            name: 'Agent One',
            scopes: ExternalAgentScopeCatalog::readOnlyScopes(),
            userId: (int) $this->ownerA->id,
            accountOwnerId: (int) $this->ownerA->id,
        );
        $connection = $created['connection'];
        $rawKey = $created['raw_key'];

        // Missing key
        $this->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'external_agent_unauthorized');

        // Invalid key
        $this->withHeader('Authorization', 'Bearer ext_agent_deadbeef_wrongsecret')
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertStatus(401);

        // OPS Server Key cannot authenticate External Agent MCP
        $this->withHeader('Authorization', 'Bearer ops-server-secret-key-12345')
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertStatus(401);

        // ServiceApiCredential (svc_live_*) cannot authenticate External Agent MCP
        $svcKey = app(ServiceApiCredentialManager::class)->create($this->seoService, 'Service Key', ['service:read', 'seo:read'])->rawKey;
        $this->withHeader('Authorization', 'Bearer '.$svcKey)
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertStatus(401);

        // External Agent Key cannot access internal Service API endpoints
        $this->withHeader('Authorization', 'Bearer '.$rawKey)
            ->getJson('/api/v1/services/seo/status')
            ->assertStatus(401);
        $this->withHeader('Authorization', 'Bearer '.$rawKey)
            ->getJson('/api/v1/me/capabilities')
            ->assertStatus(401);

        // Disabled connection is rejected
        $manager->setActive($connection, false);
        $this->withHeader('Authorization', 'Bearer '.$rawKey)
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertMcpError(403)
            ->assertJsonPath('error.code', 'external_agent_disabled');

        // Re-enabled works again, then revoked fails with 401
        $manager->setActive($connection, true);
        $manager->revokeKey($connection);
        $this->withHeader('Authorization', 'Bearer '.$rawKey)
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertStatus(401);
    }

    public function test_independent_connections_do_not_affect_each_other_and_rotation_invalidates_old_key(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $connA = $manager->create('Agent A', ['prompt:read'], (int) $this->ownerA->id, (int) $this->ownerA->id);
        $connB = $manager->create('Agent B', ['prompt:read', 'project:read'], (int) $this->ownerA->id, (int) $this->ownerA->id);

        // Rotate A -> old A key fails, new A key works, B key unaffected
        $rotatedA = $manager->rotateKey($connA['connection']);

        $this->withHeader('Authorization', 'Bearer '.$connA['raw_key'])
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertStatus(401);

        $this->withHeader('Authorization', 'Bearer '.$rotatedA['raw_key'])
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'connection.ping', 'arguments' => []]])
            ->assertOk()
            ->assertJsonPath('result.structuredContent.connection.id', $connA['connection']->id);

        $this->withHeader('Authorization', 'Bearer '.$connB['raw_key'])
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'connection.ping', 'arguments' => []]])
            ->assertOk()
            ->assertJsonPath('result.structuredContent.connection.id', $connB['connection']->id);

        // Revoke A -> B still works
        $manager->revokeKey($connA['connection']);
        $this->withHeader('Authorization', 'Bearer '.$rotatedA['raw_key'])
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertStatus(401);
        $this->withHeader('Authorization', 'Bearer '.$connB['raw_key'])
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertOk();
    }

    public function test_permission_scopes_and_site_tenant_isolation(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);

        // Forbidden scopes are rejected on creation
        foreach (ExternalAgentScopeCatalog::forbiddenScopes() as $forbidden) {
            try {
                $manager->create('Bad Scope', [$forbidden], (int) $this->ownerA->id, (int) $this->ownerA->id);
                self::fail("Expected InvalidArgumentException for forbidden scope '{$forbidden}'.");
            } catch (InvalidArgumentException) {
                // expected
            }
        }

        // Read-only connection bound to siteA1
        $readOnly = $manager->create(
            name: 'Audit Agent',
            scopes: ExternalAgentScopeCatalog::readOnlyScopes(),
            userId: (int) $this->ownerA->id,
            accountOwnerId: (int) $this->ownerA->id,
            siteId: (int) $this->siteA1->id,
        );

        // Allowed scope + matching site passes
        $this->withHeaders([
            'Authorization' => 'Bearer '.$readOnly['raw_key'],
            'X-Site-Ref' => 'site:'.$this->siteA1->id,
        ])->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'connection.ping',
                'arguments' => ['required_scope' => 'prompt:read'],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('result.structuredContent.connection.read_only', true);

        // Write scope denied on read-only connection
        $this->withHeaders([
            'Authorization' => 'Bearer '.$readOnly['raw_key'],
            'X-Site-Ref' => 'site:'.$this->siteA1->id,
        ])->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'connection.ping',
                'arguments' => ['required_scope' => 'article:result:write'],
            ],
        ])
            ->assertMcpError(403)
            ->assertJsonPath('error.code', -32003);

        // Different site denied
        $this->withHeaders([
            'Authorization' => 'Bearer '.$readOnly['raw_key'],
            'X-Site-Ref' => 'site:'.$this->siteA2->id,
        ])->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'ping',
        ])
            ->assertMcpError(403)
            ->assertJsonPath('error.code', 'external_agent_site_scope_denied');

        // Unbound site connection for ownerA cannot access ownerB's site
        $ownerAConn = $manager->create(
            name: 'Owner A All Sites',
            scopes: ExternalAgentScopeCatalog::defaultScopes(),
            userId: (int) $this->ownerA->id,
            accountOwnerId: (int) $this->ownerA->id,
        );
        $this->withHeaders([
            'Authorization' => 'Bearer '.$ownerAConn['raw_key'],
            'X-Site-Ref' => 'site:'.$this->siteB1->id,
        ])->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'ping',
        ])
            ->assertMcpError(403)
            ->assertJsonPath('error.code', 'external_agent_site_scope_denied');
    }

    public function test_granting_write_scope_to_read_only_connection_applies_to_same_key_without_rotation(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $created = $manager->create(
            name: 'Upgrade Agent',
            scopes: ExternalAgentScopeCatalog::readOnlyScopes(),
            userId: (int) $this->ownerA->id,
            accountOwnerId: (int) $this->ownerA->id,
        );
        $headers = ['Authorization' => 'Bearer '.$created['raw_key']];
        $listTools = fn (int $id): array => array_column(
            $this->withHeaders($headers)->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/list'])
                ->assertOk()->json('result.tools'),
            'name',
        );
        $pingWrite = fn (int $id) => $this->withHeaders($headers)->postJson('/api/v1/external-agent/mcp', [
            'jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call',
            'params' => ['name' => 'connection.ping', 'arguments' => ['required_scope' => 'article:result:write']],
        ]);

        $before = $listTools(1);
        self::assertCount(6, $before);
        self::assertNotContains('article.result_write', $before);
        self::assertNotContains('project.item_skip', $before);
        $pingWrite(2)->assertMcpError(403)->assertJsonPath('error.code', -32003);

        // Same flow as EditExternalAgentApiConnection::save(): scopes change, key is NOT rotated.
        $updated = $manager->updateSettings(
            connection: $created['connection'],
            name: 'Upgrade Agent',
            scopes: ExternalAgentScopeCatalog::allowedScopes(),
            siteId: null,
            active: true,
        );
        self::assertSame($created['connection']->key_hash, $updated->key_hash);
        self::assertContains('article:result:write', $updated->fresh()->scopeList());

        $after = $listTools(3);
        self::assertCount(8, $after);
        self::assertContains('article.result_write', $after);
        self::assertContains('project.item_skip', $after);
        $pingWrite(4)->assertOk()
            ->assertJsonPath('result.structuredContent.ok', true)
            ->assertJsonPath('result.structuredContent.checked_scope', 'article:result:write')
            ->assertJsonPath('result.structuredContent.connection.read_only', false);

        // Revoking the write scope again removes the tools on the very next request (no cached scopes).
        $manager->updateSettings($updated, 'Upgrade Agent', ExternalAgentScopeCatalog::readOnlyScopes(), null, true);
        self::assertCount(6, $listTools(5));
    }

    public function test_external_agent_is_isolated_from_ai_providers_and_listed_in_api_connectors(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $created = $manager->create(
            name: 'External MCP Connector',
            scopes: ExternalAgentScopeCatalog::readOnlyScopes(),
            userId: (int) $this->ownerA->id,
            accountOwnerId: (int) $this->ownerA->id,
        );

        self::assertFalse(ApiConnectionProviders::isAi(ApiConnectionProviders::EXTERNAL_AGENT_MCP));
        self::assertTrue(ApiConnectionProviders::isExternalAgent(ApiConnectionProviders::EXTERNAL_AGENT_MCP));
        self::assertSame(
            ApiConnectionType::ExternalAgent,
            ApiConnectionProviders::connectionType(ApiConnectionProviders::EXTERNAL_AGENT_MCP),
        );

        // Not in AI connection inventory
        $aiInventory = app(AiConnectionInventoryService::class)->configuredAiConnections((int) $this->ownerA->id);
        self::assertCount(0, $aiInventory);
        self::assertCount(0, ApiConnection::query()->get());

        // Present in API Connections list
        $list = app(ApiConnectionsListService::class)->recordsForUser((int) $this->ownerA->id);
        $found = $list->first(
            static fn ($row): bool => (string) $row->getKey() === 'ext_agent:'.$created['connection']->id,
        );
        self::assertNotNull($found);
        self::assertSame(ApiConnectionType::ExternalAgent->value, $found->getAttribute('connection_type'));
        self::assertSame(ApiConnectionProviders::EXTERNAL_AGENT_MCP, $found->getAttribute('provider'));
    }

    private function bootExternalAgentSchemas(): void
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

        Schema::dropIfExists('api_connections');
        Schema::create('api_connections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('provider');
            $table->string('name');
            $table->text('api_key')->nullable();
            $table->string('status')->default('active');
            $table->boolean('is_global')->default(false);
            $table->string('connection_type')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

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

        foreach ([
            'seo_gsc_master_connections',
            'seo_dataforseo_connections',
            'seo_serp_provider_connections',
            'seo_extended_provider_connections',
        ] as $tbl) {
            Schema::connection('mysql')->dropIfExists($tbl);
            Schema::connection('mysql')->create($tbl, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('provider')->nullable();
                $table->string('name')->nullable();
                $table->string('login')->nullable();
                $table->string('status')->nullable();
                $table->boolean('is_global')->default(false);
                $table->timestamps();
            });
        }
    }
}
