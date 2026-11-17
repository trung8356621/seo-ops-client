<?php

declare(strict_types=1);

namespace Tests\Unit\Mail;

use App\Core\Mail\OperationalNotificationSmtpDelivery;
use App\Core\Mail\SmtpMailerConfigurer;
use App\Core\Mail\SmtpProviderMode;
use App\Core\Mail\SmtpQuotaBackoff;
use App\Core\Mail\SmtpSettings;
use App\Core\Mail\SmtpStatus;
use App\Mail\OperationalNotificationMail;
use App\Models\User;
use App\Models\WpOption;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SmtpNotificationDeliveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('wp_options')) {
            Schema::create('wp_options', function (Blueprint $table): void {
                $table->id();
                $table->string('option_name')->unique();
                $table->longText('option_value')->nullable();
                $table->string('autoload', 20)->default('no');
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

        WpOption::clearRequestCache();
        Cache::flush();
        app(SmtpSettings::class)->forgetMemo();
        app(SmtpQuotaBackoff::class)->clear();
        Config::set('mail.default', 'array');
        Config::set('mail.mailers.array', ['transport' => 'array']);
    }

    public function test_not_configured_keeps_notification_in_database(): void
    {
        $id = $this->seedNotification();
        $outcome = app(OperationalNotificationSmtpDelivery::class)->deliverById($id);

        self::assertSame(OperationalNotificationSmtpDelivery::OUTCOME_SKIPPED_NOT_CONFIGURED, $outcome);
        self::assertTrue(DatabaseNotification::query()->whereKey($id)->exists());
    }

    public function test_success_deletes_exact_notification_only(): void
    {
        $this->configureSmtpReady();
        Mail::fake();

        $keep = $this->seedNotification(['title' => 'Keep me']);
        $send = $this->seedNotification(['title' => 'Send me']);

        $outcome = app(OperationalNotificationSmtpDelivery::class)->deliverById($send);

        self::assertSame(OperationalNotificationSmtpDelivery::OUTCOME_SENT_DELETED, $outcome);
        self::assertFalse(DatabaseNotification::query()->whereKey($send)->exists());
        self::assertTrue(DatabaseNotification::query()->whereKey($keep)->exists());
        Mail::assertSent(OperationalNotificationMail::class, 1);
    }

    public function test_failed_send_keeps_notification(): void
    {
        $this->configureSmtpReady();
        $id = $this->seedNotification();

        Mail::swap(new class
        {
            public function mailer(string $name): never
            {
                throw new \RuntimeException('SMTP timeout');
            }
        });

        $outcome = app(OperationalNotificationSmtpDelivery::class)->deliverById($id);
        self::assertSame(OperationalNotificationSmtpDelivery::OUTCOME_FAILED, $outcome);
        self::assertTrue(DatabaseNotification::query()->whereKey($id)->exists());
    }

    public function test_backlog_partial_success_keeps_failures(): void
    {
        $this->configureSmtpReady();
        Config::set('mail.mailers.'.SmtpMailerConfigurer::MAILER, ['transport' => 'array']);
        Mail::fake();

        $ids = [];
        for ($i = 0; $i < 10; $i++) {
            $ids[] = $this->seedNotification(['title' => 'N'.$i]);
        }

        // First 6 succeed via fake; then break mailer for remaining by deleting 4 after sending 6 manually.
        $delivery = app(OperationalNotificationSmtpDelivery::class);
        $sent = 0;
        foreach ($ids as $index => $id) {
            if ($index < 6) {
                $outcome = $delivery->deliverById($id);
                self::assertSame(OperationalNotificationSmtpDelivery::OUTCOME_SENT_DELETED, $outcome);
                $sent++;
            }
        }
        self::assertSame(6, $sent);

        // Remaining 4 stay when SMTP "fails"
        Mail::swap(new class
        {
            public function mailer(string $name): never
            {
                throw new \RuntimeException('SMTP down');
            }
        });
        $this->app->forgetInstance(OperationalNotificationSmtpDelivery::class);
        $remaining = DatabaseNotification::query()->whereNotNull('event_code')->count();
        self::assertSame(4, $remaining);

        $result = app(OperationalNotificationSmtpDelivery::class)->processBacklog(50);
        self::assertSame(0, $result['sent']);
        self::assertSame(4, $result['failed']);
        self::assertSame(4, DatabaseNotification::query()->whereNotNull('event_code')->count());
    }

    public function test_manual_delete_before_worker_is_safe(): void
    {
        $this->configureSmtpReady();
        Mail::fake();
        $id = $this->seedNotification();
        DatabaseNotification::query()->whereKey($id)->delete();

        $outcome = app(OperationalNotificationSmtpDelivery::class)->deliverById($id);
        self::assertSame(OperationalNotificationSmtpDelivery::OUTCOME_SKIPPED_MISSING, $outcome);
    }

    public function test_test_email_does_not_delete_notifications(): void
    {
        $this->configureSmtpReady();
        Mail::fake();
        $id = $this->seedNotification();

        $result = app(OperationalNotificationSmtpDelivery::class)->sendTestEmail();
        self::assertTrue($result['ok']);
        self::assertTrue(DatabaseNotification::query()->whereKey($id)->exists());
        self::assertSame(SmtpStatus::TestSuccessful, app(SmtpSettings::class)->status());
    }

    public function test_disabled_smtp_keeps_new_notifications(): void
    {
        $this->configureSmtpReady();
        app(SmtpSettings::class)->save([
            SmtpSettings::KEY_ENABLED => false,
            SmtpSettings::KEY_PROVIDER => SmtpProviderMode::Custom->value,
            SmtpSettings::KEY_HOST => 'smtp.example.com',
            SmtpSettings::KEY_PORT => 587,
            SmtpSettings::KEY_USERNAME => 'ops@example.com',
            SmtpSettings::KEY_FROM_EMAIL => 'ops@example.com',
            SmtpSettings::KEY_FROM_NAME => 'SEO-OPS',
            SmtpSettings::KEY_RECIPIENT => 'ops@example.com',
            SmtpSettings::KEY_ENCRYPTION => 'tls',
            'password' => '',
        ]);
        app(SmtpSettings::class)->forgetMemo();

        $id = $this->seedNotification();
        $outcome = app(OperationalNotificationSmtpDelivery::class)->deliverById($id);
        self::assertSame(OperationalNotificationSmtpDelivery::OUTCOME_SKIPPED_NOT_CONFIGURED, $outcome);
        self::assertTrue(DatabaseNotification::query()->whereKey($id)->exists());
    }

    public function test_gmail_preset_fills_transport_and_hides_password_from_snapshot(): void
    {
        $settings = app(SmtpSettings::class);
        $result = $settings->save([
            SmtpSettings::KEY_ENABLED => true,
            SmtpSettings::KEY_PROVIDER => SmtpProviderMode::Gmail->value,
            SmtpSettings::KEY_USERNAME => 'ops@gmail.com',
            SmtpSettings::KEY_FROM_NAME => 'SEO-OPS',
            SmtpSettings::KEY_RECIPIENT => '',
            'password' => 'abcd efgh ijkl mnop',
        ]);

        self::assertTrue($result['ok'], implode(',', $result['errors']));
        $snap = $settings->publicSnapshot();
        self::assertSame(SmtpSettings::GMAIL_HOST, $snap[SmtpSettings::KEY_HOST]);
        self::assertSame(587, $snap[SmtpSettings::KEY_PORT]);
        self::assertSame('tls', $snap[SmtpSettings::KEY_ENCRYPTION]);
        self::assertSame('ops@gmail.com', $snap[SmtpSettings::KEY_FROM_EMAIL]);
        self::assertSame('ops@gmail.com', $snap[SmtpSettings::KEY_RECIPIENT]);
        self::assertTrue($snap['has_password']);
        self::assertArrayNotHasKey('password', $snap);
        self::assertArrayNotHasKey(SmtpSettings::KEY_PASSWORD_ENCRYPTED, $snap);
        self::assertSame('abcdefghijklmnop', $settings->decryptedPassword());

        $transport = $settings->transportConfig();
        self::assertSame('smtp', $transport['transport']);
        self::assertTrue($transport['auto_tls']);
        self::assertArrayNotHasKey('password_encrypted', $transport);
    }

    public function test_gmail_ssl_465_transport_uses_smtps_scheme(): void
    {
        $settings = app(SmtpSettings::class);
        $result = $settings->save([
            SmtpSettings::KEY_ENABLED => true,
            SmtpSettings::KEY_PROVIDER => SmtpProviderMode::Gmail->value,
            SmtpSettings::KEY_USERNAME => 'ops@gmail.com',
            SmtpSettings::KEY_RECIPIENT => 'ops@gmail.com',
            SmtpSettings::KEY_ENCRYPTION => 'ssl',
            SmtpSettings::KEY_PORT => 465,
            'password' => 'abcdefghijklmnop',
        ]);
        self::assertTrue($result['ok'], implode(',', $result['errors']));
        $transport = $settings->transportConfig();
        self::assertSame('smtps', $transport['scheme']);
        self::assertSame(465, $transport['port']);
        self::assertSame(SmtpSettings::GMAIL_HOST, $transport['host']);
    }

    public function test_blank_password_keeps_existing(): void
    {
        $settings = app(SmtpSettings::class);
        $settings->save([
            SmtpSettings::KEY_ENABLED => true,
            SmtpSettings::KEY_PROVIDER => SmtpProviderMode::Custom->value,
            SmtpSettings::KEY_HOST => 'smtp.example.com',
            SmtpSettings::KEY_PORT => 587,
            SmtpSettings::KEY_USERNAME => 'ops@example.com',
            SmtpSettings::KEY_FROM_EMAIL => 'ops@example.com',
            SmtpSettings::KEY_FROM_NAME => 'SEO-OPS',
            SmtpSettings::KEY_RECIPIENT => 'ops@example.com',
            SmtpSettings::KEY_ENCRYPTION => 'tls',
            'password' => 'secret-password-1',
        ]);
        $settings->forgetMemo();

        $settings->save([
            SmtpSettings::KEY_ENABLED => true,
            SmtpSettings::KEY_PROVIDER => SmtpProviderMode::Custom->value,
            SmtpSettings::KEY_HOST => 'smtp.example.com',
            SmtpSettings::KEY_PORT => 465,
            SmtpSettings::KEY_USERNAME => 'ops@example.com',
            SmtpSettings::KEY_FROM_EMAIL => 'ops@example.com',
            SmtpSettings::KEY_FROM_NAME => 'SEO-OPS',
            SmtpSettings::KEY_RECIPIENT => 'ops@example.com',
            SmtpSettings::KEY_ENCRYPTION => 'ssl',
            'password' => '',
        ]);
        $settings->forgetMemo();

        self::assertSame('secret-password-1', app(SmtpSettings::class)->decryptedPassword());
        self::assertSame(465, app(SmtpSettings::class)->publicSnapshot()[SmtpSettings::KEY_PORT]);
    }

    public function test_concurrent_lock_skips_duplicate_processing(): void
    {
        $this->configureSmtpReady();
        Mail::fake();
        $id = $this->seedNotification();

        $lock = Cache::lock('smtp-notif-deliver:'.$id, 90);
        self::assertTrue($lock->get());

        try {
            $outcome = app(OperationalNotificationSmtpDelivery::class)->deliverById($id);
            self::assertSame(OperationalNotificationSmtpDelivery::OUTCOME_SKIPPED_LOCKED, $outcome);
            self::assertTrue(DatabaseNotification::query()->whereKey($id)->exists());
            Mail::assertNothingSent();
        } finally {
            $lock->release();
        }
    }

    public function test_settings_page_and_command_registered(): void
    {
        self::assertTrue(class_exists(\App\Filament\Pages\EmailSmtpSettings::class));
        self::assertTrue(class_exists(\App\Console\Commands\ProcessNotificationSmtpDeliveryCommand::class));
        $bootstrap = (string) file_get_contents(base_path('app/Core/Settings/CoreSettingsBootstrap.php'));
        self::assertStringContainsString('email-smtp', $bootstrap);
        $console = (string) file_get_contents(base_path('routes/console.php'));
        self::assertStringContainsString('notifications:smtp-deliver', $console);
    }

    public function test_mailable_view_does_not_use_reserved_message_variable(): void
    {
        $src = (string) file_get_contents(base_path('app/Mail/OperationalNotificationMail.php'));
        self::assertStringContainsString("'bodyText'", $src);
        self::assertStringNotContainsString("'message' => \$this->payload['message']", $src);

        $mailable = new OperationalNotificationMail([
            'subject' => '[SEO-OPS] Test',
            'title' => 'Title',
            'message' => 'Body copy must render',
            'website' => 'example.com',
            'status' => 'Test',
            'occurred_at' => '2026-01-01 00:00:00',
            'link' => 'https://example.com',
        ]);
        $html = $mailable->render();
        self::assertStringContainsString('Body copy must render', $html);
        self::assertStringContainsString('example.com', $html);
    }

    public function test_legacy_enabled_false_with_complete_transport_is_delivery_ready(): void
    {
        // Reproduce production bug: fields + encrypted password saved, enabled=false, status=not_configured.
        WpOption::set(SmtpSettings::OPTION_KEY, [
            SmtpSettings::KEY_ENABLED => false,
            SmtpSettings::KEY_PROVIDER => SmtpProviderMode::Gmail->value,
            SmtpSettings::KEY_HOST => SmtpSettings::GMAIL_HOST,
            SmtpSettings::KEY_PORT => 587,
            SmtpSettings::KEY_USERNAME => 'ops@gmail.com',
            SmtpSettings::KEY_PASSWORD_ENCRYPTED => \Illuminate\Support\Facades\Crypt::encryptString('abcdefghijklmnop'),
            SmtpSettings::KEY_ENCRYPTION => 'tls',
            SmtpSettings::KEY_FROM_EMAIL => 'ops@gmail.com',
            SmtpSettings::KEY_FROM_NAME => 'SEO-OPS',
            SmtpSettings::KEY_RECIPIENT => 'ops@gmail.com',
            SmtpSettings::KEY_STATUS => SmtpStatus::NotConfigured->value,
        ], 'no');
        app(SmtpSettings::class)->forgetMemo();

        $settings = app(SmtpSettings::class);
        self::assertTrue($settings->isDeliveryReady());
        self::assertSame(SmtpStatus::Configured, $settings->status());
        self::assertNull($settings->readinessError());
    }

    public function test_intentional_disable_is_not_generic_not_configured(): void
    {
        $this->configureSmtpReady();
        app(SmtpSettings::class)->save([
            SmtpSettings::KEY_ENABLED => false,
            SmtpSettings::KEY_PROVIDER => SmtpProviderMode::Gmail->value,
            SmtpSettings::KEY_USERNAME => 'ops@gmail.com',
            SmtpSettings::KEY_FROM_NAME => 'SEO-OPS',
            SmtpSettings::KEY_RECIPIENT => 'ops@gmail.com',
            'password' => '',
        ]);
        app(SmtpSettings::class)->forgetMemo();

        $settings = app(SmtpSettings::class);
        self::assertFalse($settings->isDeliveryReady());
        self::assertSame(SmtpStatus::Disabled, $settings->status());
        self::assertSame('smtp.readiness_disabled', $settings->readinessError());

        $result = app(OperationalNotificationSmtpDelivery::class)->sendTestEmail();
        self::assertFalse($result['ok']);
        self::assertSame('smtp.readiness_disabled', $result['error_code']);
        self::assertStringNotContainsString('SMTP is not configured', (string) $result['error']);
    }

    public function test_blank_password_on_resave_does_not_wipe_ciphertext(): void
    {
        $settings = app(SmtpSettings::class);
        $settings->save([
            SmtpSettings::KEY_ENABLED => true,
            SmtpSettings::KEY_PROVIDER => SmtpProviderMode::Gmail->value,
            SmtpSettings::KEY_USERNAME => 'ops@gmail.com',
            SmtpSettings::KEY_RECIPIENT => 'ops@gmail.com',
            'password' => 'abcd efgh ijkl mnop',
        ]);
        $before = $settings->decryptedPassword();
        $settings->forgetMemo();

        $settings->save([
            SmtpSettings::KEY_ENABLED => true,
            SmtpSettings::KEY_PROVIDER => SmtpProviderMode::Gmail->value,
            SmtpSettings::KEY_USERNAME => 'ops@gmail.com',
            SmtpSettings::KEY_RECIPIENT => 'ops@gmail.com',
            'password' => '',
        ]);
        $settings->forgetMemo();

        self::assertSame($before, app(SmtpSettings::class)->decryptedPassword());
    }

    public function test_gmail_quota_pauses_backlog_and_keeps_notification(): void
    {
        $this->configureSmtpReady();
        $id = $this->seedNotification();

        Mail::swap(new class
        {
            public function mailer(string $name): never
            {
                throw new \RuntimeException('Expected response code "354" but got code "550", with message "550-5.4.5 Daily user sending limit exceeded."');
            }
        });

        $outcome = app(OperationalNotificationSmtpDelivery::class)->deliverById($id);
        self::assertSame(OperationalNotificationSmtpDelivery::OUTCOME_SKIPPED_QUOTA, $outcome);
        self::assertTrue(DatabaseNotification::query()->whereKey($id)->exists());
        self::assertTrue(app(SmtpQuotaBackoff::class)->isPaused());

        // Backlog must no-op while paused (no retry storm).
        $result = app(OperationalNotificationSmtpDelivery::class)->processBacklog(50);
        self::assertSame(0, $result['processed']);
        self::assertSame(0, $result['failed']);
        self::assertTrue(DatabaseNotification::query()->whereKey($id)->exists());

        app(SmtpQuotaBackoff::class)->clear();
    }

    public function test_missing_enabled_key_defaults_to_enabled(): void
    {
        WpOption::set(SmtpSettings::OPTION_KEY, [
            SmtpSettings::KEY_PROVIDER => SmtpProviderMode::Custom->value,
            SmtpSettings::KEY_HOST => 'smtp.example.com',
            SmtpSettings::KEY_PORT => 587,
            SmtpSettings::KEY_USERNAME => 'ops@example.com',
            SmtpSettings::KEY_PASSWORD_ENCRYPTED => \Illuminate\Support\Facades\Crypt::encryptString('secret'),
            SmtpSettings::KEY_ENCRYPTION => 'tls',
            SmtpSettings::KEY_FROM_EMAIL => 'ops@example.com',
            SmtpSettings::KEY_FROM_NAME => 'SEO-OPS',
            SmtpSettings::KEY_RECIPIENT => 'ops@example.com',
            SmtpSettings::KEY_STATUS => SmtpStatus::Configured->value,
        ], 'no');
        app(SmtpSettings::class)->forgetMemo();

        self::assertTrue(app(SmtpSettings::class)->isEnabled());
        self::assertTrue(app(SmtpSettings::class)->isDeliveryReady());
    }

    /**
     * @param  array{title?: string}  $overrides
     */
    private function seedNotification(array $overrides = []): string
    {
        $userId = (int) (User::query()->value('id') ?? 0);
        if ($userId < 1) {
            $userId = (int) User::query()->insertGetId([
                'name' => 'Ops',
                'email' => 'ops-user@example.com',
                'password' => 'x',
                'role' => User::ROLE_ADMIN,
                'status' => User::STATUS_NORMAL,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $id = (string) Str::uuid();
        $title = (string) ($overrides['title'] ?? 'Site Health Error');
        DatabaseNotification::query()->create([
            'id' => $id,
            'type' => 'Filament\\Notifications\\Notification',
            'notifiable_type' => (new User())->getMorphClass(),
            'notifiable_id' => $userId,
            'data' => [
                'format' => 'filament',
                'title' => $title,
                'body' => '[site_health] WordPress Bridge không phản hồi',
                'status' => 'danger',
                'actions' => [
                    ['url' => '/seo', 'label' => 'Open'],
                ],
                'operational' => [
                    'event_code' => 'site_health.down',
                    'severity' => 'danger',
                    'context' => [
                        'site_id' => 1,
                        'domain' => 'example.com',
                    ],
                ],
            ],
            'event_code' => 'site_health.down',
            'severity' => 'danger',
            'dedup_key' => 'test:'.$id,
            'occurrence_count' => 1,
            'first_occurred_at' => now(),
            'last_occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function configureSmtpReady(): void
    {
        $settings = app(SmtpSettings::class);
        $result = $settings->save([
            SmtpSettings::KEY_ENABLED => true,
            SmtpSettings::KEY_PROVIDER => SmtpProviderMode::Custom->value,
            SmtpSettings::KEY_HOST => 'smtp.example.com',
            SmtpSettings::KEY_PORT => 587,
            SmtpSettings::KEY_USERNAME => 'ops@example.com',
            SmtpSettings::KEY_FROM_EMAIL => 'ops@example.com',
            SmtpSettings::KEY_FROM_NAME => 'SEO-OPS',
            SmtpSettings::KEY_RECIPIENT => 'ops@example.com',
            SmtpSettings::KEY_ENCRYPTION => 'tls',
            'password' => 'secret-password',
        ]);
        self::assertTrue($result['ok'], implode(',', $result['errors']));
        $settings->markTestResult(true);
        $settings->forgetMemo();

        Config::set('mail.mailers.'.SmtpMailerConfigurer::MAILER, [
            'transport' => 'array',
        ]);
    }
}
