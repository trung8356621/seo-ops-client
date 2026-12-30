<?php

namespace App\Providers;

use App\Api\Access\TemporaryServiceAccessContext;
use App\Api\ExternalAgent\ExternalAgentContext;
use App\Api\ExternalAgent\Middleware\AuthenticateExternalAgent;
use App\Api\Middleware\AuthenticateServiceApi;
use App\Api\Middleware\ResolveTemporaryServiceAccess;
use App\Api\Services\ServiceApiContext;
use App\Core\Mail\SmtpMailerConfigurer;
use App\Http\Responses\Auth\CanonicalLogoutResponse;
use App\Support\ImageDriverResolver;
use BezhanSalleh\FilamentLanguageSwitch\LanguageSwitch;
use Filament\Http\Responses\Auth\Contracts\LogoutResponse as FilamentLogoutResponse;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Intervention\Image\ImageManager;
use Intervention\Image\Laravel\Facades\Image as InterventionImage;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    /** @var array<string, true> */
    private array $registeredAddonProviders = [];

    public function register(): void
    {
        // Before any DB connection resolves — memoize Schema::hasTable/hasColumn per request.
        \App\Core\Database\RequestScopedSchemaBuilder::register();

        $this->app->singleton(
            \Omnichannel\Addons\SearchFoundation\Contracts\IndustryMatchRuleProvider::class,
            \App\IndustryContext\ActiveIndustryMatchRuleProvider::class,
        );
        $this->app->singleton(
            \Omnichannel\Addons\SearchFoundation\Contracts\IndustryContextKeyResolver::class,
            \App\IndustryContext\SiteIndustryContextKeyResolver::class,
        );
        // InstallationMachineCredentialProvider is bound by H1LicenseServiceProvider
        // (H1-backed; returns null until enrolled — replaces Blocked provider).
        $this->app->singleton(
            \Omnichannel\Addons\Seo\Services\ConfigurationSync\SeoEntitlementProbe::class,
            \App\Services\ConfigurationSync\LocalSeoEntitlementProbe::class,
        );
        $this->app->singleton(
            \Omnichannel\Addons\Seo\Services\ConfigurationSync\ConfigHttpSender::class,
            \Omnichannel\Addons\Seo\Services\ConfigurationSync\LaravelConfigHttpSender::class,
        );
        $this->app->singleton(\App\Core\Mail\SmtpSettings::class);
        $this->registerInterventionImageManager();
        $this->app->bind(FilamentLogoutResponse::class, CanonicalLogoutResponse::class);
        // TextColumn::make() resolves through the container: every ->searchable() text column
        // gets MySQL-unicode_ci-equivalent (accent-insensitive) search on PostgreSQL too.
        $this->app->bind(
            \Filament\Tables\Columns\TextColumn::class,
            \App\Filament\Tables\Columns\AccentInsensitiveTextColumn::class,
        );

        // Panel providers need early registration (Filament). Discover from filesystem
        // manifests marked register_early — Core never hard-codes business addon classes.
        $this->registerEarlyAddonProviders();

        // Active addons are stored in the database, so resolve them only after
        // Eloquent has received its connection resolver from the database provider.
        $this->app->booted(fn () => $this->registerActiveAddonProviders());
    }

    private function registerInterventionImageManager(): void
    {
        $this->app->singleton(InterventionImage::BINDING, function (): ImageManager {
            return new ImageManager(
                driver: ImageDriverResolver::interventionDriverClass(),
                autoOrientation: (bool) config('image.options.autoOrientation', true),
                decodeAnimation: (bool) config('image.options.decodeAnimation', true),
                backgroundColor: (string) config('image.options.backgroundColor', 'ffffff'),
                strip: (bool) config('image.options.strip', false),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->ensureSafeSessionDriverDuringInstallation();
        $this->enforceCanonicalHttpsUrlGeneration();

        $this->registerFallbackTestCommand();

        // HTTP/PHP-FPM → web_app only. Cron/queue giữ LOG_CHANNEL (laravel.log).
        // Phải set TRƯỚC mọi logger()/Log:: — tránh Permission denied trên laravel.log root-owned.
        // Skip when channel missing (stale config:cache) — else LogManager EMERGENCY spam.
        if (! $this->app->runningInConsole() && is_array(config('logging.channels.web_app'))) {
            config(['logging.default' => 'web_app']);
        }

        $this->logImageDriverSelection();

        // Nếu đang ở môi trường local, tắt kiểm tra SSL cho mọi request outbound
        if (app()->environment('local')) {
            Http::globalOptions([
                'verify' => false,
            ]);
        }

        ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
            return config('app.frontend_url')."/password-reset/$token?email={$notifiable->getEmailForPasswordReset()}";
        });

        // Cấu hình language switch BezhanSalleh
        LanguageSwitch::configureUsing(function (LanguageSwitch $switch) {
            $switch
                ->locales(['vi', 'en']) // Danh sách ngôn ngữ hỗ trợ
                ->labels([
                    'vi' => 'Tiếng Việt',
                    'en' => 'English',
                ]);
        });

        $this->registerServiceApiRateLimiter();
        $this->registerTemporaryAccessRateLimiter();
        $this->registerPasswordResetSmtpMailer();
    }

    private function registerPasswordResetSmtpMailer(): void
    {
        $previousDefaultMailer = null;

        Event::listen(NotificationSending::class, function (NotificationSending $event) use (&$previousDefaultMailer): void {
            if ($event->channel !== 'mail' || ! ($event->notification instanceof ResetPassword)) {
                return;
            }

            if (app(SmtpMailerConfigurer::class)->apply()) {
                $previousDefaultMailer = Config::get('mail.default');
                Config::set('mail.default', SmtpMailerConfigurer::MAILER);
            }
        });

        Event::listen(NotificationSent::class, function (NotificationSent $event) use (&$previousDefaultMailer): void {
            if ($event->channel !== 'mail' || ! ($event->notification instanceof ResetPassword)) {
                return;
            }

            if ($previousDefaultMailer !== null) {
                Config::set('mail.default', $previousDefaultMailer);
                $previousDefaultMailer = null;
            }
        });
    }

    private function registerServiceApiRateLimiter(): void
    {
        RateLimiter::for('service-api', function (Request $request) {
            $context = $request->attributes->get(AuthenticateServiceApi::REQUEST_CONTEXT_KEY);
            if ($context instanceof ServiceApiContext) {
                return Limit::perMinute(120)->by('svc-api:'.$context->credentialId());
            }

            // Native Desktop Manager: the Owner's own tool, already authenticated and role-checked. One screen reads six
            // websites at once, so 60 a minute refused normal work; this only stops a runaway loop.
            $agent = $request->attributes->get(AuthenticateExternalAgent::REQUEST_CONTEXT_KEY);
            if ($agent instanceof ExternalAgentContext && $agent->isDesktopManager()) {
                return Limit::perMinute(1200)->by('desktop-manager:'.$agent->connectionId());
            }

            $prefix = substr((string) $request->bearerToken(), 0, 17);

            return Limit::perMinute(60)->by('svc-api-ip:'.$request->ip().':'.$prefix);
        });
    }

    private function registerTemporaryAccessRateLimiter(): void
    {
        RateLimiter::for('temporary-access', function (Request $request) {
            $context = $request->attributes->get(ResolveTemporaryServiceAccess::REQUEST_CONTEXT_KEY);
            if ($context instanceof TemporaryServiceAccessContext) {
                return Limit::perMinute(60)->by('tmp-access:'.$context->lookupId);
            }

            $token = (string) $request->route('token', '');
            $lookup = preg_match('/^access_tmp_([a-f0-9]{8})_/i', $token, $m) === 1
                ? strtolower($m[1])
                : 'unknown';

            return Limit::perMinute(30)->by('tmp-access-ip:'.$request->ip().':'.$lookup);
        });
    }

    private function logImageDriverSelection(): void
    {
        if (! ImageDriverResolver::hasAnyDriver()) {
            \App\Support\RuntimeLogger::warning(
                'Không có extension imagick/gd — xử lý ảnh sẽ thất bại khi resize/upload.',
            );

            return;
        }

        $requested = env('IMAGE_DRIVER');
        if (
            is_string($requested)
            && strtolower(trim($requested)) === ImageDriverResolver::DRIVER_IMAGICK
            && ! ImageDriverResolver::supportsImagick()
            && ImageDriverResolver::supportsGd()
        ) {
            \App\Support\RuntimeLogger::info(
                'IMAGE_DRIVER=imagick nhưng host không có imagick — tự fallback sang GD.',
            );
        }
    }

    private function registerFallbackTestCommand(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            \Omnichannel\Addons\ContentProjects\Console\RepairLegacyContentProjectGenerationCommand::class,
        ]);

        // Collision owns `php artisan test` when require-dev is installed.
        if (class_exists(\NunoMaduro\Collision\Adapters\Laravel\Commands\TestCommand::class)) {
            return;
        }

        $this->commands([
            \App\Console\Commands\FallbackPhpUnitCommand::class,
        ]);
    }

    private function registerEarlyAddonProviders(): void
    {
        try {
            /** @var \App\Core\Addon\AddonDiscovery $discovery */
            $discovery = $this->app->make(\App\Core\Addon\AddonDiscovery::class);
            /** @var \App\Core\Addon\AddonRegistry $registry */
            $registry = $this->app->make(\App\Core\Addon\AddonRegistry::class);

            $roots = config('addons.discovery_roots', ['app/Addons', 'addons']);
            $skip = config('addons.skip_slugs', []);
            $manifests = $discovery->discover($roots, $skip);
            $registry->replaceAll($manifests);
            /** @var \App\Core\Addon\AddonReadinessValidator $readinessValidator */
            $readinessValidator = $this->app->make(\App\Core\Addon\AddonReadinessValidator::class);

            foreach ($manifests as $manifest) {
                if (! $manifest->registerEarly) {
                    continue;
                }

                $readiness = $readinessValidator->validateManifest($manifest);
                if (! $readiness->isReady()) {
                    \App\Support\RuntimeLogger::report(
                        new \RuntimeException("Fail-isolation: skipped early provider registration for [{$manifest->slug}]: {$readiness->diagnostic()}")
                    );
                    continue;
                }

                // Early = Filament panels / route providers only. Main business provider stays DB-gated.
                if ($manifest->panelProvider !== null) {
                    $this->registerAddonProviderClass($manifest->panelProvider);
                }
                foreach ($manifest->extraProviders as $providerClass) {
                    $this->registerAddonProviderClass($providerClass);
                }
            }
        } catch (\Throwable $e) {
            \App\Support\RuntimeLogger::report($e);
        }
    }

    private function registerActiveAddonProviders(): void
    {
        try {
            if (! Schema::hasTable('services')) {
                return;
            }

            // Catalog rows register addon providers. Commercial use is gated by H1
            // (ServiceEntitlementGate), not legacy services.is_active.
            // PHPUnit swaps DB connections after provider boot — never read host MySQL here.
            if ($this->app->environment('testing')) {
                return;
            }

            $catalogServices = \App\Models\Service::query()->get();
            /** @var \App\Core\Addon\AddonRegistry $registry */
            $registry = $this->app->make(\App\Core\Addon\AddonRegistry::class);
            /** @var \App\Core\Addon\AddonReadinessValidator $readinessValidator */
            $readinessValidator = $this->app->make(\App\Core\Addon\AddonReadinessValidator::class);

            foreach ($catalogServices as $service) {
                $slug = (string) $service->slug;
                if (in_array($slug, config('addons.skip_slugs', []), true)) {
                    continue;
                }

                $manifest = $registry->get($slug);
                if ($manifest !== null) {
                    $readiness = $readinessValidator->validateManifest($manifest);
                    if (! $readiness->isReady()) {
                        \App\Support\RuntimeLogger::report(
                            new \RuntimeException("Fail-isolation: skipped active provider registration for [{$slug}]: {$readiness->diagnostic()}")
                        );
                        continue;
                    }

                    foreach ($manifest->allProviderClasses() as $providerClass) {
                        $this->registerAddonProviderClass($providerClass);
                    }
                    $registry->markEnabled($slug);

                    continue;
                }

                // Legacy Service row without filesystem peer manifest.
                if (is_string($service->addon_namespace) && $service->addon_namespace !== '') {
                    $this->registerAddonProviderClass($service->addon_namespace);
                    $registry->markEnabled($slug);
                }
            }
        } catch (\Throwable $e) {
            \App\Support\RuntimeLogger::report($e);
        }
    }

    private function registerAddonProviderClass(string $providerClass): void
    {
        if (isset($this->registeredAddonProviders[$providerClass])) {
            return;
        }

        if (! class_exists($providerClass)) {
            return;
        }

        $this->app->register($providerClass);
        $this->registeredAddonProviders[$providerClass] = true;
    }

    /**
     * Align URL generation + Secure session cookies with canonical HTTPS.
     * Does not weaken Secure cookies: only sets secure=true when unset and HTTPS is forced.
     */
    private function enforceCanonicalHttpsUrlGeneration(): void
    {
        if (! (bool) config('app.force_https')) {
            return;
        }

        URL::forceScheme('https');

        $root = rtrim((string) config('app.url'), '/');
        if ($root !== '') {
            $httpsRoot = (string) preg_replace('#^http://#i', 'https://', $root);
            URL::forceRootUrl($httpsRoot);
            if ($httpsRoot !== $root) {
                config(['app.url' => $httpsRoot]);
            }
        }

        if (config('session.secure') === null) {
            config(['session.secure' => true]);
        }
    }

    private function ensureSafeSessionDriverDuringInstallation(): void
    {
        try {
            $installerLock = storage_path('installer/installed.lock');
            if (is_file($installerLock)) {
                return;
            }

            $stateFile = storage_path('installer/state.json');
            if (is_file($stateFile)) {
                $raw = @file_get_contents($stateFile);
                $decoded = is_string($raw) ? json_decode($raw, true) : null;
                if (is_array($decoded) && ($decoded['status'] ?? '') === 'installed') {
                    return;
                }
            }

            if (config('session.driver') === 'database') {
                $coreConn = (string) config('database.core_connection', config('database.default', 'mysql'));
                if (! Schema::connection($coreConn)->hasTable('sessions')) {
                    config(['session.driver' => 'file']);
                }
            }
        } catch (\Throwable) {
            config(['session.driver' => 'file']);
        }
    }
}
