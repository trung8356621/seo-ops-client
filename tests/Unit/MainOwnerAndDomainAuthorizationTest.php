<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Permissions\AddonAuthorization;
use App\Http\Middleware\EnsureActiveMemberAccess;
use App\Models\Site;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\Auth\GoogleLoginUserService;
use App\Services\Auth\PostLoginRedirector;
use App\Services\Users\MemberGmailLinkingService;
use App\Services\Users\UserHierarchyService;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class MainOwnerAndDomainAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.core_connection', 'sqlite');
        $this->createSchema();
    }

    public function test_main_owner_cannot_be_downgraded_deleted_blocked_or_duplicated(): void
    {
        $mainOwner = new User([
            'name' => 'Main Owner',
            'email' => 'main@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);
        $mainOwner->is_main_owner = true;
        $mainOwner->save();

        $otherOwner = User::query()->create([
            'name' => 'Other Owner',
            'email' => 'other@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);
        Site::withoutEvents(fn () => Site::query()->create([
            'user_id' => $otherOwner->id,
            'domain' => 'other-domain.example.com',
            'status' => 'active',
        ]));

        // is_main_owner is not mass-assignable.
        $this->assertNotContains('is_main_owner', (new User)->getFillable());

        // Policy: other Owner cannot update or delete Main Owner; Main Owner cannot delete self.
        $policy = new UserPolicy;
        $this->assertFalse($policy->update($otherOwner, $mainOwner));
        $this->assertFalse($policy->delete($otherOwner, $mainOwner));
        $this->assertFalse($policy->delete($mainOwner, $mainOwner));

        // Hierarchy service: cannot downgrade or delete Main Owner.
        $hierarchy = new UserHierarchyService;
        try {
            $hierarchy->normalizeFormData(['role' => User::ROLE_STAFF], $mainOwner, $mainOwner);
            $this->fail('Expected ValidationException when downgrading Main Owner.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        try {
            $hierarchy->assertCanDelete($mainOwner);
            $this->fail('Expected ValidationException when deleting Main Owner.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Model guard: cannot downgrade, block, or delete Main Owner.
        try {
            $mainOwner->role = User::ROLE_STAFF;
            $mainOwner->save();
            $this->fail('Expected RuntimeException when downgrading Main Owner via model.');
        } catch (\RuntimeException) {
            $mainOwner->refresh();
            $this->assertSame(User::ROLE_OWNER, $mainOwner->role);
        }

        try {
            $mainOwner->status = User::STATUS_BLOCK;
            $mainOwner->save();
            $this->fail('Expected RuntimeException when blocking Main Owner.');
        } catch (\RuntimeException) {
            $mainOwner->refresh();
            $this->assertSame(User::STATUS_NORMAL, $mainOwner->status);
        }

        try {
            $mainOwner->delete();
            $this->fail('Expected RuntimeException when deleting Main Owner.');
        } catch (\RuntimeException) {
            $this->assertDatabaseHas('users', ['id' => $mainOwner->id, 'deleted_at' => null]);
        }

        // Cannot promote a second Main Owner.
        try {
            $otherOwner->is_main_owner = true;
            $otherOwner->save();
            $this->fail('Expected RuntimeException when promoting a second Main Owner.');
        } catch (\RuntimeException) {
            $otherOwner->refresh();
            $this->assertFalse($otherOwner->isMainOwner());
        }
    }

    public function test_owner_without_domain_has_staff_effective_permissions_and_regains_owner_when_assigned_domain(): void
    {
        $ownerNoDomain = User::query()->create([
            'name' => 'Unassigned Owner',
            'email' => 'nodomain@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);

        $adminPanel = Filament::getPanel('admin');
        $policy = new UserPolicy;
        $addonAuth = app(AddonAuthorization::class);
        $redirector = new PostLoginRedirector;

        // Stored role stays 'owner', but effective permissions are Staff-equivalent.
        $this->assertSame(User::ROLE_OWNER, $ownerNoDomain->role);
        $this->assertFalse($ownerNoDomain->hasEffectiveOwnerPermissions());
        $this->assertFalse($ownerNoDomain->canAccessPanel($adminPanel));
        $this->assertFalse($ownerNoDomain->canAccessSeoPanel());
        $this->assertFalse($addonAuth->canAccessAddon($ownerNoDomain, 'seo'));
        $this->assertFalse($policy->viewAny($ownerNoDomain));
        $this->assertSame(url('/workspace'), $redirector->urlFor($ownerNoDomain));

        // Assign a domain -> Owner permissions immediately activate without changing stored role.
        Site::withoutEvents(fn () => Site::query()->create([
            'user_id' => $ownerNoDomain->id,
            'domain' => 'assigned.example.com',
            'status' => 'active',
        ]));

        $this->assertTrue($ownerNoDomain->hasEffectiveOwnerPermissions());
        $this->assertTrue($ownerNoDomain->canAccessPanel($adminPanel));
        $this->assertTrue($ownerNoDomain->canAccessSeoPanel());
        $this->assertTrue($addonAuth->canAccessAddon($ownerNoDomain, 'seo'));
        $this->assertTrue($policy->viewAny($ownerNoDomain));
        $this->assertSame(url('/admin'), $redirector->urlFor($ownerNoDomain));
    }

    public function test_owner_can_create_another_owner_from_google_user_without_granting_main_owner(): void
    {
        $actor = User::query()->create([
            'name' => 'Domain Owner',
            'email' => 'domain-owner@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);
        Site::withoutEvents(fn () => Site::query()->create([
            'user_id' => $actor->id,
            'domain' => 'group-a.example.com',
            'status' => 'active',
        ]));

        $googleUser = app(GoogleLoginUserService::class)->provision('new-owner@gmail.com', 'New Owner');
        $this->assertSame(User::STATUS_PENDING, $googleUser->status);
        $this->assertTrue($googleUser->isPendingAccess());

        $linkedOwner = app(MemberGmailLinkingService::class)->linkExistingUser(
            email: 'new-owner@gmail.com',
            actor: $actor,
            attributes: ['role' => User::ROLE_OWNER],
        );

        $this->assertSame((int) $googleUser->id, (int) $linkedOwner->id);
        $this->assertSame(User::ROLE_OWNER, $linkedOwner->role);
        $this->assertFalse($linkedOwner->isMainOwner());
        $this->assertSame(User::STATUS_NORMAL, $linkedOwner->status);
        $this->assertNull($linkedOwner->parent_id);
        // New Owner has 0 domains yet -> effective permissions = Staff until assigned a domain.
        $this->assertFalse($linkedOwner->hasEffectiveOwnerPermissions());
    }

    public function test_google_self_registration_is_pending_and_blocked_across_panels_apis_and_middleware(): void
    {
        $pendingUser = app(GoogleLoginUserService::class)->provision(
            email: 'pending-user@gmail.com',
            googleName: 'Pending User',
            googleId: 'gid-pending',
        );

        $this->assertSame(User::STATUS_PENDING, $pendingUser->status);
        $this->assertTrue($pendingUser->isPendingAccess());
        $this->assertSame(route('account.pending'), (new PostLoginRedirector)->urlFor($pendingUser));

        foreach (['admin', 'tools', 'seeding', 'seo'] as $panelId) {
            $this->assertFalse($pendingUser->canAccessPanel(Filament::getPanel($panelId)));
        }
        $this->assertFalse($pendingUser->canAccessSeoPanel());
        $this->assertFalse(app(AddonAuthorization::class)->canAccessAddon($pendingUser, 'seo'));

        // Middleware blocks web and API requests for pending user.
        Auth::login($pendingUser);
        $middleware = new EnsureActiveMemberAccess;

        $webReq = Request::create('/workspace', 'GET');
        $webRes = $middleware->handle($webReq, fn () => response('ok'));
        $this->assertSame(302, $webRes->getStatusCode());
        $this->assertStringContainsString('/account/pending', (string) $webRes->headers->get('Location'));

        $apiReq = Request::create('/api/service-widget/session', 'POST');
        $apiReq->headers->set('Accept', 'application/json');
        $apiRes = $middleware->handle($apiReq, fn () => response('ok'));
        $this->assertSame(403, $apiRes->getStatusCode());
        Auth::logout();

        // Owner links Gmail -> default Staff, active, no duplicate User.
        $owner = User::query()->create([
            'name' => 'Active Owner',
            'email' => 'active-owner@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);
        Site::withoutEvents(fn () => Site::query()->create([
            'user_id' => $owner->id,
            'domain' => 'active.example.com',
            'status' => 'active',
        ]));

        $linked = app(MemberGmailLinkingService::class)->linkExistingUser('pending-user@gmail.com', $owner);
        $this->assertSame((int) $pendingUser->id, (int) $linked->id);
        $this->assertSame(1, User::query()->where('email', 'pending-user@gmail.com')->count());
        $this->assertSame(User::ROLE_STAFF, $linked->role);
        $this->assertSame(User::STATUS_NORMAL, $linked->status);
        $this->assertSame((int) $owner->id, (int) $linked->parent_id);
        $this->assertFalse($linked->isPendingAccess());
    }

    public function test_api_user_returns_minimal_pending_identity_and_business_routes_enforce_active_member(): void
    {
        $pending = app(GoogleLoginUserService::class)->provision('api-pending@gmail.com', 'API Pending');
        $baseUrl = rtrim((string) config('app.url', 'https://localhost'), '/');

        $res = $this->withoutMiddleware(\App\Http\Middleware\EnsureApplicationInstalled::class)
            ->withServerVariables(['HTTPS' => 'on'])
            ->actingAs($pending, 'sanctum')
            ->getJson($baseUrl.'/api/user');
        $res->assertOk();
        $res->assertJson([
            'id' => $pending->id,
            'email' => 'api-pending@gmail.com',
            'status' => User::STATUS_PENDING,
            'is_pending' => true,
        ]);
        $res->assertJsonMissingPath('role');
        $res->assertJsonMissingPath('parent_id');

        // Agent & Content Projects routes require EnsureActiveMemberAccess.
        $systemRoutes = (string) file_get_contents(base_path('routes/system.php'));
        $this->assertStringContainsString('EnsureActiveMemberAccess', $systemRoutes);

        $cpRoutes = (string) file_get_contents(base_path('addons/content-projects/routes/api-v1.php'));
        $this->assertStringContainsString('EnsureActiveMemberAccess', $cpRoutes);

        // Pending user calling /api/v1/content-projects is blocked with 403.
        $cpRes = $this->withoutMiddleware(\App\Http\Middleware\EnsureApplicationInstalled::class)
            ->withServerVariables(['HTTPS' => 'on'])
            ->actingAs($pending, 'sanctum')
            ->getJson($baseUrl.'/api/v1/content-projects');
        $cpRes->assertStatus(403);

        // Pending user calling /api/system/v1/agent/conversations is blocked with 403.
        $agentRes = $this->withoutMiddleware(\App\Http\Middleware\EnsureApplicationInstalled::class)
            ->withServerVariables(['HTTPS' => 'on'])
            ->actingAs($pending)
            ->postJson($baseUrl.'/api/system/v1/agent/conversations', []);
        $agentRes->assertStatus(403);
    }

    public function test_legacy_admin_cannot_bypass_main_owner_and_owners_are_isolated_to_own_domains(): void
    {
        $mainOwner = new User([
            'name' => 'Main Owner',
            'email' => 'main2@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);
        $mainOwner->is_main_owner = true;
        $mainOwner->save();

        $ownerB = User::query()->create([
            'name' => 'Owner B',
            'email' => 'ownerb@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);

        $legacyAdmin = User::query()->create([
            'name' => 'Legacy Admin',
            'email' => 'legacy-admin@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_NORMAL,
        ]);

        $siteMain = Site::withoutEvents(fn () => Site::query()->create([
            'user_id' => $mainOwner->id,
            'domain' => 'main-site.example.com',
            'status' => 'active',
        ]));
        $siteB = Site::withoutEvents(fn () => Site::query()->create([
            'user_id' => $ownerB->id,
            'domain' => 'owner-b-site.example.com',
            'status' => 'active',
        ]));

        // Legacy admin cannot bypass Main Owner or AddonAuthorization.
        $policy = new UserPolicy;
        $this->assertFalse($policy->update($legacyAdmin, $mainOwner));
        $this->assertFalse($policy->delete($legacyAdmin, $mainOwner));
        $this->assertFalse(app(AddonAuthorization::class)->canAccessAddon($legacyAdmin, 'seo'));

        // Owner B can access own domain, cannot access Main Owner's domain.
        $siteAccess = app(\App\Core\Sites\SiteAccess::class);
        $this->assertTrue($siteAccess->canAccessSite((int) $siteB->id, $ownerB));
        $this->assertFalse($siteAccess->canAccessSite((int) $siteMain->id, $ownerB));
        $this->assertSame([(int) $siteB->id], $siteAccess->accessibleSiteIds($ownerB));

        // Legacy admin has no sites in SiteAccess.
        $this->assertSame([], $siteAccess->accessibleSiteIds($legacyAdmin));
        $this->assertFalse($siteAccess->canAccessSite((int) $siteMain->id, $legacyAdmin));
    }

    public function test_owners_for_select_and_converting_unassigned_owner_to_staff_under_main_owner(): void
    {
        $mainOwner = new User([
            'name' => 'Main Owner',
            'email' => 'main3@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);
        $mainOwner->is_main_owner = true;
        $mainOwner->save();

        $ownerWithSite = User::query()->create([
            'name' => 'Owner 12',
            'email' => 'owner12@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);
        Site::withoutEvents(fn () => Site::query()->create([
            'user_id' => $ownerWithSite->id,
            'domain' => 'site12.example.com',
            'status' => 'active',
        ]));

        $unassignedOwner = User::query()->create([
            'name' => 'Owner 11',
            'email' => 'owner11@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);

        $hierarchy = app(UserHierarchyService::class);

        // Main Owner sees Main Owner + Owner 12, excludes 0-domain Owner 11.
        $mainOptions = $hierarchy->ownersForSelect($mainOwner)->pluck('id')->all();
        $this->assertSame([(int) $mainOwner->id, (int) $ownerWithSite->id], $mainOptions);

        // Normal Owner 12 sees only self.
        $owner12Options = $hierarchy->ownersForSelect($ownerWithSite)->pluck('id')->all();
        $this->assertSame([(int) $ownerWithSite->id], $owner12Options);

        // Converting Owner 11 -> Staff without parent_id fails required validation.
        try {
            $hierarchy->normalizeFormData(['role' => User::ROLE_STAFF, 'parent_id' => null], $unassignedOwner, $mainOwner);
            $this->fail('Expected ValidationException when parent_id is missing.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Converting Owner 11 -> Staff under 0-domain Owner fails validation.
        try {
            $hierarchy->normalizeFormData(['role' => User::ROLE_STAFF, 'parent_id' => $unassignedOwner->id], $unassignedOwner, $mainOwner);
            $this->fail('Expected ValidationException when selecting 0-domain Owner.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Converting Owner 11 -> Staff under Main Owner succeeds.
        $normalized = $hierarchy->normalizeFormData(
            ['role' => User::ROLE_STAFF, 'parent_id' => $mainOwner->id],
            $unassignedOwner,
            $mainOwner,
        );
        $this->assertSame(User::ROLE_STAFF, $normalized['role']);
        $this->assertSame((int) $mainOwner->id, (int) $normalized['parent_id']);

        // Main Owner can also assign Staff to Owner 12.
        $assignedTo12 = $hierarchy->normalizeFormData(
            ['role' => User::ROLE_STAFF, 'parent_id' => $ownerWithSite->id],
            $unassignedOwner,
            $mainOwner,
        );
        $this->assertSame((int) $ownerWithSite->id, (int) $assignedTo12['parent_id']);
    }

    private function createSchema(): void
    {
        $connection = (string) config('database.core_connection', 'sqlite');

        Schema::connection($connection)->dropIfExists('sites');
        Schema::connection($connection)->dropIfExists('user_meta');
        Schema::connection($connection)->dropIfExists('users');

        Schema::connection($connection)->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('google_id')->nullable();
            $table->string('avatar')->nullable();
            $table->string('role')->default('staff');
            $table->boolean('is_main_owner')->default(false);
            $table->string('status')->default('normal');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedBigInteger('manager_id')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });
        \Illuminate\Support\Facades\DB::connection($connection)->statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS users_single_main_owner_idx ON users (is_main_owner) WHERE is_main_owner = true'
        );

        Schema::connection($connection)->create('user_meta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('meta_key');
            $table->text('meta_value')->nullable();
            $table->timestamps();
        });

        Schema::connection($connection)->create('sites', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('subscription_id')->nullable();
            $table->string('domain');
            $table->string('status')->default('active');
            $table->boolean('ssl')->default(false);
            $table->boolean('h1_is_anchor')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });
    }
}
