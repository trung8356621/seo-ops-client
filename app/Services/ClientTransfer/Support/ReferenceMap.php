<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Support;

use PDO;

final class ReferenceMap
{
    /**
     * F15: a record is retryable when it failed/was blocked, or when it was skipped
     * for a missing reference (MISSING_REF) and has no mapping (never imported). Records
     * that imported with only an optional ref missing are NOT retried (no duplicates).
     */
    private const RETRYABLE_PREDICATE = "(status IN ('failed', 'blocked_by_parent') OR (error_type = 'MISSING_REF' AND part <> 'unknown' AND NOT EXISTS (SELECT 1 FROM references_map rm WHERE rm.source_ref = transfer_logs.record_ref AND rm.target_id > 0)))";

    private PDO $pdo;

    private string $dbPath;

    public function __construct(
        public readonly string $importRunId,
        ?string $dbPath = null,
    ) {
        if ($dbPath === null) {
            $dir = storage_path('app/client-transfer');
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $this->dbPath = $dir."/refmap_{$importRunId}.sqlite";
        } else {
            $this->dbPath = $dbPath;
        }

        $this->initPdo();
    }

    private function initPdo(): void
    {
        $this->pdo = new PDO("sqlite:{$this->dbPath}");
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('PRAGMA synchronous = OFF');
        $this->pdo->exec('PRAGMA journal_mode = MEMORY');

        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS references_map (
                source_ref TEXT PRIMARY KEY,
                entity_type TEXT NOT NULL,
                target_id INTEGER NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_entity_type ON references_map (entity_type);

            CREATE TABLE IF NOT EXISTS imported_records (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                dataset_key TEXT NOT NULL,
                target_key TEXT NOT NULL,
                context TEXT
            );
            CREATE INDEX IF NOT EXISTS idx_imported_dataset ON imported_records (dataset_key, id);

            CREATE TABLE IF NOT EXISTS deferred_references (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                entity_type TEXT NOT NULL,
                target_id INTEGER NOT NULL,
                field_name TEXT NOT NULL,
                target_ref TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_def_entity ON deferred_references (entity_type);

            CREATE TABLE IF NOT EXISTS failed_roots (
                root_ref TEXT PRIMARY KEY
            );

            CREATE TABLE IF NOT EXISTS transfer_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                run_id TEXT NOT NULL,
                dataset TEXT NOT NULL,
                part TEXT NOT NULL,
                record_ref TEXT NOT NULL,
                status TEXT NOT NULL,
                error_type TEXT NOT NULL,
                message TEXT NOT NULL,
                record_index INTEGER DEFAULT 0,
                byte_offset INTEGER DEFAULT 0,
                source_file TEXT,
                blob_ref TEXT,
                created_at TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_log_run_status ON transfer_logs (run_id, status);
            CREATE INDEX IF NOT EXISTS idx_log_dataset_ref_status ON transfer_logs (dataset, record_ref, status);

            CREATE TABLE IF NOT EXISTS media_paths (
                source_path TEXT PRIMARY KEY,
                target_path TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_log_dataset_part ON transfer_logs (dataset, part);
        ');
    }

    public function set(string $sourceRef, string $entityType, int $targetId): void
    {
        $stmt = $this->pdo->prepare('
            INSERT OR REPLACE INTO references_map (source_ref, entity_type, target_id)
            VALUES (:source_ref, :entity_type, :target_id)
        ');
        $stmt->execute([
            ':source_ref' => $sourceRef,
            ':entity_type' => $entityType,
            ':target_id' => $targetId,
        ]);
    }

    /**
     * @param  list<array{source_ref: string, entity_type: string, target_id: int}>  $rows
     */
    public function setMany(array $rows): void
    {
        if (empty($rows)) {
            return;
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('
                INSERT OR REPLACE INTO references_map (source_ref, entity_type, target_id)
                VALUES (:source_ref, :entity_type, :target_id)
            ');
            foreach ($rows as $row) {
                $stmt->execute([
                    ':source_ref' => $row['source_ref'],
                    ':entity_type' => $row['entity_type'],
                    ':target_id' => $row['target_id'],
                ]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function get(string $sourceRef): ?int
    {
        $stmt = $this->pdo->prepare('
            SELECT target_id FROM references_map WHERE source_ref = :source_ref LIMIT 1
        ');
        $stmt->execute([':source_ref' => $sourceRef]);
        $val = $stmt->fetchColumn();

        return $val !== false ? (int) $val : null;
    }

    public function forget(string $sourceRef): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM references_map WHERE source_ref = :source_ref');
        $stmt->execute([':source_ref' => $sourceRef]);
    }

    /**
     * Entity type stored for a ref: the logical prefix ("article:12" → "article").
     */
    public static function entityTypeOf(string $sourceRef): string
    {
        $pos = strpos($sourceRef, ':');

        return $pos === false ? 'record' : substr($sourceRef, 0, $pos);
    }

    /**
     * Records a media path the target allocated differently from the source (P0-4).
     */
    public function setPath(string $sourcePath, string $targetPath): void
    {
        $sourcePath = ltrim(str_replace('\\', '/', $sourcePath), '/');
        $targetPath = ltrim(str_replace('\\', '/', $targetPath), '/');
        if ($sourcePath === '' || $targetPath === '' || $sourcePath === $targetPath) {
            return;
        }
        $stmt = $this->pdo->prepare('INSERT OR REPLACE INTO media_paths (source_path, target_path) VALUES (:s, :t)');
        $stmt->execute([':s' => $sourcePath, ':t' => $targetPath]);
    }

    /**
     * @return array<string, string>
     */
    public function getPathMap(): array
    {
        $rows = $this->pdo->query('SELECT source_path, target_path FROM media_paths')->fetchAll(PDO::FETCH_KEY_PAIR);

        return is_array($rows) ? array_map('strval', $rows) : [];
    }

    public function has(string $sourceRef): bool
    {
        return $this->get($sourceRef) !== null;
    }

    public function hasImported(string $sourceRef): bool
    {
        return $this->has($sourceRef);
    }

    public function importReferencesFrom(string $sourceDbPath): void
    {
        if (! is_file($sourceDbPath)) {
            return;
        }

        $source = new PDO("sqlite:{$sourceDbPath}");
        $offset = 0;
        do {
            $stmt = $source->prepare('SELECT source_ref, entity_type, target_id FROM references_map ORDER BY source_ref LIMIT 500 OFFSET :offset');
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $this->setMany(array_map(static fn (array $row): array => [
                'source_ref' => (string) $row['source_ref'],
                'entity_type' => (string) $row['entity_type'],
                'target_id' => (int) $row['target_id'],
            ], $rows));
            $offset += count($rows);
        } while (count($rows) === 500);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function trackCreated(string $datasetKey, int|string $targetKey, array $context = []): void
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO imported_records (dataset_key, target_key, context)
            VALUES (:dataset_key, :target_key, :context)
        ');
        $stmt->execute([
            ':dataset_key' => $datasetKey,
            ':target_key' => (string) $targetKey,
            ':context' => $context === [] ? null : json_encode($context, JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * @return list<array{id: int, target_key: string, context: array<string, mixed>}>
     */
    public function getCreatedRecordsChunk(string $datasetKey, int $beforeId = 0, int $limit = 500): array
    {
        $beforeClause = $beforeId > 0 ? 'AND id < :before_id' : '';
        $stmt = $this->pdo->prepare("
            SELECT id, target_key, context FROM imported_records
            WHERE dataset_key = :dataset_key {$beforeClause}
            ORDER BY id DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':dataset_key', $datasetKey);
        if ($beforeId > 0) {
            $stmt->bindValue(':before_id', $beforeId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $records = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $records[] = [
                'id' => (int) $row['id'],
                'target_key' => (string) $row['target_key'],
                'context' => $row['context'] === null ? [] : (array) json_decode((string) $row['context'], true, 512, JSON_THROW_ON_ERROR),
            ];
        }

        return $records;
    }

    /**
     * @param  list<int>  $journalIds
     */
    public function removeCreatedRecords(array $journalIds): void
    {
        if ($journalIds === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($journalIds), '?'));
        $stmt = $this->pdo->prepare("DELETE FROM imported_records WHERE id IN ({$placeholders})");
        $stmt->execute($journalIds);
    }

    /**
     * @param  list<string>  $sourceRefs
     * @return array<string, int>
     */
    public function getMany(array $sourceRefs): array
    {
        if (empty($sourceRefs)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($sourceRefs), '?'));
        $stmt = $this->pdo->prepare("
            SELECT source_ref, target_id FROM references_map WHERE source_ref IN ({$placeholders})
        ");
        $stmt->execute($sourceRefs);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[(string) $row['source_ref']] = (int) $row['target_id'];
        }

        return $results;
    }

    public function addDeferred(string $entityType, int $targetId, string $fieldName, string $targetRef): void
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO deferred_references (entity_type, target_id, field_name, target_ref)
            VALUES (:entity_type, :target_id, :field_name, :target_ref)
        ');
        $stmt->execute([
            ':entity_type' => $entityType,
            ':target_id' => $targetId,
            ':field_name' => $fieldName,
            ':target_ref' => $targetRef,
        ]);
    }

    public function hasDeferred(string $entityType, int $targetId, string $fieldName): bool
    {
        $stmt = $this->pdo->prepare('
            SELECT 1 FROM deferred_references
            WHERE entity_type = :entity_type AND target_id = :target_id AND field_name = :field_name
            LIMIT 1
        ');
        $stmt->execute([
            ':entity_type' => $entityType,
            ':target_id' => $targetId,
            ':field_name' => $fieldName,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return list<array{id: int, entity_type: string, target_id: int, field_name: string, target_ref: string}>
     */
    public function getDeferredReferences(): array
    {
        $stmt = $this->pdo->query('
            SELECT id, entity_type, target_id, field_name, target_ref FROM deferred_references ORDER BY id ASC
        ');

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return list<array{id: int, entity_type: string, target_id: int, field_name: string, target_ref: string}>
     */
    public function getDeferredReferencesChunk(int $afterId = 0, int $limit = 500): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, entity_type, target_id, field_name, target_ref 
            FROM deferred_references 
            WHERE id > :after_id 
            ORDER BY id ASC 
            LIMIT :limit
        ');
        $stmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function markFailedRoot(string $rootRef): void
    {
        $stmt = $this->pdo->prepare('
            INSERT OR IGNORE INTO failed_roots (root_ref) VALUES (:root_ref)
        ');
        $stmt->execute([':root_ref' => $rootRef]);
    }

    public function isRootFailed(string $rootRef): bool
    {
        $stmt = $this->pdo->prepare('
            SELECT 1 FROM failed_roots WHERE root_ref = :root_ref LIMIT 1
        ');
        $stmt->execute([':root_ref' => $rootRef]);

        return $stmt->fetchColumn() !== false;
    }

    public function logRecord(
        string $runId,
        string $dataset,
        string $part,
        string $recordRef,
        string $status,
        string $errorType,
        string $message,
        int $recordIndex = 0,
        ?string $sourceFile = null,
        ?string $blobRef = null,
        int $byteOffset = 0,
    ): void {
        $stmt = $this->pdo->prepare('
            INSERT INTO transfer_logs (
                run_id, dataset, part, record_ref, status, error_type, message, record_index, byte_offset, source_file, blob_ref, created_at
            ) VALUES (
                :run_id, :dataset, :part, :record_ref, :status, :error_type, :message, :record_index, :byte_offset, :source_file, :blob_ref, :created_at
            )
        ');
        $stmt->execute([
            ':run_id' => $runId,
            ':dataset' => $dataset,
            ':part' => $part,
            ':record_ref' => $recordRef,
            ':status' => $status,
            ':error_type' => $errorType,
            ':message' => $message,
            ':record_index' => $recordIndex,
            ':byte_offset' => $byteOffset,
            ':source_file' => $sourceFile,
            ':blob_ref' => $blobRef,
            ':created_at' => date('c'),
        ]);
    }

    public function countFailures(): int
    {
        return (int) $this->pdo->query("
            SELECT COUNT(*) FROM transfer_logs WHERE ".self::RETRYABLE_PREDICATE."
        ")->fetchColumn();
    }

    public function countByStatus(string $status): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM transfer_logs WHERE status = :status');
        $stmt->execute([':status' => $status]);

        return (int) $stmt->fetchColumn();
    }

    public function countMissingRefs(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM transfer_logs WHERE error_type = 'MISSING_REF'")->fetchColumn();
    }

    public function countLogs(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM transfer_logs')->fetchColumn();
    }

    /**
     * @return list<array{
     *     id: int,
     *     run_id: string,
     *     dataset: string,
     *     part: string,
     *     record_ref: string,
     *     status: string,
     *     error_type: string,
     *     message: string,
     *     record_index: int,
     *     byte_offset: int,
     *     source_file: ?string,
     *     blob_ref: ?string,
     *     created_at: string
     * }>
     */
    public function getLogsChunk(int $afterId = 0, int $limit = 500): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, run_id, dataset, part, record_ref, status, error_type, message, record_index, byte_offset, source_file, blob_ref, created_at 
            FROM transfer_logs 
            WHERE id > :after_id 
            ORDER BY id ASC 
            LIMIT :limit
        ');
        $stmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return list<array{dataset: string, part: string, source_file: ?string}>
     */
    public function getFailedParts(): array
    {
        $stmt = $this->pdo->query("
            SELECT DISTINCT dataset, part, source_file 
            FROM transfer_logs 
            WHERE ".self::RETRYABLE_PREDICATE."
            ORDER BY dataset ASC, part ASC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return array<string, array{record_ref: string, blob_ref: ?string}>
     */
    public function getFailedRecordsForPart(string $dataset, string $part): array
    {
        $stmt = $this->pdo->prepare("
            SELECT record_ref, blob_ref 
            FROM transfer_logs 
            WHERE dataset = :dataset AND part = :part AND ".self::RETRYABLE_PREDICATE."
        ");
        $stmt->execute([
            ':dataset' => $dataset,
            ':part' => $part,
        ]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['record_ref']] = $row;
        }

        return $map;
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM references_map')->fetchColumn();
    }

    public function countDeferred(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM deferred_references')->fetchColumn();
    }

    public function cleanup(): void
    {
        unset($this->pdo);
        if (file_exists($this->dbPath)) {
            @unlink($this->dbPath);
        }
    }

    public function getDbPath(): string
    {
        return $this->dbPath;
    }
}
