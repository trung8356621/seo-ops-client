<?php

declare(strict_types=1);

/**
 * Lab-only: the installer's post-migration steps (AppInitializer steps 5, 5b and 6) for a Docker lab
 * whose schema came from the PG baseline + seo-ops:pg-migrate instead of the MySQL setup wizard:
 *  - Service Catalog sync from addon manifests (AddonManager::discover; existing rows keep is_active),
 *  - service database connection handoff from the configured connections (never overwrites rows),
 *  - system background user and core settings defaults.
 * Installer state, licensing (H1) and imported data are not touched. Idempotent.
 *
 * Usage (lab app container): php scripts/dev/lab-app-init.php
 */

use App\Core\Installation\ServiceDatabaseConnectionHandoff;
use App\Core\Settings\CoreSettingsBootstrap;
use App\Core\Settings\SettingsSectionRegistry;
use App\Services\AddonManager;
use App\Services\Users\SeoOpsSystemUser;
use App\Support\LabSafety\LabMode;

// Root-owned cache/log files break php-fpm (www-data) with HTTP 500: run as the web user.
if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    fwrite(STDERR, "Refused: run as www-data (docker exec -u www-data ...), not root.
");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! array_filter(LabMode::reasons(), static fn (string $r): bool => str_starts_with($r, 'lab_folder:'))) {
    fwrite(STDERR, "Refused: not running from a dedicated SEO-OPS lab folder.\n");
    exit(2);
}

echo 'service catalog: '.implode(', ', AddonManager::discover())."\n";

$handoff = app(ServiceDatabaseConnectionHandoff::class)->ensureFromConfiguredConnections();
printf("service db handoff: created=[%s] skipped=[%s] missing=[%s] incomplete=[%s]\n",
    implode(',', $handoff['created']), implode(',', $handoff['skipped']),
    implode(',', $handoff['missing_service']), implode(',', $handoff['incomplete_config']));

SeoOpsSystemUser::ensure();
if (app()->bound(SettingsSectionRegistry::class) && app()->bound(CoreSettingsBootstrap::class)) {
    app(CoreSettingsBootstrap::class)->seed(app(SettingsSectionRegistry::class));
}
echo "system user + core settings defaults ensured\n";
