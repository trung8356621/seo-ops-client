<?php

declare(strict_types=1);

namespace App\Core\Mail;

enum SmtpProviderMode: string
{
    case Gmail = 'gmail';
    case Custom = 'custom';

    public static function tryFromMixed(mixed $value): self
    {
        $raw = strtolower(trim((string) $value));

        return self::tryFrom($raw) ?? self::Gmail;
    }
}
