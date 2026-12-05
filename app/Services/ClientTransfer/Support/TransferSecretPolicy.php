<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Support;

/**
 * Secret policy for portable SEO-OPS transfer packages (P0-2).
 *
 * - Export never writes credentials (WordPress bridge tokens, API keys, OAuth
 *   tokens, passwords) into a package.
 * - Import never writes credentials found in a package (legacy V1 packages
 *   exported before this policy carried bridge tokens verbatim). Existing
 *   target credentials are left untouched.
 * - Secret values are never echoed into logs, run reports or evidence.
 *
 * Moving credentials for a real production migration is out of scope
 * (backlog: encrypted credential envelope).
 */
final class TransferSecretPolicy
{
    public const POLICY = 'excluded';

    /** Site meta keys holding WordPress bridge credentials. */
    public const SITE_SECRET_META_KEYS = [
        'seo_read_token',
        'seo_migration_token',
        'seo_sync_callback_secret',
    ];

    /**
     * Whole-word / segment patterns for credential-like setting keys.
     * Deliberately NOT a bare "key" substring (that dropped keyword_* settings).
     */
    private const SECRET_KEY_PATTERNS = [
        '/(^|[_.\-])(password|passwd|pwd)($|[_.\-])/i',
        '/(^|[_.\-])secret(s)?($|[_.\-])/i',
        '/(^|[_.\-])token(s)?($|[_.\-])/i',
        '/(^|[_.\-])(api|access|private|secret|service|client|license|signing)[_.\-]?key($|[_.\-])/i',
        '/^key$/i',
        '/(^|[_.\-])apikey($|[_.\-])/i',
        '/(^|[_.\-])auth(orization)?($|[_.\-])/i',
        '/(^|[_.\-])(credential|credentials|cookie|session_id|bearer|oauth|refresh)($|[_.\-])/i',
        '/(^|[_.\-])(client_secret|webhook_secret)($|[_.\-])/i',
    ];

    public static function isSecretSiteMetaKey(string $key): bool
    {
        return in_array($key, self::SITE_SECRET_META_KEYS, true);
    }

    public static function isSecretSettingKey(string $key): bool
    {
        foreach (self::SECRET_KEY_PATTERNS as $pattern) {
            if (preg_match($pattern, $key) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Recursively drops credential-like keys from a settings array.
     *
     * @param  array<mixed>  $settings
     * @return array<mixed>
     */
    public static function stripSecretSettings(array $settings, ?int &$removed = null): array
    {
        $removed ??= 0;
        $clean = [];
        foreach ($settings as $key => $value) {
            if (is_string($key) && self::isSecretSettingKey($key)) {
                $removed++;

                continue;
            }
            $clean[$key] = is_array($value) ? self::stripSecretSettings($value, $removed) : $value;
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $portableMeta
     * @return array{0: array<string, mixed>, 1: list<string>} [clean meta, stripped key names]
     */
    public static function stripSiteSecrets(array $portableMeta): array
    {
        $stripped = [];
        foreach (self::SITE_SECRET_META_KEYS as $key) {
            if (array_key_exists($key, $portableMeta)) {
                if ($portableMeta[$key] !== null && (string) $portableMeta[$key] !== '') {
                    $stripped[] = $key;
                }
                unset($portableMeta[$key]);
            }
        }

        return [$portableMeta, $stripped];
    }

    /**
     * Replaces any known secret value inside a free-text message.
     *
     * @param  list<string>  $secrets
     */
    public static function redact(string $message, array $secrets): string
    {
        foreach ($secrets as $secret) {
            if (is_string($secret) && strlen($secret) >= 6) {
                $message = str_replace($secret, '[REDACTED]', $message);
            }
        }

        return $message;
    }

    /**
     * Short non-reversible fingerprint for evidence ("same token or not") without the value.
     */
    public static function fingerprint(string $secret): string
    {
        return substr(hash('sha256', 'seo-ops-transfer-secret:'.$secret), 0, 12);
    }
}
