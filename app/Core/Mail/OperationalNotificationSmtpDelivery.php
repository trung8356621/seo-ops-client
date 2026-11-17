<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Mail\OperationalNotificationMail;
use App\Models\Site;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Database → SMTP → delete-on-success for operational notifications.
 */
final class OperationalNotificationSmtpDelivery
{
    public const OUTCOME_SKIPPED_NOT_CONFIGURED = 'skipped_not_configured';

    public const OUTCOME_SKIPPED_MISSING = 'skipped_missing';

    public const OUTCOME_SKIPPED_LOCKED = 'skipped_locked';

    public const OUTCOME_SENT_DELETED = 'sent_deleted';

    public const OUTCOME_FAILED = 'failed';

    public const OUTCOME_SKIPPED_QUOTA = 'skipped_quota';

    public function __construct(
        private readonly SmtpSettings $settings,
        private readonly SmtpMailerConfigurer $mailer,
        private readonly SmtpQuotaBackoff $quotaBackoff,
    ) {}

    public function deliverById(string $notificationId): string
    {
        if (! $this->settings->isDeliveryReady()) {
            return self::OUTCOME_SKIPPED_NOT_CONFIGURED;
        }

        if ($this->quotaBackoff->isPaused()) {
            return self::OUTCOME_SKIPPED_QUOTA;
        }

        if (! Schema::hasTable('notifications')) {
            return self::OUTCOME_SKIPPED_MISSING;
        }

        $lockKey = 'smtp-notif-deliver:'.$notificationId;
        $lock = Cache::lock($lockKey, 90);
        $acquired = false;

        try {
            $acquired = (bool) $lock->get();
            if (! $acquired) {
                return self::OUTCOME_SKIPPED_LOCKED;
            }

            /** @var DatabaseNotification|null $row */
            $row = DatabaseNotification::query()->whereKey($notificationId)->first();
            if (! $row instanceof DatabaseNotification) {
                return self::OUTCOME_SKIPPED_MISSING;
            }

            if (! $this->isOperational($row)) {
                return self::OUTCOME_SKIPPED_MISSING;
            }

            if (! $this->mailer->apply()) {
                return self::OUTCOME_SKIPPED_NOT_CONFIGURED;
            }

            $payload = $this->buildPayload($row);
            $recipients = $this->settings->recipientList();
            if ($recipients === []) {
                return self::OUTCOME_SKIPPED_NOT_CONFIGURED;
            }

            Mail::mailer(SmtpMailerConfigurer::MAILER)
                ->to($recipients)
                ->send(new OperationalNotificationMail($payload));

            // Re-check existence — manual delete must not crash the worker.
            $stillThere = DatabaseNotification::query()->whereKey($notificationId)->exists();
            if ($stillThere) {
                DatabaseNotification::query()->whereKey($notificationId)->delete();
            }

            return self::OUTCOME_SENT_DELETED;
        } catch (LockTimeoutException) {
            return self::OUTCOME_SKIPPED_LOCKED;
        } catch (Throwable $e) {
            $errorMessage = $e->getMessage();
            if ($this->quotaBackoff->detectQuotaExceeded($errorMessage)) {
                $this->quotaBackoff->pauseForHours(
                    SmtpQuotaBackoff::DEFAULT_PAUSE_HOURS,
                    'Gmail/SMTP daily sending limit exceeded',
                );
                Log::warning('smtp.notification_quota_paused', [
                    'notification_id' => $notificationId,
                    'hours' => SmtpQuotaBackoff::DEFAULT_PAUSE_HOURS,
                    'error' => $errorMessage,
                ]);

                return self::OUTCOME_SKIPPED_QUOTA;
            }

            Log::warning('smtp.notification_delivery_failed', [
                'notification_id' => $notificationId,
                'error' => $errorMessage,
            ]);

            return self::OUTCOME_FAILED;
        } finally {
            if ($acquired) {
                try {
                    $lock->release();
                } catch (Throwable) {
                }
            }
        }
    }

    /**
     * @return array{processed: int, sent: int, failed: int, skipped: int}
     */
    public function processBacklog(int $limit = 50): array
    {
        $processed = 0;
        $sent = 0;
        $failed = 0;
        $skipped = 0;

        if (! $this->settings->isDeliveryReady() || ! Schema::hasTable('notifications')) {
            return compact('processed', 'sent', 'failed', 'skipped');
        }

        if ($this->quotaBackoff->isPaused()) {
            return compact('processed', 'sent', 'failed', 'skipped');
        }

        $limit = max(1, min(200, $limit));

        $ids = DatabaseNotification::query()
            ->whereNotNull('event_code')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->all();

        foreach ($ids as $id) {
            $outcome = $this->deliverById((string) $id);
            $processed++;
            match ($outcome) {
                self::OUTCOME_SENT_DELETED => $sent++,
                self::OUTCOME_FAILED => $failed++,
                default => $skipped++,
            };
            // Stop the batch immediately after quota — avoid hammering Gmail.
            if ($outcome === self::OUTCOME_SKIPPED_QUOTA || $this->quotaBackoff->isPaused()) {
                break;
            }
        }

        return compact('processed', 'sent', 'failed', 'skipped');
    }

