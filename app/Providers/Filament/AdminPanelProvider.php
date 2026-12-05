<?php

namespace App\Providers\Filament;

use App\Filament\Pages\HelpTopicCreate;
use App\Filament\Pages\HelpTopicEdit;
use App\Filament\Pages\HelpTopicsAdmin;
use App\Http\Middleware\Filament\RedirectStaffFromAdminPanel;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use App\Support\LabSafety\LabMode;
use Filament\Pages\Auth\Register;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->registration(LabMode::allowsSelfRegistration() ? Register::class : null)
            ->passwordReset()
            ->emailVerification()
            ->brandLogo(static fn (): string => asset('images/logo.png'))
            ->brandLogoHeight('2.5rem')
            ->favicon(static fn (): string => asset('favicon.ico'))
            ->colors([
                'primary' => Color::Amber,
            ])
            ->maxContentWidth(MaxWidth::Full)
            ->navigationGroups([
                NavigationGroup::make(__('navigation.management')),
                NavigationGroup::make(__('navigation.system')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                \App\Filament\Pages\Dashboard::class,
                \App\Filament\Pages\QuickSetupWizard::class,
                HelpTopicsAdmin::class,
                HelpTopicEdit::class,
                HelpTopicCreate::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                \App\Filament\Widgets\ServiceQuickShortcutsWidget::class,
            ])
            ->middleware([
                \App\Http\Middleware\EnsureApplicationInstalled::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                RedirectStaffFromAdminPanel::class,
                Authenticate::class,
                \App\Http\Middleware\RedirectFreshUnlicensedToQuickSetup::class,
            ]);

        return $this->discover_addons($panel);
    }

    /**
     * Host Settings shell pages on /admin (SEO settings dual-register).
     * Legacy Agent/Automation Filament pages are intentionally not registered —
     * Agent Workspace is reference-only; Automation admin UI follows that isolation.
     */
    private function discover_addons(Panel $panel): Panel
    {
        $pages = [
            \App\Filament\Pages\Dashboard::class,
            \App\Filament\Pages\QuickSetupWizard::class,
            HelpTopicsAdmin::class,
            HelpTopicEdit::class,
            HelpTopicCreate::class,
            \App\Filament\Pages\SystemPerformanceSettings::class,
            \App\Filament\Pages\EmailSmtpSettings::class,
        ];
        $resources = [];

        foreach ([
            \Omnichannel\Addons\Seo\Filament\Pages\SeoSettingsGeneral::class,
            \Omnichannel\Addons\Seo\Filament\Pages\SeoSettingsWorkflows::class,
            \Omnichannel\Addons\Seo\Filament\Pages\SeoSettingsEditor::class,
            \Omnichannel\Addons\SearchIntelligence\Filament\Pages\SeoSettingsKeywords::class,
            \Omnichannel\Addons\SearchIntelligence\Filament\Pages\KeywordQualitySourceSettings::class,
            \Omnichannel\Addons\Seo\Filament\Pages\SeoSettingsScoring::class,
            \Omnichannel\Addons\Seo\Filament\Pages\SeoSettingsConfigurationTransfer::class,
            \Omnichannel\Addons\AiPrompt\Filament\Pages\SeoSettingsAiCenter::class,
            \Omnichannel\Addons\AgentRuntime\Filament\Pages\SemanticRoutingPage::class,
        ] as $pageClass) {
            if (class_exists($pageClass)) {
                $pages[] = $pageClass;
            }
        }

        $apiConnections = \Omnichannel\Addons\AiPrompt\Filament\Resources\AiConnectionResource::class;
        if (class_exists($apiConnections)) {
            $resources[] = $apiConnections;
        }

        // Dual-register existing Prompt management (same class as SEO panel). Do not clone UI.
        $promptResource = \Omnichannel\Addons\AiPrompt\Filament\Resources\PromptResource::class;
        if (class_exists($promptResource)) {
            $resources[] = $promptResource;
        }

        // Dual-register existing Task/Workflow management (canonical under AiPrompt). Do not clone UI.
        $taskResource = \Omnichannel\Addons\AiPrompt\Filament\Resources\TaskResource::class;
        if (class_exists($taskResource)) {
            $resources[] = $taskResource;
        }

        return $panel
            ->pages($pages)
            ->resources($resources);
    }
}
