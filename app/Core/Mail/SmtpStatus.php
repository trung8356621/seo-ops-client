<?php

declare(strict_types=1);

namespace App\Core\Mail;

enum SmtpStatus: string
{
    case NotConfigured = 'not_configured';
    case Configured = 'configured';
    case Disabled = 'disabled';
    case TestFailed = 'test_failed';
    case TestSuccessful = 'test_successful';

    public static function tryFromMixed(mixed $value): self
    {
        $raw = strtolower(trim((string) $value));

        return self::tryFrom($raw) ?? self::NotConfigured;
    }
}
