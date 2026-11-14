<?php

declare(strict_types=1);

namespace App\Core\Mail;

use Illuminate\Support\Facades\Config;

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

        Config::set('mail.mailers.'.self::MAILER, $transport);
        Config::set('mail.from.address', $from['address']);
        Config::set('mail.from.name', $from['name']);

        return true;
    }
}
