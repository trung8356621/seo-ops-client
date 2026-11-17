<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Mail\OperationalNotificationSmtpDelivery;
use App\Core\Mail\SmtpQuotaBackoff;
use App\Core\Mail\SmtpSettings;
use Illuminate\Console\Command;

final class ProcessNotificationSmtpDeliveryCommand extends Command
{
    protected $signature = 'notifications:smtp-deliver {--limit=50 : Max notifications per run}';

    protected $description = 'Deliver operational database notifications via SMTP and delete on success';

    public function handle(
        SmtpSettings $settings,
        OperationalNotificationSmtpDelivery $delivery,
        SmtpQuotaBackoff $quotaBackoff,
    ): int {
        if (! $settings->isDeliveryReady()) {
            $this->info('SMTP not configured — keeping notifications in database.');

            return self::SUCCESS;
        }

        if ($quotaBackoff->isPaused()) {
            $until = $quotaBackoff->pausedUntil();
            $this->warn(sprintf(
                'SMTP quota pause active until %s (%s) — keeping notifications in database.',
                $until?->format('c') ?? 'unknown',
                $quotaBackoff->reason() ?? 'quota',
            ));

            return self::SUCCESS;
        }

        $limit = (int) $this->option('limit');
        $result = $delivery->processBacklog($limit);

        $this->info(sprintf(
            'SMTP delivery: processed=%d sent=%d failed=%d skipped=%d',
            $result['processed'],
            $result['sent'],
            $result['failed'],
            $result['skipped'],
        ));

        return self::SUCCESS;
    }
}
