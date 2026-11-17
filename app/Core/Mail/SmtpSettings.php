<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Models\WpOption;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Installation-scoped SMTP settings for operational notification delivery.
 * Password / App Password stored encrypted in wp_options — never returned to API/UI.
 */
final class SmtpSettings
{
    public const OPTION_KEY = 'system_smtp_settings';

    public const KEY_ENABLED = 'enabled';

    public const KEY_PROVIDER = 'provider';

    public const KEY_HOST = 'host';

    public const KEY_PORT = 'port';

    public const KEY_USERNAME = 'username';

    public const KEY_PASSWORD_ENCRYPTED = 'password_encrypted';

    public const KEY_ENCRYPTION = 'encryption';

    public const KEY_FROM_EMAIL = 'from_email';

    public const KEY_FROM_NAME = 'from_name';

    public const KEY_RECIPIENT = 'recipient_email';

    public const KEY_STATUS = 'status';

    public const KEY_LAST_TEST_AT = 'last_test_at';

    public const KEY_LAST_TEST_ERROR = 'last_test_error';

    public const DEFAULT_FROM_NAME = 'SEO-OPS';

    public const GMAIL_HOST = 'smtp.gmail.com';

    public const GMAIL_PORT = 587;

    private const CACHE_KEY = 'system_smtp_settings.v1';

    /** @var array<string, mixed>|null */
    private ?array $memo = null;

    /**
     * @return array{
     *   enabled: bool,
     *   provider: string,
     *   host: string,
     *   port: int,
     *   username: string,
     *   encryption: string,
     *   from_email: string,
     *   from_name: string,
     *   recipient_email: string,
     *   status: string,
     *   last_test_at: ?string,
     *   last_test_error: ?string,
     *   has_password: bool,
     *   password_decryptable: bool,
     *   readiness_error: ?string
     * }
     */
    public function publicSnapshot(): array
    {
        $raw = $this->raw();

        return [
            self::KEY_ENABLED => $this->isEnabled(),
            self::KEY_PROVIDER => SmtpProviderMode::tryFromMixed($raw[self::KEY_PROVIDER] ?? null)->value,
            self::KEY_HOST => (string) ($raw[self::KEY_HOST] ?? ''),
            self::KEY_PORT => (int) ($raw[self::KEY_PORT] ?? self::GMAIL_PORT),
            self::KEY_USERNAME => (string) ($raw[self::KEY_USERNAME] ?? ''),
            self::KEY_ENCRYPTION => SmtpEncryption::tryFromMixed($raw[self::KEY_ENCRYPTION] ?? null)->value,
            self::KEY_FROM_EMAIL => (string) ($raw[self::KEY_FROM_EMAIL] ?? ''),
            self::KEY_FROM_NAME => (string) ($raw[self::KEY_FROM_NAME] ?? self::DEFAULT_FROM_NAME),
            self::KEY_RECIPIENT => (string) ($raw[self::KEY_RECIPIENT] ?? ''),
            self::KEY_STATUS => $this->status()->value,
            self::KEY_LAST_TEST_AT => isset($raw[self::KEY_LAST_TEST_AT]) ? (string) $raw[self::KEY_LAST_TEST_AT] : null,
            self::KEY_LAST_TEST_ERROR => isset($raw[self::KEY_LAST_TEST_ERROR]) ? (string) $raw[self::KEY_LAST_TEST_ERROR] : null,
            'has_password' => $this->hasPasswordCiphertext(),
            'password_decryptable' => $this->canDecryptPassword(),
            'readiness_error' => $this->readinessError(),
        ];
    }

    public function isEnabled(): bool
    {
        $raw = $this->raw();
        if (! array_key_exists(self::KEY_ENABLED, $raw)) {
            // New / legacy rows without the flag: treat as enabled so complete configs are usable.
            return true;
        }

        $enabled = $this->parseBool($raw[self::KEY_ENABLED], true);
        if ($enabled) {
            return true;
        }

        // Legacy bug fingerprint: complete transport was saved with enabled=false while status
        // stayed not_configured (Toggle defaulted off on first hydrate). Do not treat intentional
        // Disabled status the same way.
        $storedStatus = SmtpStatus::tryFromMixed($raw[self::KEY_STATUS] ?? null);
        if (
            $storedStatus === SmtpStatus::NotConfigured
            && $this->hasCompleteTransportFields()
        ) {
            return true;
        }

        return false;
    }

    public function isDeliveryReady(): bool
    {
        return $this->readinessError() === null;
    }

