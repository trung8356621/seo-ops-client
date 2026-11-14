<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Mail\OperationalNotificationSmtpDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class DeliverOperationalNotificationSmtpJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public readonly string $notificationId,
    ) {}

    public function handle(OperationalNotificationSmtpDelivery $delivery): void
    {
        // Failures keep the DB row; scheduled backlog retries later.
        $delivery->deliverById($this->notificationId);
    }
}
