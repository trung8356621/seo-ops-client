<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Omnichannel\Addons\Seo\Enums\NotificationSeverity;
use Omnichannel\Addons\Seo\Enums\OperationalNotificationEventCode;
use Omnichannel\Addons\Seo\Services\Notifications\OperationalNotificationService;
use Tests\TestCase;

final class OperationalNotificationCreateIdentityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Avoid MySQL GET_LOCK path used when cache store is process-local.
        Config::set('cache.default', 'array');
        // Force Cache::lock path: non-array store name but array works if we stub —
        // use file store for cross-worker lock without MySQL GET_LOCK.
        Config::set('cache.default', 'file');
        Config::set('cache.stores.file', [
            'driver' => 'file',
            'path' => storage_path('framework/cache/data'),
        ]);

        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->string('role')->nullable();
                $table->string('status')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->string('event_code')->nullable();
                $table->string('severity')->nullable();
                $table->string('dedup_key')->nullable();
                $table->string('group_key')->nullable();
                $table->unsignedInteger('occurrence_count')->default(1);
                $table->timestamp('first_occurred_at')->nullable();
                $table->timestamp('last_occurred_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_create_binds_dedup_to_exact_new_uuid_not_older_row(): void
    {
        $user = $this->makeUser();
        $oldId = (string) \Illuminate\Support\Str::uuid();
        DatabaseNotification::query()->create([
            'id' => $oldId,
            'type' => 'Filament\\Notifications\\DatabaseNotification',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->getKey(),
            'data' => ['title' => 'OLD', 'format' => 'filament'],
            'dedup_key' => 'old-dedup',
            'event_code' => 'runner.unhealthy',
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $svc = app(OperationalNotificationService::class);
        $svc->notify(
            eventCode: OperationalNotificationEventCode::ReviewItemsAssigned,
            severity: NotificationSeverity::Info,
            recipients: [$user],
            title: 'NEW TITLE',
            message: 'new body',
            dedupKey: 'new-dedup-exact',
            resolvable: false,
        );

        $old = DatabaseNotification::query()->whereKey($oldId)->first();
        self::assertNotNull($old);
        self::assertSame('old-dedup', $old->dedup_key);
        self::assertSame('OLD', is_array($old->data) ? ($old->data['title'] ?? null) : null);

        $created = DatabaseNotification::query()
            ->where('dedup_key', 'new-dedup-exact')
            ->where('notifiable_id', $user->getKey())
            ->get();
        self::assertCount(1, $created);
        self::assertNotSame($oldId, $created->first()->id);
        self::assertSame('NEW TITLE', $created->first()->data['title'] ?? null);
    }

    public function test_concurrent_style_second_create_does_not_steal_older_dedup(): void
    {
        $user = $this->makeUser();
        $svc = app(OperationalNotificationService::class);

        $svc->notify(
            eventCode: OperationalNotificationEventCode::ReviewItemsAssigned,
            severity: NotificationSeverity::Info,
            recipients: [$user],
            title: 'First',
            message: 'one',
            dedupKey: 'dedup-a',
            resolvable: false,
        );
        // Simulate near-simultaneous second create with different dedup (new incident).
        $svc->notify(
            eventCode: OperationalNotificationEventCode::SiteHealthDegraded,
            severity: NotificationSeverity::Warning,
            recipients: [$user],
            title: 'Second',
            message: 'two',
            dedupKey: 'dedup-b',
            resolvable: false,
        );

        self::assertSame(1, DatabaseNotification::query()->where('dedup_key', 'dedup-a')->count());
        self::assertSame(1, DatabaseNotification::query()->where('dedup_key', 'dedup-b')->count());
        self::assertSame(2, DatabaseNotification::query()->where('notifiable_id', $user->id)->count());
    }

    public function test_retry_same_dedup_updates_existing_not_duplicate(): void
    {
        $user = $this->makeUser();
        $svc = app(OperationalNotificationService::class);

        $svc->notify(
            eventCode: OperationalNotificationEventCode::RunnerUnhealthy,
            severity: NotificationSeverity::Danger,
            recipients: [$user],
            title: 'Runner',
            message: 'down',
            dedupKey: 'runner:1',
            resolvable: true,
        );
        $svc->notify(
            eventCode: OperationalNotificationEventCode::RunnerUnhealthy,
            severity: NotificationSeverity::Danger,
            recipients: [$user],
            title: 'Runner',
            message: 'still down',
            dedupKey: 'runner:1',
            resolvable: true,
        );

        $rows = DatabaseNotification::query()->where('dedup_key', 'runner:1')->get();
        self::assertCount(1, $rows);
        self::assertSame(2, (int) $rows->first()->occurrence_count);
    }

    private function makeUser(): User
    {
        $user = new User();
        $user->forceFill([
            'name' => 'Tester',
            'email' => 'tester-'.uniqid('', true).'@example.com',
            'password' => 'x',
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_NORMAL,
        ]);
        $user->save();

        return $user;
    }
}
