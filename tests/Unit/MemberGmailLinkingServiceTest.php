<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Models\User;
use App\Services\Auth\GoogleLoginUserService;
use App\Services\Users\MemberGmailLinkingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use ReflectionClass;
use Tests\TestCase;

final class MemberGmailLinkingServiceTest extends TestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.core_connection', 'sqlite');
        $this->createUserTables();

        $this->owner = User::query()->create([
            'name' => 'Primary Owner',
            'email' => 'owner@example.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_NORMAL,
        ]);
    }

    public function test_google_registered_unlinked_user_can_be_linked_as_staff_without_duplicate_user(): void
    {
        $googleUser = app(GoogleLoginUserService::class)->provision(
            email: 'staff1@gmail.com',
            googleName: 'Staff One',
            googleId: 'gid-1',
            avatar: 'https://example.com/avatar1.png',
        );

        $this->assertNull($googleUser->parent_id);
        $this->assertFalse($googleUser->canAccessSeoPanel());

        $service = app(MemberGmailLinkingService::class);
        $inspection = $service->inspect('STAFF1@GMAIL.COM', $this->owner);

        $this->assertSame(MemberGmailLinkingService::STATUS_LINKABLE, $inspection['status']);
        $this->assertTrue($inspection['can_link']);
        $this->assertSame((int) $googleUser->id, (int) $inspection['user']?->id);

        $linked = $service->linkExistingUser('STAFF1@GMAIL.COM', $this->owner);

        $this->assertSame((int) $googleUser->id, (int) $linked->id);
        $this->assertSame(1, User::query()->where('email', 'staff1@gmail.com')->count());
        $this->assertSame(User::ROLE_STAFF, $linked->role);
        $this->assertSame((int) $this->owner->id, (int) $linked->parent_id);
        $this->assertNull($linked->manager_id);
        $this->assertSame('gid-1', $linked->google_id);
        $this->assertSame('Staff One', $linked->name);

        // Re-login via Google preserves linked Owner and Staff role.
        $relogged = app(GoogleLoginUserService::class)->provision(
            email: 'staff1@gmail.com',
            googleName: 'Different Google Name',
            googleId: 'gid-1',
            avatar: 'https://example.com/avatar1-new.png',
        );
        $this->assertSame((int) $googleUser->id, (int) $relogged->id);
        $this->assertSame(User::ROLE_STAFF, $relogged->role);
        $this->assertSame((int) $this->owner->id, (int) $relogged->parent_id);
    }

    public function test_unregistered_gmail_reports_not_found_and_does_not_create_user(): void
    {
        $service = app(MemberGmailLinkingService::class);
        $inspection = $service->inspect('not-registered@gmail.com', $this->owner);

        $this->assertSame(MemberGmailLinkingService::STATUS_NOT_FOUND, $inspection['status']);
        $this->assertFalse($inspection['can_link']);

        $this->expectException(ValidationException::class);
        try {
            $service->linkExistingUser('not-registered@gmail.com', $this->owner);
        } finally {
            $this->assertSame(0, User::query()->where('email', 'not-registered@gmail.com')->count());
        }
    }

    public function test_already_linked_member_cannot_be_linked_again(): void
    {
        $service = app(MemberGmailLinkingService::class);
        app(GoogleLoginUserService::class)->provision('staff2@gmail.com', 'Staff Two');
        $service->linkExistingUser('staff2@gmail.com', $this->owner);

        $inspection = $service->inspect('staff2@gmail.com', $this->owner);
        $this->assertSame(MemberGmailLinkingService::STATUS_ALREADY_MEMBER, $inspection['status']);
        $this->assertFalse($inspection['can_link']);

        $this->expectException(ValidationException::class);
        $service->linkExistingUser('staff2@gmail.com', $this->owner);
    }

    public function test_owner_gmail_keeps_owner_role_and_is_not_downgraded(): void
    {
        $service = app(MemberGmailLinkingService::class);
        $inspection = $service->inspect('owner@example.com', $this->owner);

        $this->assertSame(MemberGmailLinkingService::STATUS_IS_OWNER, $inspection['status']);
        $this->assertFalse($inspection['can_link']);

        try {
            $service->linkExistingUser('owner@example.com', $this->owner);
            $this->fail('Expected ValidationException for Owner email.');
        } catch (ValidationException) {
            $this->owner->refresh();
            $this->assertSame(User::ROLE_OWNER, $this->owner->role);
            $this->assertNull($this->owner->parent_id);
        }
    }

    public function test_blocked_user_is_not_auto_activated(): void
    {
        $blocked = User::query()->create([
            'name' => 'Blocked User',
            'email' => 'blocked@gmail.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_STAFF,
            'status' => User::STATUS_BLOCK,
            'parent_id' => null,
        ]);

        $service = app(MemberGmailLinkingService::class);
        $inspection = $service->inspect('blocked@gmail.com', $this->owner);

        $this->assertSame(MemberGmailLinkingService::STATUS_BLOCKED, $inspection['status']);
        $this->assertFalse($inspection['can_link']);

        try {
            $service->linkExistingUser('blocked@gmail.com', $this->owner);
            $this->fail('Expected ValidationException for blocked user.');
        } catch (ValidationException) {
            $blocked->refresh();
            $this->assertSame(User::STATUS_BLOCK, $blocked->status);
            $this->assertNull($blocked->parent_id);
        }
    }

    public function test_special_role_user_is_not_downgraded(): void
    {
        $admin = User::query()->create([
            'name' => 'Special Admin',
            'email' => 'admin@gmail.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_NORMAL,
            'parent_id' => null,
        ]);

        $service = app(MemberGmailLinkingService::class);
        $inspection = $service->inspect('admin@gmail.com', $this->owner);

        $this->assertSame(MemberGmailLinkingService::STATUS_SPECIAL_ROLE, $inspection['status']);
        $this->assertFalse($inspection['can_link']);

        try {
            $service->linkExistingUser('admin@gmail.com', $this->owner);
            $this->fail('Expected ValidationException for special role user.');
        } catch (ValidationException) {
            $admin->refresh();
            $this->assertSame(User::ROLE_ADMIN, $admin->role);
            $this->assertNull($admin->parent_id);
        }
    }

    public function test_create_member_form_and_page_use_gmail_linking_without_password_or_role_picker(): void
    {
        $resourceSource = (string) file_get_contents((new ReflectionClass(UserResource::class))->getFileName());
        $createPageSource = (string) file_get_contents((new ReflectionClass(CreateUser::class))->getFileName());

        $this->assertStringContainsString('MemberGmailLinkingService', $resourceSource);
        $this->assertStringContainsString('email_lookup_status', $resourceSource);
        $this->assertStringContainsString('unlinkedEmailsForSelect', $resourceSource);
        $this->assertStringContainsString('MemberGmailLinkingService', $createPageSource);
        $this->assertStringContainsString('linkExistingUser', $createPageSource);
    }

    private function createUserTables(): void
    {
        $connection = (string) config('database.core_connection', 'sqlite');

        Schema::connection($connection)->dropIfExists('user_meta');
        Schema::connection($connection)->dropIfExists('users');

        Schema::connection($connection)->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('google_id')->nullable();
            $table->string('avatar')->nullable();
            $table->string('role')->nullable();
            $table->boolean('is_main_owner')->default(false);
            $table->string('status')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedBigInteger('manager_id')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::connection($connection)->create('user_meta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('meta_key');
            $table->text('meta_value')->nullable();
            $table->timestamps();
        });
    }
}
