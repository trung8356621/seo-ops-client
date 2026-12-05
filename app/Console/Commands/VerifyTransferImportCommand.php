<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ClientTransfer\Support\TransferSecretPolicy;
use App\Support\LabSafety\LabMode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use ZipArchive;

/**
 * Read-only verification of a finished ClientTransfer import (Checkpoint F).
 * Compares package manifest counts with the run's refmap, then checks target
 * integrity: orphans, publish safety, credentials, media binaries.
 * Failures are split: rows the package itself made impossible (dependency absent from the
 * package, business-rule conflict, cascade from such a root) are review items; anything else,
 * including a rejection naming a ref the package does contain, fails verification.
 * Prints counts only (never record contents or secret values). Lab only.
 */
final class VerifyTransferImportCommand extends Command
{
    private const IN_FLIGHT = ['queued_for_delivery', 'processing', 'retrying'];

    protected $signature = 'seo-ops:transfer-verify {run_id : Import run id} {package : Path of the imported package ZIP} {--json= : Write the report to this file}';

    protected $description = 'Verify a ClientTransfer import against its package (read-only, lab only)';

    /** @var list<array{check: string, value: int|string, ok: bool}> */
    private array $checks = [];

    /** @var array<string, true> every record ref present in the package */
    private array $packageRefs = [];

    /** @var array<string, true>|null refs this run rejected (failed or blocked) */
    private ?array $rejectedRefs = null;

    /** Rejections that can be caused by the package data itself. */
    private const DATA_REJECTIONS = ['MISSING_DEP', 'CONFLICT', 'VALIDATION', 'BLOCKED_BY_PARENT'];

