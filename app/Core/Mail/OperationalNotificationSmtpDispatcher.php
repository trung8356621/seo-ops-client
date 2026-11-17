<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Jobs\DeliverOperationalNotificationSmtpJob;
use Throwable;

/**
 * Soft-entry from operational notification writers — never throws into Site Health / cron.
 */
final class OperationalNotificationSmtpDispatcher
{
    public function __construct(
        private readonly SmtpSettings $settings,
        private readonly SmtpQuotaBackoff $quotaBackoff,
    ) {}

    public function dispatchAfterPersist(?string $notificationId): void
    {
        $id = trim((string) $notificationId);
        if ($id === '') {
            return;
        }

        try {
            if (! $this->settings->isDeliveryReady()) {
                return;
            }
            // Keep DB row; backlog resumes after pause expires.
            if ($this->quotaBackoff->isPaused()) {
                return;
            }

            DeliverOperationalNotificationSmtpJob::dispatch($id)->afterCommit();
        } catch (Throwable) {
            // Delivery must never break notification writers.
        }
    }
}
