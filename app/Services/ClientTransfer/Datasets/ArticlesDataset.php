<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Datasets;

use App\Services\ClientTransfer\Exceptions\BlobChecksumMismatchException;
use App\Services\ClientTransfer\Logging\ImportRun;
use App\Services\ClientTransfer\Support\BlobManager;
use App\Services\ClientTransfer\Support\ReferenceMap;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Omnichannel\Addons\Content\Models\SeoArticle;
use Omnichannel\Addons\Seo\Models\SeoArticleProfile;

final class ArticlesDataset extends BaseDataset
{
    /**
     * Columns with explicit handling (refs, blobs or legacy V1 keys). Every other article
     * column travels in "columns" and is restored raw when the target has it (F09/F10).
     */
    private const EXPLICIT_COLUMNS = [
        'id', 'site_id', 'user_id', 'parent_id', 'featured_media_id', 'content_archived_by', 'translation_group_id',
        'title', 'slug', 'language', 'status', 'excerpt', 'body', 'editor_document', 'blocks', 'document_version',
        'editor_document_schema_version', 'editor_document_updated_at', 'review_status', 'reviewed_at',
        'last_manual_saved_at', 'last_ai_content_at', 'created_at', 'updated_at', 'deleted_at',
    ];

    private const PROFILE_SKIP_COLUMNS = ['id', 'article_id'];

    /** @var array<string, array<int, string>> */
    private static array $columnCache = [];

    public function key(): string
    {
        return 'articles';
    }

    public function relativeSubdir(): string
    {
        return 'content/articles';
    }

    public function dependencies(): array
    {
        return ['sites', 'users'];
    }

    public function maxRecordsPerPart(): int
    {
        return 500;
    }

    public function sliceLimit(): int
    {
        return 100;
    }

    protected function queryForExport(): \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\Relation
    {
        return SeoArticle::withTrashed()->with('seoProfile');
    }

    protected function mapRecordForExport(mixed $row, BlobManager $blobs): ?array
    {
        $body = (string) ($row->body ?? '');
        $blobInfo = $blobs->store($body, 'html');
        $parentId = $row->parent_id ?? null;

        return [
            'ref' => 'article:'.$row->id,
            'site_ref' => 'site:'.$row->site_id,
            'author_ref' => $row->user_id ? ('user:'.$row->user_id) : null,
            'title' => (string) $row->title,
            'slug' => (string) ($row->slug ?? ''),
            'language' => $row->language,
            'status' => (string) ($row->status ?? 'draft'),
            'excerpt' => $row->excerpt,
            'focus_keyword' => $row->seoProfile?->focus_keyword,
            'canonical_url' => $row->seoProfile?->canonical_url,
            'document_version' => $row->document_version !== null ? (int) $row->document_version : 1,
            'editor_document_schema_version' => $row->editor_document_schema_version !== null ? (int) $row->editor_document_schema_version : null,
            'editor_document_updated_at' => $row->editor_document_updated_at?->toIso8601String(),
            'review_status' => $row->review_status,
            'reviewed_at' => $row->reviewed_at?->toIso8601String(),
            'last_manual_saved_at' => $row->last_manual_saved_at?->toIso8601String(),
            'last_ai_content_at' => $row->last_ai_content_at?->toIso8601String(),
            'editor_document' => $row->editor_document,
            'blocks' => $row->blocks,
            'body_blob' => $blobInfo['path'],
            'body_sha256' => $blobInfo['sha256'],
            'created_at' => $row->created_at?->toIso8601String(),
            'updated_at' => $row->updated_at?->toIso8601String(),
            'deleted_at' => $row->deleted_at?->toIso8601String(),
            // Additive fields (contract revision 2). Internal ids travel only as refs.
            'parent_ref' => (int) ($parentId ?? 0) > 0 ? 'article:'.(int) $parentId : null,
            // null = not a term, 0 = root term, "ref" = see parent_ref.
            'parent_marker' => $parentId === null ? null : ((int) $parentId > 0 ? 'ref' : (int) $parentId),
            'translation_group' => (int) ($row->translation_group_id ?? 0) > 0 ? (int) $row->translation_group_id : null,
            'columns' => array_diff_key($row->getAttributes(), array_flip(self::EXPLICIT_COLUMNS)),
            'profile' => $row->seoProfile ? array_diff_key($row->seoProfile->getAttributes(), array_flip(self::PROFILE_SKIP_COLUMNS)) : null,
            // Article side tables (featured/inline image state, archive history): internal ids as refs.
            'side_rows' => $this->exportSideRows((string) $row->getConnectionName(), (int) $row->id),
        ];
    }