    public function handle(): int
    {
        if (! LabMode::isActive()) {
            $this->error('Refused: transfer verification runs only in lab mode.');

            return self::FAILURE;
        }
        $runId = (string) $this->argument('run_id');
        $refmapPath = storage_path("app/client-transfer/refmap_{$runId}.sqlite");
        if (preg_match('/^[A-Za-z0-9_-]+$/', $runId) !== 1 || ! is_file($refmapPath)) {
            $this->error('Refmap for this run not found.');

            return self::FAILURE;
        }
        $manifest = $this->readManifest((string) $this->argument('package'));
        $refmap = new PDO('sqlite:'.$refmapPath, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        $unaccounted = $this->unaccountedRecords((string) $this->argument('package'), $manifest, $refmap, $runId);
        $rows = [];
        foreach ((array) ($manifest['datasets'] ?? []) as $dataset => $info) {
            $expected = (int) ($info['count'] ?? 0);
            $imported = $this->scalar($refmap, 'SELECT count(*) FROM imported_records WHERE dataset_key = ?', [$dataset]);
            $failed = $this->scalar($refmap, "SELECT count(DISTINCT record_ref) FROM transfer_logs WHERE run_id = ? AND dataset = ? AND status IN ('failed','blocked_by_parent')", [$runId, $dataset]);
            $skipped = $this->scalar($refmap, "SELECT count(DISTINCT record_ref) FROM transfer_logs WHERE run_id = ? AND dataset = ? AND status = 'skipped'", [$runId, $dataset]);
            $warnings = $this->scalar($refmap, "SELECT count(*) FROM transfer_logs WHERE run_id = ? AND dataset = ? AND status = 'warning'", [$runId, $dataset]);
            [$missing, $noRef] = $unaccounted[$dataset] ?? [0, 0];
            $rows[] = [$dataset, $expected, $imported, $skipped, $failed, $warnings, $missing, $noRef];
            [$importerErrors, $dataRejected] = $this->classifyFailures($refmap, $runId, (string) $dataset);
            $this->check("importer/database errors: {$dataset}", $importerErrors, null);
            if ($dataRejected > 0) {
                $this->check("rejected by package data (review): {$dataset}", $dataRejected, true);
            }
            $this->check("records neither mapped nor logged: {$dataset}", $missing, null);
        }
        $this->table(['dataset', 'manifest', 'imported_records', 'skipped', 'failed', 'warnings', 'unaccounted', 'no_ref'], $rows);

        $seo = DB::connection('omi_seo_ai');
        foreach (['omi_seo_ai', (string) config('database.core_connection', 'mysql')] as $conn) {
            $present = \Illuminate\Support\Facades\Schema::connection($conn)->hasTable('client_transfer_ledger');
            $this->check("exactly-once ledger table missing on {$conn}", $present ? 0 : 1, null);
        }
        $this->check('article_meta rows without article', (int) $seo->scalar('SELECT count(*) FROM article_meta am LEFT JOIN articles a ON a.id = am.article_id WHERE a.id IS NULL'), null);
        $this->check('articles with dangling parent_id', (int) $seo->scalar('SELECT count(*) FROM articles c LEFT JOIN articles p ON p.id = c.parent_id WHERE c.parent_id IS NOT NULL AND c.parent_id > 0 AND p.id IS NULL'), null);
        $inFlight = "'".implode("','", self::IN_FLIGHT)."'";
        $this->check('tasks left in in-flight publish states', (int) $seo->scalar("SELECT count(*) FROM seo_project_tasks WHERE publish_queue_status IN ({$inFlight})"), null);
        $this->check('waiting tasks already due', (int) $seo->scalar("SELECT count(*) FROM seo_project_tasks WHERE publish_queue_status = 'waiting' AND scheduled_publish_at IS NOT NULL AND scheduled_publish_at <= ?", [now()]), null);
        $keys = TransferSecretPolicy::SITE_SECRET_META_KEYS;
        $this->check('sites holding bridge credentials', (int) DB::connection('mysql')->table('site_meta')->whereIn('meta_key', $keys)->whereNotNull('meta_value')->where('meta_value', '<>', '')->count(), null);

        $disk = Storage::disk('public');
        $knownMissing = $this->packageMissingMediaPaths((string) $this->argument('package'));
        $lost = $sourceGap = 0;
        $seo->table('seo_media')->select(['id', 'path'])->orderBy('id')->chunkById(1000, function ($chunk) use ($disk, $knownMissing, &$lost, &$sourceGap): void {
            foreach ($chunk as $media) {
                $path = (string) ($media->path ?? '');
                if ($path !== '' && ! $disk->exists($path)) {
                    isset($knownMissing[$path]) ? $sourceGap++ : $lost++;
                }
            }
        });
        $this->check('media files lost during import', $lost, null);
        $this->check('media files already missing in package (review)', $sourceGap, true);

        $missingRefs = $this->scalar($refmap, "SELECT count(*) FROM transfer_logs WHERE run_id = ? AND error_type = 'MISSING_REF'", [$runId]);
        $this->check('MISSING_REF log entries (review)', $missingRefs, true);
        [$unexplained, $unnamed] = $this->unexplainedMissingRefs($refmap, $runId);
        $this->check('MISSING_REF although the package carries every named ref', $unexplained, null);
        $this->check('MISSING_REF naming no ref, not cross-checkable (review)', $unnamed, true);

        $this->table(['check', 'value', 'ok'], array_map(static fn ($c) => [$c['check'], $c['value'], $c['ok'] ? 'yes' : 'NO'], $this->checks));
        $failedChecks = count(array_filter($this->checks, static fn ($c) => ! $c['ok']));
        if ($json = $this->option('json')) {
            file_put_contents((string) $json, json_encode(['run_id' => $runId, 'datasets' => $rows, 'checks' => $this->checks, 'failed_checks' => $failedChecks], JSON_PRETTY_PRINT));
        }
        $failedChecks === 0 ? $this->info('VERIFY PASS') : $this->error("VERIFY FAIL ({$failedChecks} checks)");

        return $failedChecks === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Every package record must end up mapped in the refmap (target_id > 0) or logged
     * for this run (skipped / warning / failed). Records without a ref are only counted.
     *
     * @param  array<string, mixed>  $manifest
     * @return array<string, array{0: int, 1: int}>
     */
    private function unaccountedRecords(string $package, array $manifest, PDO $refmap, string $runId): array
    {
        $mapped = $refmap->prepare('SELECT 1 FROM references_map WHERE source_ref = ? AND target_id > 0');
        $logged = $refmap->prepare('SELECT 1 FROM transfer_logs WHERE run_id = ? AND record_ref = ? LIMIT 1');
        $zip = new ZipArchive;
        $zip->open($package, ZipArchive::RDONLY);
        $out = [];
        foreach ((array) ($manifest['datasets'] ?? []) as $dataset => $info) {
            $missing = $noRef = 0;
            foreach ((array) ($info['parts'] ?? []) as $part) {
                $stream = $zip->getStream((string) ($part['file'] ?? ''));
                if ($stream === false) {
                    throw new \RuntimeException("Package part missing: {$part['file']}");
                }
                while (($line = fgets($stream)) !== false) {
                    if (trim($line) === '') {
                        continue;
                    }
                    $ref = (string) (json_decode($line, true)['ref'] ?? '');
                    if ($ref === '') {
                        $noRef++;

                        continue;
                    }
                    $this->packageRefs[$ref] = true;
                    $mapped->execute([$ref]);
                    $isMapped = $mapped->fetchColumn() !== false;
                    $mapped->closeCursor();
                    if ($isMapped) {
                        continue;
                    }
                    $logged->execute([$runId, $ref]);
                    if ($logged->fetchColumn() === false) {
                        $missing++;
                    }
                    $logged->closeCursor();
                }
                fclose($stream);
            }
            $out[(string) $dataset] = [$missing, $noRef];
        }
        $zip->close();

        return $out;
    }

    /**
     * @return array{0: int, 1: int} [importer errors, rows rejected because of the package data]
     */
    private function classifyFailures(PDO $refmap, string $runId, string $dataset): array
    {
        $stmt = $refmap->prepare("SELECT record_ref, error_type, message FROM transfer_logs WHERE run_id = ? AND dataset = ? AND status IN ('failed','blocked_by_parent')");
        $stmt->execute([$runId, $dataset]);
        $errors = $data = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $type = (string) $row['error_type'];
            // A missing dependency or cascade counts as a package gap only when a ref it names is
            // absent from the package or was itself rejected.
            $isData = in_array($type, self::DATA_REJECTIONS, true)
                && (! in_array($type, ['MISSING_DEP', 'BLOCKED_BY_PARENT'], true) || $this->explainedByPackage($refmap, $runId, (string) $row['message']) === true);
            $isData ? $data[(string) $row['record_ref']] = true : $errors[(string) $row['record_ref']] = true;
        }

        return [count($errors), count(array_diff_key($data, $errors))];
    }

    /**
     * @return array{0: int, 1: int} [MISSING_REF entries every named ref of which the package carries, entries naming no ref]
     */
    private function unexplainedMissingRefs(PDO $refmap, string $runId): array
    {
        $stmt = $refmap->prepare("SELECT message FROM transfer_logs WHERE run_id = ? AND error_type = 'MISSING_REF'");
        $stmt->execute([$runId]);
        $unexplained = $unnamed = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $message) {
            $explained = $this->explainedByPackage($refmap, $runId, (string) $message);
            $explained === null ? $unnamed++ : ($explained ? null : $unexplained++);
        }

        return [$unexplained, $unnamed];
    }

