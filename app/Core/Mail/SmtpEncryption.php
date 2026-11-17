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
     * null → MailManager picks smtps for 465, smtp (STARTTLS) otherwise.
     */
    public function mailScheme(): ?string
    {
        return match ($this) {
            self::Ssl => 'smtps',
            self::Tls, self::None => null,
        };
    }

    public function suggestedPort(): int
    {
        return match ($this) {
            self::Ssl => 465,
            self::Tls, self::None => 587,
        };
    }

    /**
     * Symfony DSN option — disable auto STARTTLS only for explicit "none".
     */
    public function autoTls(): bool
    {
        return $this !== self::None;
    }
}
