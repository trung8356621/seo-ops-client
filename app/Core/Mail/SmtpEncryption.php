<?php

declare(strict_types=1);

namespace App\Core\Mail;

enum SmtpEncryption: string
{
    case None = 'none';
    case Tls = 'tls';
    case Ssl = 'ssl';

    public static function tryFromMixed(mixed $value): self
    {
        $raw = strtolower(trim((string) $value));

        return self::tryFrom($raw) ?? self::Tls;
    }

    /**
     * Laravel 12 mailers.smtp.scheme (replaces legacy MAIL_ENCRYPTION).
     */
    public function mailScheme(): ?string
    {
        return match ($this) {
            self::Ssl => 'smtps',
            self::Tls, self::None => null,
        };
    }
}