    /** true: a named ref is absent from the package or rejected; false: all named refs were importable; null: names none. */
    private function explainedByPackage(PDO $refmap, string $runId, string $message): ?bool
    {
        if ($this->rejectedRefs === null) {
            $stmt = $refmap->prepare("SELECT record_ref FROM transfer_logs WHERE run_id = ? AND status IN ('failed','blocked_by_parent')");
            $stmt->execute([$runId]);
            $this->rejectedRefs = array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);
        }
        preg_match_all('/\[([a-z_]+:\d+)\]/', $message, $m);
        if ($m[1] === []) {
            return null;
        }
        foreach ($m[1] as $ref) {
            if (! isset($this->packageRefs[$ref]) || isset($this->rejectedRefs[$ref])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, true> media paths the exporter already reported as MEDIA_FILE_MISSING
     */
    private function packageMissingMediaPaths(string $package): array
    {
        $zip = new ZipArchive;
        $zip->open($package, ZipArchive::RDONLY);
        $raw = $zip->getFromName('media/warnings.ndjson');
        $zip->close();
        $paths = [];
        foreach (preg_split('/\R/', (string) $raw) ?: [] as $line) {
            $row = json_decode($line, true);
            if (is_array($row) && ($row['code'] ?? '') === 'MEDIA_FILE_MISSING' && ! empty($row['path'])) {
                $paths[(string) $row['path']] = true;
            }
        }

        return $paths;
    }

    private function check(string $name, int $value, ?bool $ok): void
    {
        $this->checks[] = ['check' => $name, 'value' => $value, 'ok' => $ok ?? $value === 0];
    }

    /**
     * @param  list<mixed>  $bindings
     */
    private function scalar(PDO $pdo, string $sql, array $bindings): int
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($bindings);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<string, mixed>
     */
    private function readManifest(string $package): array
    {
        $zip = new ZipArchive;
        if (! is_file($package) || $zip->open($package, ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('Package not readable.');
        }
        $raw = $zip->getFromName('manifest.json');
        $zip->close();

        return json_decode((string) $raw, true, flags: JSON_THROW_ON_ERROR);
    }
}
