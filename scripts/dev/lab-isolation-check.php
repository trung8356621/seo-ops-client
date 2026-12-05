<?php

declare(strict_types=1);

/**
 * Lab-only, read-only isolation check before exposing the Docker lab (e.g. through a tunnel).
 * Prints PASS/FAIL lines; never prints credentials, URL paths or tokens.
 *
 * Usage (lab app container): php scripts/dev/lab-isolation-check.php
 */

use App\Support\LabSafety\ExternalEgressBlockedException;
use App\Support\LabSafety\LabMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Root-owned cache/log files break php-fpm (www-data) with HTTP 500: run as the web user.
if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    fwrite(STDERR, "Refused: run as www-data (docker exec -u www-data ...), not root.
");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$fail = 0;
$check = static function (string $name, bool $ok, string $detail = '') use (&$fail): void {
    $fail += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ').$name.($detail !== '' ? " ({$detail})" : '')."\n";
};

$reasons = LabMode::reasons();
$check('lab mode active', LabMode::isActive(), implode(', ', array_map(static fn (string $r): string => explode(':', $r)[0], $reasons)));

// Every configured DB connection must point at the lab postgres service and *_lab_* databases.
foreach (['mysql', 'omi_seo_ai', 'omi_seeding', 'omi_social_automation'] as $c) {
    $cfg = config("database.connections.{$c}", []);
    $check("db {$c} is lab postgres", ($cfg['driver'] ?? '') === 'pgsql' && ($cfg['host'] ?? '') === 'postgres' && str_contains((string) ($cfg['database'] ?? ''), '_lab_'), ($cfg['driver'] ?? '?').'@'.($cfg['host'] ?? '?').'/'.($cfg['database'] ?? '?'));
}

// Outbound HTTP to an imported WordPress site host is refused before any connection is made.
$domain = (string) DB::connection('mysql')->table('sites')->whereNotNull('domain')->value('domain');
$siteUrl = $domain === '' ? '' : (str_contains($domain, '://') ? rtrim($domain, '/') : 'https://'.rtrim($domain, '/'));
foreach (array_filter([$siteUrl !== '' ? ['POST', $siteUrl.'/wp-json/wp/v2/posts', 'imported WP site'] : null, ['GET', 'https://api.openai.com/v1/models', 'AI provider']]) as [$method, $url, $label]) {
    try {
        Http::timeout(2)->send($method, $url);
        $check("egress blocked: {$label}", false, 'request was sent');
    } catch (ExternalEgressBlockedException) {
        $check("egress blocked: {$label}", true, $method);
    }
}

$check('queue allowlist = client-transfer', (array) config('seo-ops-lab.allowed_queues') === ['client-transfer'], implode(',', (array) config('seo-ops-lab.allowed_queues')));
$check('mail is log-only', config('mail.default') === 'log', (string) config('mail.default'));

exit($fail === 0 ? 0 : 1);
