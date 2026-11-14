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

    public function __construct(
        private readonly SmtpSettings $settings,
        private readonly SmtpMailerConfigurer $mailer,
    ) {}

    public function deliverById(string $notificationId): string
    {
        if (! $this->settings->isDeliveryReady()) {
            return self::OUTCOME_SKIPPED_NOT_CONFIGURED;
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
            Log::warning('smtp.notification_delivery_failed', [
                'notification_id' => $notificationId,
                'error' => $e->getMessage(),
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
        }

        return compact('processed', 'sent', 'failed', 'skipped');
    }

    public function sendTestEmail(): array
    {
        if (! $this->settings->isDeliveryReady()) {
            $this->settings->markTestResult(false, 'SMTP is not configured.');

            return ['ok' => false, 'error' => 'SMTP is not configured.'];
        }

        try {
            if (! $this->mailer->apply()) {
                $this->settings->markTestResult(false, 'SMTP is not configured.');

                return ['ok' => false, 'error' => 'SMTP is not configured.'];
            }

            $payload = [
                'subject' => '[SEO-OPS] SMTP Test Email',
                'title' => 'SMTP Test Email',
                'message' => 'SEO-OPS accepted this message for delivery via your SMTP settings.',
                'website' => parse_url((string) config('app.url', ''), PHP_URL_HOST) ?: 'SEO-OPS',
                'status' => 'Test',
                'occurred_at' => now()->toDateTimeString(),
                'link' => url('/admin/settings/email-smtp'),
            ];

            Mail::mailer(SmtpMailerConfigurer::MAILER)
                ->to($this->settings->recipientList())
                ->send(new OperationalNotificationMail($payload));

            $this->settings->markTestResult(true);

            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            $this->settings->markTestResult(false, $e->getMessage());

            return ['ok' => false, 'error' => $e->getMessage()];
        }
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

        return [
            'subject' => $this->plain($subject),
            'title' => $title,
            'message' => $message,
            'website' => $website,
            'status' => ucfirst($severity),
            'occurred_at' => $this->plain($occurredAt),
            'link' => $link,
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