    /**
     * Human-readable blocker for Test Email / status — never generic when config is present.
     */
    public function readinessError(): ?string
    {
        $raw = $this->raw();

        if (! $this->isEnabled()) {
            return 'smtp.readiness_disabled';
        }

        $host = trim((string) ($raw[self::KEY_HOST] ?? ''));
        $username = trim((string) ($raw[self::KEY_USERNAME] ?? ''));
        $from = trim((string) ($raw[self::KEY_FROM_EMAIL] ?? ''));
        $recipient = trim((string) ($raw[self::KEY_RECIPIENT] ?? ''));
        $port = (int) ($raw[self::KEY_PORT] ?? 0);

        if ($host === '') {
            return 'smtp.readiness_missing_host';
        }
        if ($port < 1 || $port > 65535) {
            return 'smtp.readiness_invalid_port';
        }
        if ($username === '' || ! filter_var($username, FILTER_VALIDATE_EMAIL)) {
            return 'smtp.readiness_missing_username';
        }
        if ($from === '' || ! filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return 'smtp.readiness_missing_from';
        }
        if ($this->recipientList() === []) {
            return 'smtp.readiness_missing_recipient';
        }
        if (! $this->hasPasswordCiphertext()) {
            return 'smtp.readiness_missing_password';
        }
        if (! $this->canDecryptPassword()) {
            return 'smtp.readiness_password_undecryptable';
        }

        return null;
    }

    /**
     * Transport fields present (ignores enabled + decrypt) — used for status UX.
     */
    public function hasCompleteTransportFields(): bool
    {
        $raw = $this->raw();
        $host = trim((string) ($raw[self::KEY_HOST] ?? ''));
        $username = trim((string) ($raw[self::KEY_USERNAME] ?? ''));
        $from = trim((string) ($raw[self::KEY_FROM_EMAIL] ?? ''));
        $port = (int) ($raw[self::KEY_PORT] ?? 0);

        return $host !== ''
            && $username !== ''
            && filter_var($username, FILTER_VALIDATE_EMAIL) !== false
            && $from !== ''
            && filter_var($from, FILTER_VALIDATE_EMAIL) !== false
            && $port >= 1
            && $port <= 65535
            && $this->recipientList() !== []
            && $this->hasPasswordCiphertext();
    }

    /**
     * @return list<string>
     */
    public function recipientList(): array
    {
        $raw = trim((string) ($this->raw()[self::KEY_RECIPIENT] ?? ''));
        if ($raw === '') {
            return [];
        }

        $parts = preg_split('/\s*,\s*/', $raw) ?: [];
        $out = [];
        foreach ($parts as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[$email] = $email;
            }
        }