    /**
     * Side tables keyed by article_id. Each id column maps to a source ref prefix;
     * ids are resolved on import (immediately when already imported, else deferred).
     *
     * @var array<string, array<string, string>>
     */
    private const SIDE_TABLES = [
        'article_media_states' => ['media_id' => 'media:'],
        'seo_content_archive_items' => ['site_id' => 'site:', 'task_id' => 'project_task:', 'from_project_id' => 'project:', 'archived_by' => 'user:'],
    ];

    /**
     * @return array<string, list<array<string, mixed>>>|null
     */
    private function exportSideRows(string $connection, int $articleId): ?array
    {
        $out = [];
        foreach (self::SIDE_TABLES as $table => $refColumns) {
            if (! in_array('article_id', self::targetColumns($connection, $table), true)) {
                continue; // table absent on this source
            }
            foreach (DB::connection($connection)->table($table)->where('article_id', $articleId)->orderBy('id')->get() as $side) {
                $row = (array) $side;
                unset($row['id'], $row['article_id']);
                foreach ($refColumns as $column => $prefix) {
                    if (array_key_exists($column, $row)) {
                        $row[$column.'_ref'] = (int) ($row[$column] ?? 0) > 0 ? $prefix.(int) $row[$column] : null;
                        unset($row[$column]);
                    }
                }
                $out[$table][] = $row;
            }
        }

        return $out === [] ? null : $out;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function importSideRows(SeoArticle $article, array $record, ReferenceMap $refMap, ImportRun $run, string $ref, string $connection): void
    {
        foreach ((array) ($record['side_rows'] ?? []) as $table => $rows) {
            $refColumns = self::SIDE_TABLES[$table] ?? null;
            $targetColumns = self::targetColumns($connection, (string) $table);
            if ($refColumns === null || ! in_array('article_id', $targetColumns, true)) {
                $run->recordWarning('articles', $ref, "Side table [{$table}] is unknown or absent on target; rows skipped.");

                continue;
            }
            foreach ((array) $rows as $row) {
                $values = ['article_id' => (int) $article->id];
                $deferred = [];
                foreach ($refColumns as $column => $prefix) {
                    $sourceRef = (string) ($row[$column.'_ref'] ?? '');
                    unset($row[$column.'_ref']);
                    if ($sourceRef === '') {
                        $values[$column] = null;

                        continue;
                    }
                    $id = $refMap->get($sourceRef);
                    $values[$column] = $id;
                    if ($id === null) {
                        $deferred[$column] = $sourceRef; // imported later (media, tasks, projects)
                    }
                }
                $values += array_intersect_key((array) $row, array_flip($targetColumns));
                unset($values['id']);
                $sideId = (int) DB::connection($connection)->table((string) $table)->insertGetId($values);
                foreach ($deferred as $column => $sourceRef) {
                    $refMap->addDeferred((string) $table, $sideId, $column, $sourceRef);
                }
            }
        }
    }

    public function importRecord(
        array $record,
        ReferenceMap $refMap,
        ImportRun $run,
        BlobManager $blobs,
        string $partFile,
        int $recordIndex,
    ): void {
        $ref = (string) ($record['ref'] ?? '');
        $siteRef = (string) ($record['site_ref'] ?? '');
        $authorRef = (string) ($record['author_ref'] ?? '');
        $title = (string) ($record['title'] ?? '');

        if ($title === '') {
            $run->markFailedRoot($ref);
            $run->recordFailed('articles', $ref, 'VALIDATION', 'Article title is required.', $partFile, $recordIndex, rawRecord: $record);

            return;
        }

        $siteId = $refMap->get($siteRef);
        if ($siteId === null) {
            $run->markFailedRoot($ref);
            $run->recordFailed('articles', $ref, 'MISSING_DEP', "Missing site dependency [{$siteRef}]", $partFile, $recordIndex, rawRecord: $record);

            return;
        }

        $authorId = null;
        if ($authorRef !== '') {
            $authorId = $refMap->get($authorRef);
            if ($authorId === null) {
                $run->recordWarning('articles', $ref, "Unresolved author [{$authorRef}]", isMissingRef: true);
            }
        }

        // Read and verify body blob
        $body = '';
        if (! empty($record['body_blob']) && ! empty($record['body_sha256'])) {
            $blobRelPath = (string) $record['body_blob'];
            $expectedSha = (string) $record['body_sha256'];
            $fullBlobPath = dirname($blobs->blobDirectory, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $blobRelPath);

            try {
                $body = $blobs->readAndVerify(
                    fullPath: $fullBlobPath,
                    expectedSha256: $expectedSha,
                    dataset: 'articles',
                    recordRef: $ref,
                    field: 'body',
                );
            } catch (BlobChecksumMismatchException $e) {
                $run->markFailedRoot($ref);
                $run->recordFailed('articles', $ref, 'CHECKSUM_MISMATCH', $e->getMessage(), $partFile, $recordIndex, rawRecord: $record);

                return;
            } catch (\Throwable $e) {
                $run->markFailedRoot($ref);
                $run->recordFailed('articles', $ref, 'BLOB_ERROR', $e->getMessage(), $partFile, $recordIndex, rawRecord: $record);

                return;
            }
        }

        $article = new SeoArticle;
        $connection = (string) $article->getConnectionName();

        try {
            // F18: article + profile + extra columns commit together or not at all (savepoint
            // inside the executor's record transaction), so a caught failure leaves no partial row.
            DB::connection($connection)->transaction(function () use ($article, $record, $refMap, $run, $ref, $siteId, $siteRef, $authorId, $title, $body, $connection): void {
                $this->fillArticle($article, $record, $refMap, $run, $ref, $siteId, $siteRef, $authorId, $title, $body);
                $article->saveQuietly();
                $this->restoreExtraColumns($article, $record, $connection);
                $this->restoreProfile($article, $record, $connection);
                $this->importSideRows($article, $record, $refMap, $run, $ref, $connection);
                $this->registerDeferred($article, $record, $refMap);
            });

            $refMap->trackCreated($this->key(), (int) $article->id);
            $refMap->set($ref, 'article', (int) $article->id);
            $run->recordImported('articles', $ref, $partFile, $recordIndex);
        } catch (\Throwable $e) {
            $run->markFailedRoot($ref);
            $run->recordFailed('articles', $ref, 'DB_ERROR', $e->getMessage(), $partFile, $recordIndex, rawRecord: $record);
        }
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function fillArticle(SeoArticle $article, array $record, ReferenceMap $refMap, ImportRun $run, string $ref, int $siteId, string $siteRef, ?int $authorId, string $title, string $body): void
    {
        $article->site_id = $siteId;
        $article->user_id = $authorId;
        $article->title = $title;
        $article->slug = (string) ($record['slug'] ?? '');
        if (isset($record['language'])) {
            $article->language = $record['language'];
        }
        $article->status = (string) ($record['status'] ?? 'draft');
        $article->excerpt = $record['excerpt'] ?? null;
        $article->body = $body;
        $article->editor_document = $record['editor_document'] ?? null;
        $article->blocks = $record['blocks'] ?? null;
        if (isset($record['document_version'])) {
            $article->document_version = (int) $record['document_version'];
        }
        if (isset($record['editor_document_schema_version'])) {
            $article->editor_document_schema_version = (int) $record['editor_document_schema_version'];
        }
        foreach (['editor_document_updated_at', 'reviewed_at', 'last_manual_saved_at', 'last_ai_content_at', 'created_at', 'updated_at', 'deleted_at'] as $dateField) {
            if (! empty($record[$dateField])) {
                $article->{$dateField} = $record[$dateField];
            }
        }
        $article->review_status = $record['review_status'] ?? null;

        $marker = $record['parent_marker'] ?? null;
        if ($marker !== null && $marker !== 'ref') {
            $article->parent_id = (int) $marker; // 0 = root term marker, not an id
        }
        $group = (int) ($record['translation_group'] ?? 0);
        if ($group > 0) {
            $article->translation_group_id = $this->mapTranslationGroup($refMap, $siteRef, $siteId, $group);
        }
    }

    /**
     * translation_group_id is an opaque per-site counter: allocate a fresh target
     * group per (source site, source group) so merges never join unrelated groups.
     */
    private function mapTranslationGroup(ReferenceMap $refMap, string $siteRef, int $siteId, int $group): int
    {
        $key = 'translation_group:'.$siteRef.':'.$group;
        $mapped = $refMap->get($key);
        if ($mapped !== null && $mapped > 0) {
            return $mapped;
        }
        $next = (int) SeoArticle::withTrashed()->where('site_id', $siteId)->max('translation_group_id') + 1;
        $refMap->set($key, 'translation_group', $next);

        return $next;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function restoreExtraColumns(SeoArticle $article, array $record, string $connection): void
    {
        $columns = $record['columns'] ?? null;
        if (! is_array($columns) || $columns === []) {
            return;
        }
        $allowed = array_diff(self::targetColumns($connection, $article->getTable()), self::EXPLICIT_COLUMNS);
        $values = array_intersect_key($columns, array_flip($allowed));
        if ($values !== []) {
            DB::connection($connection)->table($article->getTable())->where('id', $article->id)->update($values);
        }
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function restoreProfile(SeoArticle $article, array $record, string $connection): void
    {
        $table = (new SeoArticleProfile)->getTable();
        $values = [];
        if (is_array($record['profile'] ?? null)) {
            $allowed = array_diff(self::targetColumns($connection, $table), self::PROFILE_SKIP_COLUMNS);
            $values = array_intersect_key($record['profile'], array_flip($allowed));
        } elseif (array_key_exists('focus_keyword', $record) || array_key_exists('canonical_url', $record)) {
            // Contract revision 1 packages only carried these two profile fields.
            $values = ['focus_keyword' => $record['focus_keyword'] ?? null, 'canonical_url' => $record['canonical_url'] ?? null];
        }
        if ($values === []) {
            return;
        }
        $now = now();
        $values['created_at'] ??= $now;
        $values['updated_at'] ??= $now;
        $db = DB::connection($connection);
        if ($db->table($table)->where('article_id', $article->id)->exists()) {
            $db->table($table)->where('article_id', $article->id)->update($values);
        } else {
            $db->table($table)->insert(['article_id' => $article->id] + $values);
        }
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function registerDeferred(SeoArticle $article, array $record, ReferenceMap $refMap): void
    {
        if (! empty($record['parent_ref'])) {
            $refMap->addDeferred('articles', (int) $article->id, 'parent_id', (string) $record['parent_ref']);
        }
    }

    /**
     * F16: profile and side rows are created with the article, so rollback removes them too.
     */
    public function rollbackImportedRecord(string $targetKey, array $context = []): void
    {
        $connection = (string) (new SeoArticle)->getConnectionName();
        DB::connection($connection)->table((new SeoArticleProfile)->getTable())->where('article_id', (int) $targetKey)->delete();
        foreach (array_keys(self::SIDE_TABLES) as $table) {
            if (in_array('article_id', self::targetColumns($connection, $table), true)) {
                DB::connection($connection)->table($table)->where('article_id', (int) $targetKey)->delete();
            }
        }
        parent::rollbackImportedRecord($targetKey, $context);
    }

    /**
     * @return array<int, string>
     */
    private static function targetColumns(string $connection, string $table): array
    {
        return self::$columnCache[$connection.'.'.$table] ??= Schema::connection($connection)->getColumnListing($table);
    }

    public static function forgetColumnCache(): void
    {
        self::$columnCache = [];
    }
}