    /**
     * @return array{ok: bool, error: ?string, error_code: ?string, recipients?: list<string>, via?: string}
     */
    public function sendTestEmail(): array
    {
        $blocker = $this->settings->readinessError();
        if ($blocker !== null) {
            $message = (string) __($blocker);
            $this->settings->markTestResult(false, $message);

            return ['ok' => false, 'error' => $message, 'error_code' => $blocker];
        }

        if ($this->quotaBackoff->isPaused()) {
            $message = (string) __('smtp.transport_quota', [
                'detail' => $this->quotaBackoff->reason() ?? 'quota pause active',
            ]);
            $this->settings->markTestResult(false, $message);

            return ['ok' => false, 'error' => $message, 'error_code' => 'smtp.transport_quota'];
        }

        try {
            if (! $this->mailer->apply()) {
                $message = (string) __('smtp.readiness_mailer_apply_failed');
                $this->settings->markTestResult(false, $message);

                return ['ok' => false, 'error' => $message, 'error_code' => 'smtp.readiness_mailer_apply_failed'];
            }

            $recipients = $this->settings->recipientList();
            if ($recipients === []) {
                $message = (string) __('smtp.readiness_missing_recipient');
                $this->settings->markTestResult(false, $message);

                return ['ok' => false, 'error' => $message, 'error_code' => 'smtp.readiness_missing_recipient'];
            }

            $from = $this->settings->fromAddress();
            $snap = $this->settings->publicSnapshot();
            $payload = [
                'subject' => '[SEO-OPS] SMTP Test Email',
                'title' => 'SMTP Test Email',
                'message' => 'SEO-OPS accepted this message for delivery via your SMTP settings.',
                'website' => parse_url((string) config('app.url', ''), PHP_URL_HOST) ?: 'SEO-OPS',
                'status' => 'Test',
                'occurred_at' => now()->toDateTimeString(),
                'link' => url('/admin/settings/email-smtp'),
                'from_address' => $from['address'],
                'from_name' => $from['name'],
            ];

            Log::info('smtp.test_email_attempt', [
                'host' => $snap[SmtpSettings::KEY_HOST] ?? null,
                'port' => $snap[SmtpSettings::KEY_PORT] ?? null,
                'encryption' => $snap[SmtpSettings::KEY_ENCRYPTION] ?? null,
                'username' => $snap[SmtpSettings::KEY_USERNAME] ?? null,
                'recipient_count' => count($recipients),
                // Never log password / app password.
            ]);

            Mail::mailer(SmtpMailerConfigurer::MAILER)
                ->to($recipients)
                ->send(new OperationalNotificationMail($payload));

            $this->settings->markTestResult(true);

            return [
                'ok' => true,
                'error' => null,
                'error_code' => null,
                'recipients' => $recipients,
                'via' => sprintf(
                    '%s:%d/%s',
                    (string) ($snap[SmtpSettings::KEY_HOST] ?? ''),
                    (int) ($snap[SmtpSettings::KEY_PORT] ?? 0),
                    (string) ($snap[SmtpSettings::KEY_ENCRYPTION] ?? ''),
                ),
            ];
        } catch (Throwable $e) {
            $classified = $this->classifyTransportError($e);
            if ($classified['code'] === 'smtp.transport_quota') {
                $this->quotaBackoff->pauseForHours(
                    SmtpQuotaBackoff::DEFAULT_PAUSE_HOURS,
                    'Gmail/SMTP daily sending limit exceeded (test email)',
                );
            }
            $this->settings->markTestResult(false, $classified['message']);

            Log::warning('smtp.test_email_failed', [
                'error_code' => $classified['code'],
                'error' => $classified['message'],
            ]);

            return [
                'ok' => false,
                'error' => $classified['message'],
                'error_code' => $classified['code'],
            ];
        }
    }

