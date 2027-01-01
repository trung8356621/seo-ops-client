<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Api\ExternalAgent\Contracts\ExternalAgentManagerDataProvider;
use App\Api\ExternalAgent\Contracts\ExternalAgentObjectDataProvider;
use App\Api\ExternalAgent\Contracts\ExternalAgentPromptMcpProvider;
use App\Api\ExternalAgent\Contracts\ExternalAgentSeoAnalysisProvider;
use App\Api\ExternalAgent\ExternalAgentConnectionManager;
use App\Api\ExternalAgent\ExternalAgentResourceScope;
use App\Api\ExternalAgent\ExternalAgentScopeCatalog;
use App\Core\Permissions\SeoRoleAssignment;
use App\Http\Middleware\EnsureApplicationInstalled;
use App\Models\ExternalAgentConnection;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Native Manager Platform backend: Manager-only access (re-checked every request), Exclude Sites scope,
 * and the read-only Manager API. Runs on in-memory sqlite only; no real storage is touched.
 */
final class ExternalAgentNativeManagerTest extends TestCase
{
    private User $owner;

    private User $otherOwner;

    private User $staffManager;

    private User $staffPlanner;

    /** @var array<int, string|null> user id → SEO short rank (fake resolver) */
    private array $ranks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureApplicationInstalled::class);
        $this->bootSchema();

        $ranks = &$this->ranks;
        $this->app->instance(SeoRoleAssignment::class, new class($ranks) extends SeoRoleAssignment
        {
            /** @param array<int, string|null> $ranks */
            public function __construct(private array &$ranks) {}

            public function resolveShortRank(User $user): ?string
            {
                return $this->ranks[(int) $user->id] ?? null;
            }
        });

        $this->owner = $this->user('Owner', User::ROLE_OWNER);
        $this->otherOwner = $this->user('Other owner', User::ROLE_OWNER);
        $this->staffManager = $this->user('Staff manager', User::ROLE_STAFF, $this->owner->id);
        $this->staffPlanner = $this->user('Staff planner', User::ROLE_STAFF, $this->owner->id);
        $this->ranks[(int) $this->staffManager->id] = User::SEO_ROLE_MANAGER;
        $this->ranks[(int) $this->staffPlanner->id] = User::SEO_ROLE_PLANNER;

        foreach ([101, 102, 103] as $id) {
            Site::query()->forceCreate(['id' => $id, 'user_id' => $this->owner->id, 'domain' => "site{$id}.test", 'status' => 'active', 'ssl' => true]);
        }
        Site::query()->forceCreate(['id' => 201, 'user_id' => $this->otherOwner->id, 'domain' => 'other201.test', 'status' => 'active', 'ssl' => true]);
    }

    public function test_existing_include_keys_keep_their_scope(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $scope = app(ExternalAgentResourceScope::class);

        $one = $manager->create('One site', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->owner->id, (int) $this->owner->id, 102)['connection'];
        $all = $manager->create('All sites', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->owner->id, (int) $this->owner->id)['connection'];

        self::assertSame(ExternalAgentConnection::AUDIENCE_EXTERNAL, $one->audienceType());
        self::assertSame(ExternalAgentConnection::SITE_MODE_INCLUDE, $one->siteMode());
        self::assertSame([102], $scope->effectiveSiteIds($one));
        self::assertTrue($one->allowsSite(102));
        self::assertFalse($one->allowsSite(101));
        self::assertSame([101, 102, 103], $scope->effectiveSiteIds($all));
    }

    public function test_exclude_mode_is_account_sites_minus_excluded_and_new_sites_join(): void
    {
        $created = app(ExternalAgentConnectionManager::class)->createDesktopManager('Desk', (int) $this->owner->id, excludedSiteIds: [103]);
        $conn = $created['connection'];
        $scope = app(ExternalAgentResourceScope::class);

        self::assertTrue($conn->isDesktopManager());
        self::assertTrue($conn->isReadOnly());
        self::assertSame(ExternalAgentScopeCatalog::desktopManagerScopes(), $conn->scopeList());
        self::assertSame([101, 102], $scope->effectiveSiteIds($conn));
        self::assertFalse($scope->allowsSite($conn, 201), 'another account site is never in scope');

        Site::query()->forceCreate(['id' => 104, 'user_id' => $this->owner->id, 'domain' => 'site104.test', 'status' => 'active', 'ssl' => true]);
        self::assertSame([101, 102, 104], $scope->effectiveSiteIds($conn->fresh()));

        Site::query()->whereKey(101)->delete();
        self::assertSame([102, 104], $scope->effectiveSiteIds($conn->fresh()), 'site removed from the account leaves issued keys');
    }

    public function test_issued_desktop_keys_follow_the_manager_scopes_and_external_keys_keep_theirs(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $desk = $manager->createDesktopManager('Old desk', (int) $this->owner->id, excludedSiteIds: [103]);
        // Keys issued earlier: one with a shorter list, one that somehow carries a write scope.
        foreach ([['seo:analysis:read'], [], ['article:result:write']] as $stored) {
            $desk['connection']->forceFill(['scopes' => $stored])->save();
            $summary = $this->withHeader('Authorization', 'Bearer '.$desk['raw_key'])->getJson('/api/v1/external-agent/mcp')->assertOk()->json('connection');
            self::assertSame(['prompt:read', 'project:read', 'seo:analysis:read'], $summary['scopes']);
            self::assertTrue($summary['read_only'], 'never a write scope');
            self::assertSame([103], $summary['excluded_site_ids']);
        }
        self::assertSame($desk['connection']->key_hash, $desk['connection']->fresh()->key_hash, 'same key, nothing re-issued');
        self::assertSame([101, 102], app(ExternalAgentResourceScope::class)->effectiveSiteIds($desk['connection']->fresh()));

        $external = $manager->create('Agent', ['prompt:read'], (int) $this->owner->id, (int) $this->owner->id);
        self::assertSame(['prompt:read'], $external['connection']->fresh()->scopeList());
        self::assertFalse($external['connection']->fresh()->hasScope('seo:analysis:read'));
    }

    public function test_ai_sessions_of_the_desktop_are_offered_the_seo_tools_only(): void
    {
        foreach ([ExternalAgentPromptMcpProvider::class, ExternalAgentObjectDataProvider::class, ExternalAgentSeoAnalysisProvider::class] as $provider) {
            $this->app->instance($provider, $this->createStub($provider));
        }
        $manager = app(ExternalAgentConnectionManager::class);
        $names = fn (string $key, string $style): array => array_column($this->withHeaders(['Authorization' => 'Bearer '.$key, 'X-SEO-OPS-Tool-Names' => $style])
            ->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->json('result.tools'), 'name');
        $desk = $manager->createDesktopManager('Desk', (int) $this->owner->id)['raw_key'];

        self::assertContains('prompt.get', $names($desk, 'canonical'));
        self::assertContains('seo.site_list', $names($desk, 'canonical'));
        $offered = $names($desk, 'native');
        self::assertContains('seo_site_list', $offered);
        self::assertSame([], array_values(array_filter($offered, static fn (string $n): bool => ! str_starts_with($n, 'seo_') && $n !== 'connection_ping')));

        $agent = $manager->create('Agent', ['prompt:read'], (int) $this->owner->id, (int) $this->owner->id)['raw_key'];
        self::assertContains('prompt_get', $names($agent, 'native'), 'an External Agent keeps its list');
    }

    public function test_only_the_desktop_connection_gets_the_higher_call_limit(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $limit = fn (string $key): string => (string) $this->withHeader('Authorization', 'Bearer '.$key)
            ->getJson('/api/v1/external-agent/mcp')->assertOk()->headers->get('X-RateLimit-Limit');

        self::assertSame('1200', $limit($manager->createDesktopManager('Desk', (int) $this->owner->id)['raw_key']));
        self::assertSame('60', $limit($manager->create('Agent', ['seo:analysis:read'], (int) $this->owner->id, (int) $this->owner->id)['raw_key']));
    }

    public function test_exclusions_must_belong_to_the_account(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(ExternalAgentConnectionManager::class)->createDesktopManager('Desk', (int) $this->owner->id, excludedSiteIds: [201]);
    }

    public function test_only_manager_or_above_can_get_a_desktop_manager_key(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        self::assertTrue($manager->createDesktopManager('Owner desk', (int) $this->owner->id)['connection']->isDesktopManager());
        self::assertTrue($manager->createDesktopManager('Staff desk', (int) $this->staffManager->id)['connection']->isDesktopManager());

        $this->expectException(InvalidArgumentException::class);
        $manager->createDesktopManager('Planner desk', (int) $this->staffPlanner->id);
    }

    public function test_session_verifies_manager_and_reports_scope(): void
    {
        $key = app(ExternalAgentConnectionManager::class)->createDesktopManager('Desk', (int) $this->staffManager->id, excludedSiteIds: [103])['raw_key'];

        $this->withHeader('Authorization', 'Bearer '.$key)
            ->getJson('/api/v1/external-agent/manager/session')
            ->assertOk()
            ->assertJsonPath('principal.user_id', (int) $this->staffManager->id)
            ->assertJsonPath('principal.seo_role', 'manager')
            ->assertJsonPath('principal.manager', true)
            ->assertJsonPath('connection.audience', 'desktop_manager')
            ->assertJsonPath('connection.read_only', true)
            ->assertJsonPath('scope.mode', 'exclude')
            ->assertJsonPath('scope.excluded_site_ids', [103])
            ->assertJsonPath('scope.effective_site_ids', [101, 102])
            ->assertJsonMissingPath('principal.email');

        $this->withHeader('Authorization', 'Bearer '.$key)
            ->getJson('/api/v1/external-agent/mcp')
            ->assertOk()
            ->assertJsonPath('connection.site_mode', 'exclude')
            ->assertJsonPath('connection.excluded_site_ids', [103])
            ->assertJsonPath('connection.audience', 'desktop_manager');
    }

    public function test_demotion_block_and_account_move_revoke_issued_keys_on_next_request(): void
    {
        $key = app(ExternalAgentConnectionManager::class)->createDesktopManager('Desk', (int) $this->staffManager->id)['raw_key'];
        $auth = ['Authorization' => 'Bearer '.$key];

        $this->withHeaders($auth)->getJson('/api/v1/external-agent/mcp')->assertOk();

        // Demoted to planner → every endpoint refuses, including MCP.
        $this->ranks[(int) $this->staffManager->id] = User::SEO_ROLE_PLANNER;
        $this->withHeaders($auth)->getJson('/api/v1/external-agent/mcp')->assertStatus(403)->assertJsonPath('error.code', 'manager_required');
        $this->withHeaders($auth)->getJson('/api/v1/external-agent/manager/session')->assertStatus(403)->assertJsonPath('error.code', 'manager_required');

        // Restored, then blocked.
        $this->ranks[(int) $this->staffManager->id] = User::SEO_ROLE_MANAGER;
        $this->withHeaders($auth)->getJson('/api/v1/external-agent/manager/session')->assertOk();
        $this->staffManager->forceFill(['status' => User::STATUS_BLOCK])->save();
        $this->withHeaders($auth)->getJson('/api/v1/external-agent/manager/session')->assertStatus(403);

        // Unblocked but moved to another account.
        $this->staffManager->forceFill(['status' => User::STATUS_NORMAL, 'parent_id' => $this->otherOwner->id])->save();
        $this->withHeaders($auth)->getJson('/api/v1/external-agent/manager/session')->assertStatus(403);
    }

    public function test_excluded_site_is_refused_by_the_gateway(): void
    {
        $key = app(ExternalAgentConnectionManager::class)->createDesktopManager('Desk', (int) $this->owner->id, excludedSiteIds: [103])['raw_key'];
        $auth = ['Authorization' => 'Bearer '.$key];

        $this->withHeaders($auth + ['X-Site-Id' => '101'])->getJson('/api/v1/external-agent/mcp')->assertOk();
        $this->withHeaders($auth + ['X-Site-Id' => '103'])->getJson('/api/v1/external-agent/mcp')
            ->assertStatus(403)->assertJsonPath('error.code', 'external_agent_site_scope_denied');
        $this->withHeaders($auth + ['X-Site-Id' => '201'])->getJson('/api/v1/external-agent/mcp')->assertStatus(403);

        $this->withHeaders($auth)->getJson('/api/v1/external-agent/manager/metrics?site_id=103')
            ->assertStatus(403);
    }

    public function test_external_keys_are_unchanged_but_manager_api_still_requires_manager(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $plannerKey = $manager->create('Planner agent', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->staffPlanner->id, (int) $this->owner->id)['raw_key'];
        $ownerKey = $manager->create('Owner agent', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->owner->id, (int) $this->owner->id)['raw_key'];

        $this->withHeader('Authorization', 'Bearer '.$plannerKey)->getJson('/api/v1/external-agent/mcp')->assertOk();
        $this->withHeader('Authorization', 'Bearer '.$plannerKey)->getJson('/api/v1/external-agent/manager/session')
            ->assertStatus(403)->assertJsonPath('error.code', 'manager_required');
        $this->withHeader('Authorization', 'Bearer '.$ownerKey)->getJson('/api/v1/external-agent/manager/session')
            ->assertOk()->assertJsonPath('connection.audience', 'external')->assertJsonPath('scope.mode', 'include');
    }

    public function test_metrics_report_unavailable_without_provider_and_use_provider_when_bound(): void
    {
        $key = app(ExternalAgentConnectionManager::class)->createDesktopManager('Desk', (int) $this->owner->id)['raw_key'];
        $auth = ['Authorization' => 'Bearer '.$key];

        $this->withHeaders($auth)->getJson('/api/v1/external-agent/manager/metrics')->assertStatus(422);
        $res = $this->withHeaders($auth)->getJson('/api/v1/external-agent/manager/metrics?site_id=101&data_language=vi')->assertOk();
        if (! app()->bound(ExternalAgentManagerDataProvider::class)) {
            self::assertSame('unavailable', $res->json('availability')['articles.without_internal_links']['status'] ?? null);
        }

        $this->app->instance(ExternalAgentManagerDataProvider::class, new class implements ExternalAgentManagerDataProvider
        {
            public array $calls = [];

            public function metrics(int $siteId, ?string $dataLanguage): array
            {
                return [
                    'data' => ['articles' => ['without_internal_links' => $siteId === 101 && $dataLanguage === 'vi' ? 7 : -1, 'with_internal_links' => 3, 'internal_link_unknown' => 0]],
                    'availability' => ['articles.without_internal_links' => ['status' => 'ok']],
                ];
            }

            public function checkTargets(int $siteId, array $targets): array
            {
                $out = [];
                foreach ($targets as $t) {
                    $out[$t['id']] = ['status' => $t['id'] === 'article:1' ? 'ok' : 'missing'];
                }

                return $out;
            }
        });

        $this->withHeaders($auth)->getJson('/api/v1/external-agent/manager/metrics?site_id=site:101&data_language=vi')
            ->assertOk()
            ->assertJsonPath('data.articles.without_internal_links', 7)
            ->assertJsonPath('data_language', 'vi');
    }

    public function test_seo_provider_counts_internal_links_on_the_data_read_base_query(): void
    {
        if (! class_exists(\Omnichannel\Addons\AgentRuntime\ExternalAgent\ExternalAgentManagerDataService::class)) {
            self::markTestSkipped('agent-runtime addon not installed');
        }
        $conn = 'omi_seo_ai';
        Schema::connection($conn)->dropIfExists('articles');
        Schema::connection($conn)->create('articles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('site_id');
            $table->string('title')->nullable();
            $table->string('status')->default('draft');
            $table->string('language')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::connection($conn)->dropIfExists('seo_article_profiles');
        Schema::connection($conn)->create('seo_article_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('article_id');
            $table->integer('internal_link_count')->nullable();
            $table->timestamps();
        });
        Schema::connection($conn)->dropIfExists('keywords');
        Schema::connection($conn)->create('keywords', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('site_id')->nullable();
            $table->string('keyword')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        $db = \Illuminate\Support\Facades\DB::connection($conn);
        // site 101 vi: 2 with links, 1 unknown (no profile), 1 null; 1 draft and 1 trashed (neither is counted); 1 en without; site 102: 1
        $rows = [
            [1, 101, 'publish', 'vi', 3], [2, 101, 'publish', 'vi', 1], [3, 101, 'draft', 'vi', 0], [4, 101, 'publish', 'vi', false],
            [5, 101, 'publish', 'vi', null], [6, 101, 'trash', 'vi', 0], [7, 101, 'publish', 'en', 0], [8, 102, 'publish', 'vi', 0],
        ];
        foreach ($rows as [$id, $site, $status, $lang, $links]) {
            $db->table('articles')->insert(['id' => $id, 'site_id' => $site, 'title' => 'A'.$id, 'status' => $status, 'language' => $lang]);
            if ($links !== false) {
                $db->table('seo_article_profiles')->insert(['article_id' => $id, 'internal_link_count' => $links]);
            }
        }
        $db->table('keywords')->insert([['id' => 1, 'site_id' => 101, 'keyword' => 'k1'], ['id' => 2, 'site_id' => 102, 'keyword' => 'k2']]);

        $this->app->instance(ExternalAgentManagerDataProvider::class, app(\Omnichannel\Addons\AgentRuntime\ExternalAgent\ExternalAgentManagerDataService::class));
        $key = app(ExternalAgentConnectionManager::class)->createDesktopManager('Desk', (int) $this->owner->id)['raw_key'];
        $auth = ['Authorization' => 'Bearer '.$key];

        $this->withHeaders($auth)->getJson('/api/v1/external-agent/manager/metrics?site_id=101&data_language=vi')
            ->assertOk()
            ->assertJsonPath('data.articles.total', 4)
            ->assertJsonPath('data.articles.with_internal_links', 2)
            ->assertJsonPath('data.articles.without_internal_links', 0)
            ->assertJsonPath('data.articles.internal_link_unknown', 2);
        $this->withHeaders($auth)->getJson('/api/v1/external-agent/manager/metrics?site_id=101&data_language=all')
            ->assertOk()->assertJsonPath('data.articles.total', 5)->assertJsonPath('data.articles.without_internal_links', 1);

        $plan = ['plan' => ['scope' => ['resource_type' => 'site', 'resource_ids' => ['site:101']], 'steps' => [
            ['id' => 'a', 'target' => ['type' => 'article', 'id' => 'article:1']],
            ['id' => 'b', 'target' => ['type' => 'article', 'id' => 'article:8']],
            ['id' => 'c', 'target' => ['type' => 'article', 'id' => 'article:6']],
            ['id' => 'd', 'target' => ['type' => 'keyword', 'id' => 'keyword:1']],
            ['id' => 'e', 'target' => ['type' => 'topic', 'id' => 'topic:3']],
        ]]];
        $res = $this->withHeaders($auth)->postJson('/api/v1/external-agent/manager/plans/validate', $plan)->assertOk();
        $res->assertJsonPath('ok', false)->assertJsonPath('mutations', 0);
        $messages = implode("\n", array_column($res->json('issues'), 'message'));
        self::assertStringContainsString('article:8 belongs to another website', $messages);
        self::assertStringContainsString('article:6 does not exist', $messages, 'trashed article is not a valid target');
        self::assertStringNotContainsString('article:1 ', $messages);
        self::assertStringContainsString('topic:3', implode("\n", array_column($res->json('warnings'), 'message')));
        self::assertSame(8, $db->table('articles')->count(), 'no rows were written');
        self::assertSame(7, $db->table('seo_article_profiles')->count());
    }

    public function test_plan_validation_checks_scope_and_targets_without_mutation(): void
    {
        $key = app(ExternalAgentConnectionManager::class)->createDesktopManager('Desk', (int) $this->owner->id, excludedSiteIds: [103])['raw_key'];
        $auth = ['Authorization' => 'Bearer '.$key];
        $this->app->instance(ExternalAgentManagerDataProvider::class, new class implements ExternalAgentManagerDataProvider
        {
            public function metrics(int $siteId, ?string $dataLanguage): array
            {
                return ['data' => [], 'availability' => []];
            }

            public function checkTargets(int $siteId, array $targets): array
            {
                $out = [];
                foreach ($targets as $t) {
                    $out[$t['id']] = ['status' => $t['id'] === 'article:1' ? 'ok' : 'outside_site'];
                }

                return $out;
            }
        });

        $plan = fn (string $site, array $targets): array => ['plan' => [
            'scope' => ['resource_type' => 'site', 'resource_ids' => [$site]],
            'steps' => array_map(static fn ($t, $i) => ['id' => 's'.$i, 'target' => ['type' => explode(':', $t)[0], 'id' => $t]], $targets, array_keys($targets)),
        ]];

        $this->withHeaders($auth)->postJson('/api/v1/external-agent/manager/plans/validate', $plan('site:101', ['article:1', 'site:101']))
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('mutations', 0)->assertJsonPath('checked', 2);

        $this->withHeaders($auth)->postJson('/api/v1/external-agent/manager/plans/validate', $plan('site:101', ['article:9', 'site:103']))
            ->assertOk()->assertJsonPath('ok', false)->assertJsonCount(2, 'issues');

        $this->withHeaders($auth)->postJson('/api/v1/external-agent/manager/plans/validate', $plan('site:103', []))
            ->assertOk()->assertJsonPath('ok', false);
    }

    public function test_members_lists_account_users_without_emails(): void
    {
        $key = app(ExternalAgentConnectionManager::class)->createDesktopManager('Desk', (int) $this->owner->id)['raw_key'];
        $res = $this->withHeader('Authorization', 'Bearer '.$key)->getJson('/api/v1/external-agent/manager/members')->assertOk();

        $res->assertJsonPath('data.total', 3);
        self::assertStringNotContainsString('@example.test', (string) $res->getContent());
        self::assertSame('unavailable', $res->json('availability.online.status'), 'array session driver in tests → online unknown, not invented');
        self::assertNull($res->json('data.online'));
    }

    public function test_operations_never_expose_messages_and_report_gaps(): void
    {
        $key = app(ExternalAgentConnectionManager::class)->createDesktopManager('Desk', (int) $this->owner->id)['raw_key'];
        $this->withHeader('Authorization', 'Bearer '.$key)->getJson('/api/v1/external-agent/manager/operations')
            ->assertOk()
            ->assertJsonPath('tenant_scoped', false)
            ->assertJsonPath('availability.events.status', 'unavailable');
    }

    public function test_system_wide_queue_metrics_are_hidden_from_tenant_owners_and_managers(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        foreach ([$this->owner, $this->staffManager] as $user) {
            $key = $manager->createDesktopManager('Desk '.$user->id, (int) $user->id)['raw_key'];
            $res = $this->withHeader('Authorization', 'Bearer '.$key)->getJson('/api/v1/external-agent/manager/operations')
                ->assertOk()
                ->assertJsonPath('system_wide', 'restricted');
            foreach (['queue.pending', 'queue.failed_24h', 'queue.by_queue', 'failed_jobs', 'schedule'] as $metric) {
                self::assertSame('unavailable', $res->json('availability')[$metric]['status'] ?? null, $metric);
            }
            self::assertSame([], (array) $res->json('data'), 'no system-wide numbers leak to a tenant');
        }
    }

    public function test_filament_create_and_edit_flow_for_desktop_manager_keys(): void
    {
        // Same calls as CreateAiConnection (audience = desktop_manager) and EditExternalAgentApiConnection::save().
        $manager = app(ExternalAgentConnectionManager::class);
        $created = $manager->createDesktopManager('Desk UI', (int) $this->staffManager->id, ExternalAgentConnection::SITE_MODE_EXCLUDE, [102]);
        $conn = $created['connection'];
        $manager->setActive($conn, false);
        $conn = $conn->fresh();
        self::assertSame(ExternalAgentConnection::AUDIENCE_DESKTOP_MANAGER, $conn->audienceType());
        self::assertSame(ExternalAgentScopeCatalog::desktopManagerScopes(), $conn->scopeList());
        self::assertSame([101, 103], app(ExternalAgentResourceScope::class)->effectiveSiteIds($conn));
        self::assertSame(ExternalAgentConnection::STATUS_INACTIVE, $conn->status);

        // Removing an exclusion widens the key: refused unless "confirm widen" is ticked.
        try {
            $manager->updateSiteRule($conn, ExternalAgentConnection::SITE_MODE_EXCLUDE, []);
            self::fail('widening without confirmation must be refused');
        } catch (InvalidArgumentException) {
        }
        $wide = $manager->updateSiteRule($conn->fresh(), ExternalAgentConnection::SITE_MODE_EXCLUDE, [], allowWiden: true);
        self::assertSame([101, 102, 103], app(ExternalAgentResourceScope::class)->effectiveSiteIds($wide));

        // Include one site narrows without confirmation; the raw key is never rotated by an edit.
        $one = $manager->updateSiteRule($wide, ExternalAgentConnection::SITE_MODE_INCLUDE, [], 103);
        self::assertSame([103], app(ExternalAgentResourceScope::class)->effectiveSiteIds($one));
        self::assertSame($conn->key_hash, $one->fresh()->key_hash);

        // A planner cannot be given a Desktop Manager key from the UI either.
        $this->expectException(InvalidArgumentException::class);
        $manager->createDesktopManager('Desk planner', (int) $this->staffPlanner->id);
    }

    public function test_site_rule_changes_never_widen_silently(): void
    {
        $manager = app(ExternalAgentConnectionManager::class);
        $conn = $manager->create('One site', ExternalAgentScopeCatalog::defaultScopes(), (int) $this->owner->id, (int) $this->owner->id, 102)['connection'];

        try {
            $manager->updateSiteRule($conn, ExternalAgentConnection::SITE_MODE_EXCLUDE, [103]);
            self::fail('widening without confirmation must be refused');
        } catch (InvalidArgumentException) {
        }
        self::assertSame([102], app(ExternalAgentResourceScope::class)->effectiveSiteIds($conn->fresh()));

        $wide = $manager->updateSiteRule($conn->fresh(), ExternalAgentConnection::SITE_MODE_EXCLUDE, [103], allowWiden: true);
        self::assertSame([101, 102], app(ExternalAgentResourceScope::class)->effectiveSiteIds($wide));

        $narrow = $manager->updateSiteRule($wide, ExternalAgentConnection::SITE_MODE_EXCLUDE, [101, 103]);
        self::assertSame([102], app(ExternalAgentResourceScope::class)->effectiveSiteIds($narrow));
    }

    private function user(string $name, string $role, ?int $parentId = null): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid('', true).'@example.test',
            'password' => Hash::make('password'),
            'role' => $role,
            'status' => User::STATUS_NORMAL,
            'parent_id' => $parentId,
        ]);
    }

    private function bootSchema(): void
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
        // Apply the real migration on top of the original table shape (default values must not widen keys).
        (require base_path('database/migrations/2026_12_06_100000_add_manager_scope_to_external_agent_connections.php'))->up();
    }
}