        return array_values($out);
    }

    public function decryptedPassword(): ?string
    {
        $encrypted = (string) ($this->raw()[self::KEY_PASSWORD_ENCRYPTED] ?? '');
        if ($encrypted === '') {
            return null;
        }

        try {
            $plain = Crypt::decryptString($encrypted);

            return is_string($plain) && $plain !== '' ? $plain : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function hasPasswordCiphertext(): bool
    {
        return trim((string) ($this->raw()[self::KEY_PASSWORD_ENCRYPTED] ?? '')) !== '';
    }

    public function canDecryptPassword(): bool
    {
        return $this->decryptedPassword() !== null;
    }

    /** @deprecated use hasPasswordCiphertext/canDecryptPassword */
    public function hasPassword(): bool
    {
        return $this->canDecryptPassword();
    }

    public function status(): SmtpStatus
    {
        if (! $this->isDeliveryReady()) {
            if (! $this->isEnabled() && $this->hasCompleteTransportFields()) {
                return SmtpStatus::Disabled;
            }

            return SmtpStatus::NotConfigured;
        }

        $stored = SmtpStatus::tryFromMixed($this->raw()[self::KEY_STATUS] ?? null);
        if (in_array($stored, [SmtpStatus::NotConfigured, SmtpStatus::Disabled], true)) {
            return SmtpStatus::Configured;
        }

        return $stored;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, errors: list<string>, snapshot: array<string, mixed>}
     */
    public function save(array $input): array
    {
        $provider = SmtpProviderMode::tryFromMixed($input[self::KEY_PROVIDER] ?? SmtpProviderMode::Gmail->value);
        $enabled = array_key_exists(self::KEY_ENABLED, $input)
            ? $this->parseBool($input[self::KEY_ENABLED], true)
            : true;

        if ($provider === SmtpProviderMode::Gmail) {
            $username = strtolower(trim((string) ($input[self::KEY_USERNAME] ?? $input['gmail_address'] ?? '')));
            $host = self::GMAIL_HOST;
            // Default TLS/587; allow Advanced SSL/465 when outbound 587 is blocked (common on some VPS).
            $encryption = SmtpEncryption::tryFromMixed($input[self::KEY_ENCRYPTION] ?? SmtpEncryption::Tls->value);
            if ($encryption === SmtpEncryption::None) {
                $encryption = SmtpEncryption::Tls;
            }
            $port = (int) ($input[self::KEY_PORT] ?? 0);
            if ($port < 1 || $port > 65535) {
                $port = $encryption->suggestedPort();
            }
            $fromEmail = $username;
            $fromName = trim((string) ($input[self::KEY_FROM_NAME] ?? self::DEFAULT_FROM_NAME));
            if ($fromName === '') {
                $fromName = self::DEFAULT_FROM_NAME;
            }
            $recipient = trim((string) ($input[self::KEY_RECIPIENT] ?? ''));
            if ($recipient === '') {
                $recipient = $username;
            }
        } else {
            $host = trim((string) ($input[self::KEY_HOST] ?? ''));
            $port = (int) ($input[self::KEY_PORT] ?? 0);
            $username = trim((string) ($input[self::KEY_USERNAME] ?? ''));
            $encryption = SmtpEncryption::tryFromMixed($input[self::KEY_ENCRYPTION] ?? SmtpEncryption::Tls->value);
            $fromEmail = strtolower(trim((string) ($input[self::KEY_FROM_EMAIL] ?? '')));
            $fromName = trim((string) ($input[self::KEY_FROM_NAME] ?? self::DEFAULT_FROM_NAME));
            if ($fromName === '') {
                $fromName = self::DEFAULT_FROM_NAME;
            }
            $recipient = trim((string) ($input[self::KEY_RECIPIENT] ?? ''));
        }

        $passwordInput = (string) ($input['password'] ?? $input['app_password'] ?? '');
        $existingEncrypted = (string) ($this->raw()[self::KEY_PASSWORD_ENCRYPTED] ?? '');

        $errors = $this->validateForm(
            enabled: $enabled,
            provider: $provider,
            host: $host,
            port: $port,
            username: $username,
            fromEmail: $fromEmail,
            recipient: $recipient,
            passwordInput: $passwordInput,
            hasExistingPassword: $existingEncrypted !== '',
        );

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'snapshot' => $this->publicSnapshot()];
        }

        // Never wipe an existing ciphertext when the password field is blank.
        $passwordEncrypted = $existingEncrypted;
        if (trim($passwordInput) !== '') {
            $secret = trim($passwordInput);
            if ($provider === SmtpProviderMode::Gmail) {
                $secret = preg_replace('/\s+/', '', $secret) ?? $secret;
            }
            $passwordEncrypted = Crypt::encryptString($secret);
        }

        $previousStatus = SmtpStatus::tryFromMixed($this->raw()[self::KEY_STATUS] ?? null);
        if (! $enabled) {
            $nextStatus = SmtpStatus::Disabled->value;
        } elseif (in_array($previousStatus, [SmtpStatus::TestSuccessful, SmtpStatus::TestFailed], true)) {
            $nextStatus = $previousStatus->value;
        } else {
            $nextStatus = SmtpStatus::Configured->value;
        }

        $payload = [
            self::KEY_ENABLED => $enabled,
            self::KEY_PROVIDER => $provider->value,
            self::KEY_HOST => $host,
            self::KEY_PORT => $port,
            self::KEY_USERNAME => $username,
            self::KEY_PASSWORD_ENCRYPTED => $passwordEncrypted,
            self::KEY_ENCRYPTION => $encryption->value,
            self::KEY_FROM_EMAIL => $fromEmail,
            self::KEY_FROM_NAME => $fromName,
            self::KEY_RECIPIENT => $recipient,
            self::KEY_STATUS => $nextStatus,
            self::KEY_LAST_TEST_AT => $this->raw()[self::KEY_LAST_TEST_AT] ?? null,
            self::KEY_LAST_TEST_ERROR => $this->raw()[self::KEY_LAST_TEST_ERROR] ?? null,
        ];

        WpOption::set(self::OPTION_KEY, $payload, 'no');
        $this->memo = $payload;
        $this->forgetCache();

        return ['ok' => true, 'errors' => [], 'snapshot' => $this->publicSnapshot()];
    }

    public function markTestResult(bool $success, ?string $error = null): void
    {
        $raw = $this->raw();
        $raw[self::KEY_STATUS] = $success
            ? SmtpStatus::TestSuccessful->value
            : SmtpStatus::TestFailed->value;
        $raw[self::KEY_LAST_TEST_AT] = now()->toIso8601String();
        $raw[self::KEY_LAST_TEST_ERROR] = $success ? null : trim((string) $error);
        WpOption::set(self::OPTION_KEY, $raw, 'no');
        $this->memo = $raw;
        $this->forgetCache();
    }

    public function forgetMemo(): void
    {
        $this->memo = null;
        $this->forgetCache();
    }

    /**
     * @return array<string, mixed>
     */
    public function transportConfig(): array
    {
        $raw = $this->raw();
        $encryption = SmtpEncryption::tryFromMixed($raw[self::KEY_ENCRYPTION] ?? null);

        $port = (int) ($raw[self::KEY_PORT] ?? $encryption->suggestedPort());
        $scheme = $encryption->mailScheme();
        if ($scheme === null && $port === 465) {
            $scheme = 'smtps';
        }

        return [
            'transport' => 'smtp',
            'scheme' => $scheme,
            'host' => (string) ($raw[self::KEY_HOST] ?? ''),
            'port' => $port,
            'username' => (string) ($raw[self::KEY_USERNAME] ?? ''),
            'password' => (string) ($this->decryptedPassword() ?? ''),
            'timeout' => 30,
            'auto_tls' => $encryption->autoTls(),
            'local_domain' => parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST) ?: 'localhost',
        ];
    }

    /**
     * @return array{address: string, name: string}
     */
    public function fromAddress(): array
    {
        $raw = $this->raw();

        return [
            'address' => (string) ($raw[self::KEY_FROM_EMAIL] ?? ''),
            'name' => (string) ($raw[self::KEY_FROM_NAME] ?? self::DEFAULT_FROM_NAME),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function raw(): array
    {
        if (is_array($this->memo)) {
            return $this->memo;
        }

        if (function_exists('cache')) {
            try {
                $cached = cache()->get(self::CACHE_KEY);
                if (is_array($cached)) {
                    return $this->memo = $cached;
                }
            } catch (Throwable) {
            }
        }

        $stored = [];
        try {
            $raw = WpOption::get(self::OPTION_KEY, []);
            if (is_array($raw)) {
                $stored = $raw;
            }
        } catch (Throwable) {
        }

        $this->memo = $stored;
        if (function_exists('cache')) {
            try {
                cache()->forever(self::CACHE_KEY, $stored);
            } catch (Throwable) {
            }
        }

        return $stored;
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

    private function parseBool(mixed $value, bool $default): bool
    {
        if ($value === null) {
            return $default;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }
        if (is_string($value)) {
            $trimmed = strtolower(trim($value));
            if ($trimmed === '') {
                return $default;
            }

            return filter_var($trimmed, FILTER_VALIDATE_BOOLEAN);
        }

        return (bool) $value;
    }

    /**
     * @return list<string>
     */
    private function validateForm(
        bool $enabled,
        SmtpProviderMode $provider,
        string $host,
        int $port,
        string $username,
        string $fromEmail,
        string $recipient,
        string $passwordInput,
        bool $hasExistingPassword,
    ): array {
        if (! $enabled) {
            // Allow saving a pause without wiping existing transport fields.
            return [];
        }

        $errors = [];
        if ($host === '') {
            $errors[] = 'smtp.host_required';
        }
        if ($port < 1 || $port > 65535) {
            $errors[] = 'smtp.port_invalid';
        }
        if ($username === '' || ! filter_var($username, FILTER_VALIDATE_EMAIL)) {
            $errors[] = $provider === SmtpProviderMode::Gmail
                ? 'smtp.gmail_address_invalid'
                : 'smtp.username_invalid';
        }
        if ($fromEmail === '' || ! filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'smtp.from_email_invalid';
        }
        $recipientOk = false;
        foreach (preg_split('/\s*,\s*/', $recipient) ?: [] as $email) {
            $email = trim((string) $email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $recipientOk = true;
                break;
            }
        }
        if (! $recipientOk) {
            $errors[] = 'smtp.recipient_invalid';
        }
        if (trim($passwordInput) === '' && ! $hasExistingPassword) {
            $errors[] = $provider === SmtpProviderMode::Gmail
                ? 'smtp.app_password_required'
                : 'smtp.password_required';
        }
        if ($provider === SmtpProviderMode::Gmail && trim($passwordInput) !== '') {
            $normalized = preg_replace('/\s+/', '', trim($passwordInput)) ?? '';
            if (strlen($normalized) !== 16) {
                $errors[] = 'smtp.app_password_length';
            }
        }

        return $errors;
    }
}
