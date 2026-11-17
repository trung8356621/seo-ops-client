<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Core\Mail\OperationalNotificationSmtpDelivery;
use App\Core\Mail\SmtpEncryption;
use App\Core\Mail\SmtpProviderMode;
use App\Core\Mail\SmtpSettings;
use App\Core\Mail\SmtpStatus;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

final class EmailSmtpSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $slug = 'settings/email-smtp';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.email-smtp-settings';

    /** @var array<string, mixed> */
    public array $data = [];

    public string $status = SmtpStatus::NotConfigured->value;

    public bool $hasPassword = false;

    public bool $passwordDecryptable = true;

    public ?string $lastTestAt = null;

    public ?string $lastTestError = null;

    public ?string $readinessError = null;

    public static function getNavigationLabel(): string
    {
        return __('smtp.nav');
    }

    public function getTitle(): string
    {
        return __('smtp.page_title');
    }

    public static function canAccess(): bool
    {
        $role = (string) (auth()->user()?->role ?? '');

        return in_array($role, [User::ROLE_OWNER, User::ROLE_ADMIN], true);
    }

    public function mount(SmtpSettings $settings): void
    {
        abort_unless(static::canAccess(), 403);
        $this->hydrateFromSettings($settings);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Toggle::make(SmtpSettings::KEY_ENABLED)
                    ->label(__('smtp.enabled'))
                    ->helperText(__('smtp.enabled_help'))
                    ->default(true)
                    ->live(),
                Forms\Components\Radio::make(SmtpSettings::KEY_PROVIDER)
                    ->label(__('smtp.provider'))
                    ->options([
                        SmtpProviderMode::Gmail->value => __('smtp.provider_gmail'),
                        SmtpProviderMode::Custom->value => __('smtp.provider_custom'),
                    ])
                    ->default(SmtpProviderMode::Gmail->value)
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                        if ($state !== SmtpProviderMode::Gmail->value) {
                            return;
                        }
                        $set(SmtpSettings::KEY_HOST, SmtpSettings::GMAIL_HOST);
                        $set(SmtpSettings::KEY_PORT, SmtpSettings::GMAIL_PORT);
                        $set(SmtpSettings::KEY_ENCRYPTION, SmtpEncryption::Tls->value);
                        $username = trim((string) $get(SmtpSettings::KEY_USERNAME));
                        if ($username !== '') {
                            $set(SmtpSettings::KEY_FROM_EMAIL, $username);
                            if (trim((string) $get(SmtpSettings::KEY_RECIPIENT)) === '') {
                                $set(SmtpSettings::KEY_RECIPIENT, $username);
                            }
                        }
                        if (trim((string) $get(SmtpSettings::KEY_FROM_NAME)) === '') {
                            $set(SmtpSettings::KEY_FROM_NAME, SmtpSettings::DEFAULT_FROM_NAME);
                        }
                    })
                    ->required(),
                Forms\Components\Radio::make('gmail_connection')
                    ->label(__('smtp.gmail_connection'))
                    ->helperText(__('smtp.gmail_connection_help'))
                    ->options([
                        'tls_587' => __('smtp.gmail_connection_tls'),
                        'ssl_465' => __('smtp.gmail_connection_ssl'),
                    ])
                    ->visible(fn (Get $get): bool => $get(SmtpSettings::KEY_PROVIDER) === SmtpProviderMode::Gmail->value)
                    ->live()
                    ->dehydrated(false)
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        if ($state === 'ssl_465') {
                            $set(SmtpSettings::KEY_HOST, SmtpSettings::GMAIL_HOST);
                            $set(SmtpSettings::KEY_ENCRYPTION, SmtpEncryption::Ssl->value);
                            $set(SmtpSettings::KEY_PORT, 465);

                            return;
                        }
                        $set(SmtpSettings::KEY_HOST, SmtpSettings::GMAIL_HOST);
                        $set(SmtpSettings::KEY_ENCRYPTION, SmtpEncryption::Tls->value);
                        $set(SmtpSettings::KEY_PORT, 587);
                    }),
                Forms\Components\TextInput::make(SmtpSettings::KEY_USERNAME)
                    ->label(fn (Get $get): string => $get(SmtpSettings::KEY_PROVIDER) === SmtpProviderMode::Gmail->value
                        ? __('smtp.gmail_address')
                        : __('smtp.username'))
                    ->email()
                    ->required(fn (Get $get): bool => (bool) $get(SmtpSettings::KEY_ENABLED)),
                Forms\Components\TextInput::make('password')
                    ->label(fn (Get $get): string => $get(SmtpSettings::KEY_PROVIDER) === SmtpProviderMode::Gmail->value
                        ? __('smtp.app_password')
                        : __('smtp.password'))
                    ->password()
                    ->revealable()
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText(fn (): string => $this->hasPassword
                        ? __('smtp.password_keep_blank')
                        : __('smtp.password_required_hint')),
                Forms\Components\TextInput::make(SmtpSettings::KEY_RECIPIENT)
                    ->label(__('smtp.recipient'))
                    ->helperText(__('smtp.recipient_help'))
                    ->required(fn (Get $get): bool => (bool) $get(SmtpSettings::KEY_ENABLED)),
                Forms\Components\TextInput::make(SmtpSettings::KEY_FROM_NAME)
                    ->label(__('smtp.from_name'))
                    ->default(SmtpSettings::DEFAULT_FROM_NAME),
                Forms\Components\Section::make(__('smtp.advanced'))
                    ->collapsed(false)
                    ->schema([
                        Forms\Components\TextInput::make(SmtpSettings::KEY_HOST)
                            ->label(__('smtp.host'))
                            // Host stays fixed for Gmail; port/encryption are editable below.
                            ->disabled(fn (Get $get): bool => $get(SmtpSettings::KEY_PROVIDER) === SmtpProviderMode::Gmail->value)
                            ->dehydrated(),
                        Forms\Components\TextInput::make(SmtpSettings::KEY_PORT)
                            ->label(__('smtp.port'))
                            ->numeric()
                            ->helperText(__('smtp.port_hint'))
                            ->disabled(false)
                            ->dehydrated(),
                        Forms\Components\Select::make(SmtpSettings::KEY_ENCRYPTION)
                            ->label(__('smtp.encryption'))
                            ->options([
                                SmtpEncryption::None->value => __('smtp.encryption_none'),
                                SmtpEncryption::Tls->value => __('smtp.encryption_tls'),
                                SmtpEncryption::Ssl->value => __('smtp.encryption_ssl'),
                            ])
                            ->live()
                            ->disabled(false)
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if ($state === SmtpEncryption::Ssl->value) {
                                    $set(SmtpSettings::KEY_PORT, 465);
                                    $set('gmail_connection', 'ssl_465');
                                } elseif ($state === SmtpEncryption::Tls->value) {
                                    $set(SmtpSettings::KEY_PORT, 587);
                                    $set('gmail_connection', 'tls_587');
                                }
                            })
                            ->helperText(__('smtp.encryption_port_hint'))
                            ->dehydrated(),
                        Forms\Components\TextInput::make(SmtpSettings::KEY_FROM_EMAIL)
                            ->label(__('smtp.from_email'))
                            ->email()
                            ->disabled(fn (Get $get): bool => $get(SmtpSettings::KEY_PROVIDER) === SmtpProviderMode::Gmail->value)
                            ->dehydrated(),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(SmtpSettings $settings): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        $result = $settings->save($state);

        if (! $result['ok']) {
            Notification::make()
                ->title(__('smtp.save_failed'))
                ->body(implode("\n", array_map(
                    static fn (string $key): string => (string) __($key),
                    $result['errors'],
                )))
                ->danger()
                ->send();

            return;
        }

        $this->hydrateFromSettings($settings);

        Notification::make()
            ->title(__('smtp.saved_title'))
            ->success()
            ->send();
    }

    public function sendTestEmail(
        SmtpSettings $settings,
        OperationalNotificationSmtpDelivery $delivery,
    ): void {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        // If transport is already complete but delivery was left disabled (common after first save),
        // prefer enabling when the operator explicitly requests a test — form toggle still wins if present.
        if (! array_key_exists(SmtpSettings::KEY_ENABLED, $state)) {
            $state[SmtpSettings::KEY_ENABLED] = true;
        }

        $save = $settings->save($state);
        if (! $save['ok']) {
            Notification::make()
                ->title(__('smtp.save_failed'))
                ->body(implode("\n", array_map(
                    static fn (string $key): string => (string) __($key),
                    $save['errors'],
                )))
                ->danger()
                ->send();

            return;
        }

        $result = $delivery->sendTestEmail();
        $this->hydrateFromSettings($settings);

        if (! $result['ok']) {
            Notification::make()
                ->title(__('smtp.test_failed'))
                ->body((string) ($result['error'] ?? __('smtp.test_failed')))
                ->danger()
                ->send();

            return;
        }

        $backlog = $delivery->processBacklog(50);
        $recipients = implode(', ', $result['recipients'] ?? []);
        $via = (string) ($result['via'] ?? '');

        Notification::make()
            ->title(__('smtp.test_success'))
            ->body(__('smtp.test_success_body', [
                'sent' => $backlog['sent'],
                'failed' => $backlog['failed'],
                'recipients' => $recipients,
                'via' => $via,
            ]))
            ->success()
            ->send();
    }

    private function hydrateFromSettings(SmtpSettings $settings): void
    {
        $snap = $settings->publicSnapshot();
        $this->status = (string) $snap[SmtpSettings::KEY_STATUS];
        $this->hasPassword = (bool) $snap['has_password'];
        $this->passwordDecryptable = (bool) ($snap['password_decryptable'] ?? true);
        $this->lastTestAt = $snap[SmtpSettings::KEY_LAST_TEST_AT] ?? null;
        $this->lastTestError = $snap[SmtpSettings::KEY_LAST_TEST_ERROR] ?? null;
        $readiness = $snap['readiness_error'] ?? null;
        $this->readinessError = is_string($readiness) && $readiness !== ''
            ? (string) __($readiness)
            : null;

        $encryption = (string) $snap[SmtpSettings::KEY_ENCRYPTION];
        $port = (int) ($snap[SmtpSettings::KEY_PORT] ?: SmtpSettings::GMAIL_PORT);
        $gmailConnection = ($encryption === SmtpEncryption::Ssl->value || $port === 465)
            ? 'ssl_465'
            : 'tls_587';

        $this->form->fill([
            SmtpSettings::KEY_ENABLED => $snap[SmtpSettings::KEY_ENABLED],
            SmtpSettings::KEY_PROVIDER => $snap[SmtpSettings::KEY_PROVIDER],
            'gmail_connection' => $gmailConnection,
            SmtpSettings::KEY_USERNAME => $snap[SmtpSettings::KEY_USERNAME],
            SmtpSettings::KEY_HOST => $snap[SmtpSettings::KEY_HOST] !== ''
                ? $snap[SmtpSettings::KEY_HOST]
                : SmtpSettings::GMAIL_HOST,
            SmtpSettings::KEY_PORT => $port,
            SmtpSettings::KEY_ENCRYPTION => $encryption,
            SmtpSettings::KEY_FROM_EMAIL => $snap[SmtpSettings::KEY_FROM_EMAIL],
            SmtpSettings::KEY_FROM_NAME => $snap[SmtpSettings::KEY_FROM_NAME],
            SmtpSettings::KEY_RECIPIENT => $snap[SmtpSettings::KEY_RECIPIENT],
            'password' => '',
        ]);
    }
}