    /**
     * @return array{code: string, message: string}
     */
    private function classifyTransportError(Throwable $e): array
    {
        $raw = $e->getMessage();
        // Never leak secrets if a provider echoes credentials.
        $safe = preg_replace('/(password|pass|pwd|secret|app[_-]?password)\s*[:=]\s*\S+/i', '$1=[redacted]', $raw) ?? $raw;
        $lower = strtolower($safe);

        if ($this->quotaBackoff->detectQuotaExceeded($safe)) {
            return [
                'code' => 'smtp.transport_quota',
                'message' => (string) __('smtp.transport_quota', ['detail' => $safe]),
            ];
        }

        if (str_contains($lower, 'authentication')
            || str_contains($lower, 'auth')
            || str_contains($lower, '535')
            || str_contains($lower, '534')
            || str_contains($lower, 'username and password')
            || str_contains($lower, 'bad credentials')
            || str_contains($lower, 'invalid login')
        ) {
            return [
                'code' => 'smtp.transport_auth',
                'message' => (string) __('smtp.transport_auth', ['detail' => $safe]),
            ];
        }

        if (str_contains($lower, 'certificate')
            || str_contains($lower, 'ssl')
            || str_contains($lower, 'tls')
            || str_contains($lower, 'handshake')
            || str_contains($lower, 'stream_socket')
        ) {
            return [
                'code' => 'smtp.transport_tls',
                'message' => (string) __('smtp.transport_tls', ['detail' => $safe]),
            ];
        }

        if (str_contains($lower, 'recipient')
            || str_contains($lower, 'rcpt')
            || str_contains($lower, 'mailbox')
            || str_contains($lower, '550')
            || str_contains($lower, '551')
            || str_contains($lower, '553')
        ) {
            return [
                'code' => 'smtp.transport_recipient',
                'message' => (string) __('smtp.transport_recipient', ['detail' => $safe]),
            ];
        }

        if (str_contains($lower, 'timed out')
            || str_contains($lower, 'timeout')
            || str_contains($lower, 'connection refused')
            || str_contains($lower, 'could not connect')
            || str_contains($lower, 'failed to connect')
            || str_contains($lower, 'network')
            || str_contains($lower, 'getaddrinfo')
            || str_contains($lower, 'name or service not known')
            || str_contains($lower, 'operation timed out')
            || str_contains($lower, 'connection timed out')
        ) {
            $port = (int) ($this->settings->publicSnapshot()[SmtpSettings::KEY_PORT] ?? 0);
            $hint = $port === 587
                ? (string) __('smtp.transport_network_hint_587')
                : '';

            return [
                'code' => 'smtp.transport_network',
                'message' => trim((string) __('smtp.transport_network', ['detail' => $safe]).' '.$hint),
            ];
        }

        return [
            'code' => 'smtp.transport_unknown',
            'message' => (string) __('smtp.transport_unknown', ['detail' => $safe]),
        ];
    }

    private function isOperational(DatabaseNotification $row): bool
    {
        $eventCode = trim((string) ($row->getAttribute('event_code') ?? ''));
        if ($eventCode !== '') {
            return true;
        }

        $data = is_array($row->data) ? $row->data : [];

        return is_array($data['operational'] ?? null);
    }

    /**
     * @return array{
     *   subject: string,
     *   title: string,
     *   message: string,
     *   website: string,
     *   status: string,
     *   occurred_at: string,
     *   link: ?string
     * }
     */
    private function buildPayload(DatabaseNotification $row): array
    {
        $data = is_array($row->data) ? $row->data : [];
        $ops = is_array($data['operational'] ?? null) ? $data['operational'] : [];
        $context = is_array($ops['context'] ?? null) ? $ops['context'] : [];

        $title = $this->plain((string) ($data['title'] ?? 'Notification'));
        $message = $this->plain((string) ($data['body'] ?? $ops['message'] ?? ''));
        $severity = $this->plain((string) ($row->getAttribute('severity') ?? $ops['severity'] ?? 'info'));
        $website = $this->resolveWebsite($context);
        $link = $this->resolveLink($data);
        $occurred = $row->getAttribute('last_occurred_at')
            ?? $row->getAttribute('first_occurred_at')
            ?? $row->created_at;
        $occurredAt = $occurred ? (string) $occurred : now()->toDateTimeString();

        $subjectSite = $website !== '' ? $website : 'SEO-OPS';
        $subject = sprintf('[SEO-OPS] %s — %s', $title !== '' ? $title : 'Notification', $subjectSite);

        $from = $this->settings->fromAddress();

        return [
            'subject' => $this->plain($subject),
            'title' => $title,
            'message' => $message,
            'website' => $website,
            'status' => ucfirst($severity),
            'occurred_at' => $this->plain($occurredAt),
            'link' => $link,
            'from_address' => $from['address'],
            'from_name' => $from['name'],
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function resolveWebsite(array $context): string
    {
        foreach (['domain', 'site_domain', 'website'] as $key) {
            $value = trim((string) ($context[$key] ?? ''));
            if ($value !== '') {
                return $this->plain($value);
            }
        }

        $siteId = (int) ($context['site_id'] ?? 0);
        if ($siteId > 0 && class_exists(Site::class) && Schema::hasTable('sites')) {
            try {
                $domain = Site::query()->whereKey($siteId)->value('domain');
                if (is_string($domain) && trim($domain) !== '') {
                    return $this->plain($domain);
                }
            } catch (Throwable) {
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveLink(array $data): ?string
    {
        $actions = is_array($data['actions'] ?? null) ? $data['actions'] : [];
        foreach ($actions as $action) {
            if (! is_array($action)) {
                continue;
            }
            $url = trim((string) ($action['url'] ?? ''));
            if ($url !== '' && preg_match('#^https?://#i', $url) === 1) {
                return $url;
            }
            if ($url !== '' && str_starts_with($url, '/')) {
                return url($url);
            }
        }

        return null;
    }

    private function plain(string $value): string
    {
        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
