<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Models\WpOption;
use Throwable;

/**
 * Pause operational SMTP delivery after provider quota (e.g. Gmail 550-5.4.5).
 * Prevents scheduler/backlog retry storms until the pause expires.
 */
final class SmtpQuotaBackoff
{
    public const OPTION_KEY = 'system_smtp_quota_pause';

    public const CACHE_KEY = 'system_smtp_quota_pause.v1';

    /** Default pause when Gmail daily limit is hit (hours). */
    public const DEFAULT_PAUSE_HOURS = 6;

    public function isPaused(): bool
    {
        $until = $this->pausedUntil();
        if ($until === null) {
            return false;
        }

        return $until->getTimestamp() > time();
    }

    public function pausedUntil(): ?\DateTimeInterface
    {
        $raw = $this->raw();
        $iso = trim((string) ($raw['until'] ?? ''));
        if ($iso === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($iso);
        } catch (Throwable) {
            return null;
        }
    }

    public function reason(): ?string
    {
        $reason = trim((string) ($this->raw()['reason'] ?? ''));

        return $reason !== '' ? $reason : null;
    }

    public function pauseForHours(int $hours, string $reason): void
    {
        $hours = max(1, min(48, $hours));
        $until = (new \DateTimeImmutable('now'))->modify('+'.$hours.' hours');
        $this->persist($until, $reason);
    }

    public function clear(): void
    {
        try {
            WpOption::deleteOption(self::OPTION_KEY);
        } catch (Throwable) {
        }
        $this->forgetCache();
    }

    public function detectQuotaExceeded(string $errorMessage): bool
    {
        $lower = strtolower($errorMessage);

        return str_contains($lower, 'daily user sending limit exceeded')
            || str_contains($lower, '5.4.5')
            || (str_contains($lower, '550') && str_contains($lower, 'sending limit'))
            || str_contains($lower, 'quota exceeded')
            || str_contains($lower, 'rate limit');
    }

    /**
     * @return array{until?: string, reason?: string}
     */
    private function raw(): array
    {
        if (function_exists('cache')) {
            try {
                $cached = cache()->get(self::CACHE_KEY);
                if (is_array($cached)) {
                    return $cached;
                }
            } catch (Throwable) {
            }
        }

        try {
            $stored = WpOption::get(self::OPTION_KEY, []);
            if (is_array($stored)) {
                if (function_exists('cache')) {
                    try {
                        cache()->put(self::CACHE_KEY, $stored, 3600);
                    } catch (Throwable) {
                    }
                }

                return $stored;
            }
        } catch (Throwable) {
        }

        return [];
    }

    private function persist(\DateTimeInterface $until, string $reason): void
    {
        $payload = [
            'until' => $until->format(\DateTimeInterface::ATOM),
            'reason' => trim($reason),
        ];
        try {
            WpOption::set(self::OPTION_KEY, $payload, 'no');
        } catch (Throwable) {
        }
        if (function_exists('cache')) {
            try {
                cache()->put(self::CACHE_KEY, $payload, 3600);
            } catch (Throwable) {
            }
        }
    }

    private function forgetCache(): void
    {
        if (! function_exists('cache')) {
            return;
        }
        try {
            cache()->forget(self::CACHE_KEY);
        } catch (Throwable) {
        }
    }
}
