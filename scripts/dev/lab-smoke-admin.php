<?php

declare(strict_types=1);

/**
 * Lab-only: create or refresh the smoke-test accounts in the Docker lab:
 *  - `lab-smoke@seo-ops.lab`: owner of its own (empty) account, for the admin panel;
 *  - `lab-smoke-manager@seo-ops.lab`: staff with the SEO `manager` role under the imported account
 *    owner that owns the most sites (sites are scoped to the account owner), for the site-scoped SEO panel.
 * The password comes from env LAB_SMOKE_ADMIN_PASSWORD (kept in the gitignored docker/lab/env/lab.env)
 * and is never printed. Imported users are not touched.
 *
 * Usage (lab app container): LAB_SMOKE_ADMIN_PASSWORD=... php scripts/dev/lab-smoke-admin.php
 */

use App\Core\Permissions\SeoRoleAssignment;
use App\Models\User;
use App\Support\LabSafety\LabMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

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
$password = (string) getenv('LAB_SMOKE_ADMIN_PASSWORD');
if (strlen($password) < 16) {
    fwrite(STDERR, "LAB_SMOKE_ADMIN_PASSWORD missing or shorter than 16 characters.\n");
    exit(2);
}

$user = User::query()->firstOrNew(['email' => 'lab-smoke@seo-ops.lab']);
$user->forceFill([
    'name' => 'Lab Smoke Owner',
    'role' => 'owner',
    'status' => 'normal',
    'is_system' => false,
    'email_verified_at' => now(),
    'password' => Hash::make($password),
])->save();
echo "lab smoke owner ready (id {$user->id})
";

$accountOwnerId = (int) DB::table('sites')
    ->join('users', 'users.id', '=', 'sites.user_id')
    ->where('users.role', 'owner')->where('users.is_system', false)
    ->groupBy('sites.user_id')->orderByRaw('count(*) desc')->value('sites.user_id');
if ($accountOwnerId <= 0) {
    echo "no imported account owner with sites: manager account skipped
";
    exit(0);
}
$manager = User::query()->firstOrNew(['email' => 'lab-smoke-manager@seo-ops.lab']);
$manager->forceFill([
    'name' => 'Lab Smoke Manager',
    'role' => 'staff',
    'parent_id' => $accountOwnerId,
    'status' => 'normal',
    'is_system' => false,
    'email_verified_at' => now(),
    'password' => Hash::make($password),
])->save();
app(SeoRoleAssignment::class)->assign($manager, 'manager');
echo "lab smoke manager ready (id {$manager->id}, account owner {$accountOwnerId})
";
