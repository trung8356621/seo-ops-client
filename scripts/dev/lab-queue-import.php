<?php

declare(strict_types=1);

/**
 * Lab-only driver that starts a queued ClientTransfer import exactly like the
 * SeoImport admin page (inspect -> readiness checks -> ClientTransferRun -> PrepareSeoImportJob
 * on the client-transfer queue). The lab worker then runs every phase.
 *
 * Usage (inside the lab app container): php scripts/dev/lab-queue-import.php <package.zip>
 * Refuses to run unless the application folder itself is a dedicated lab folder.
 */

use App\Jobs\ClientTransfer\PrepareSeoImportJob;
use App\Models\ClientTransferRun;
use App\Services\ClientTransfer\ClientTransferImporter;
use App\Support\LabSafety\LabMode;
use Illuminate\Support\Str;

// Root-owned cache/log files break php-fpm (www-data) with HTTP 500: run as the web user.
if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    fwrite(STDERR, "Refused: run as www-data (docker exec -u www-data ...), not root.
");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$package = (string) ($argv[1] ?? '');
if (! array_filter(LabMode::reasons(), static fn (string $r): bool => str_starts_with($r, 'lab_folder:'))) {
    fwrite(STDERR, "Refused: not running from a dedicated SEO-OPS lab folder.\n");
    exit(2);
}
if ($package === '' || ! is_file($package)) {
    fwrite(STDERR, "Package not found.\n");
    exit(2);
}

$inspection = (new ClientTransferImporter)->inspect($package);
$summary = [
    'connection_ready' => $inspection['connection_ready'],
    'schema_ready' => $inspection['schema_ready'],
    'schema_errors' => $inspection['schema_errors'],
    'target_empty' => $inspection['target_empty'],
    'non_empty_tables' => $inspection['non_empty_tables'],
    'datasets' => count($inspection['manifest']->datasets),
    'records' => array_sum(array_map(static fn ($d) => $d->count, $inspection['manifest']->datasets)),
];
echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
if (! $inspection['connection_ready'] || ! $inspection['schema_ready'] || ! $inspection['target_empty']) {
    fwrite(STDERR, "Target not ready; import not started.\n");
    exit(1);
}

$runId = Str::random(12);
ClientTransferRun::query()->create([
    'run_id' => $runId,
    'type' => 'import',
    'status' => 'pending',
    'phase' => 'queued',
    'started_at' => now(),
    'metadata' => ['uploaded_file' => $package, 'mode' => 'full', 'is_retry' => false, 'original_import_run_id' => null],
]);
PrepareSeoImportJob::dispatch($runId, $package)->onQueue('client-transfer');
echo "QUEUED run_id={$runId}\n";
