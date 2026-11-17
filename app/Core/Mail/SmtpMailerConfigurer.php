<?php

declare(strict_types=1);

namespace App\Core\Mail;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Apply installation SMTP settings onto a dedicated runtime mailer (never mutates .env).
 */
final class SmtpMailerConfigurer
{
    public const MAILER = 'seo_ops_smtp';

    public function __construct(
        private readonly SmtpSettings $settings,
    ) {}

    public function apply(): bool
    {
        if (! $this->settings->isDeliveryReady()) {
            return false;
        }

        $transport = $this->settings->transportConfig();
        $from = $this->settings->fromAddress();

        Config::set('mail.mailers.'.self::MAILER, array_merge($transport, [
            'from' => [
                'address' => $from['address'],
                'name' => $from['name'],
            ],
        ]));
        Config::set('mail.from.address', $from['address']);
        Config::set('mail.from.name', $from['name']);

        // Drop any cached mailer built before Config::set (Octane / repeat calls).
        try {
            Mail::purge(self::MAILER);
        } catch (Throwable) {
        }

        return true;
    }
}
