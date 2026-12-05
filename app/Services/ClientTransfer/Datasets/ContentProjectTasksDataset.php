<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Datasets;

use App\Models\AiModel;
use App\Services\ClientTransfer\Logging\ImportRun;
use App\Services\ClientTransfer\Support\BlobManager;
use App\Services\ClientTransfer\Support\ReferenceMap;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Omnichannel\Addons\Content\Models\SeoArticle;
use Omnichannel\Addons\ContentProjects\Models\SeoProjectTask;

final class ContentProjectTasksDataset extends BaseDataset
{
    /** seo_project_tasks.source_content is VARCHAR(500) NOT NULL. */
    private const SOURCE_CONTENT_MAX_LENGTH = 500;

    /** States that are terminal for the publish queue: imported as-is, never due. */
    public const TERMINAL_PUBLISH_STATES = ['published', 'failed', 'skipped', 'cancelled'];

    /** In-flight states: the source worker/lease cannot continue on the target. */
    public const IN_FLIGHT_PUBLISH_STATES = ['queued_for_delivery', 'processing', 'retrying'];

    /**
     * Lease / dispatch bookkeeping that only makes sense inside the source runtime.
     * Always cleared on import so no target worker treats the row as owned or due.
     */
    private const PUBLISH_RUNTIME_COLUMNS = [
        'publish_lease_expires_at', 'publish_attempt_token', 'publish_operation_key', 'publishing_started_at',
        'publisher_started_at', 'delivery_dispatched_at', 'next_publish_retry_at',
    ];

    /**
     * Columns handled explicitly (refs, V1 keys, publish state). Every other task column
     * travels in "columns" and is restored raw when the target has it (F09/F10).
     */
    private const EXPLICIT_COLUMNS = [
        'id', 'project_id', 'site_id', 'article_id', 'archived_from_project_id', 'content_manager_reviewed_by',
        'planning_reviewed_by', 'publishing_queued_by', 'generation_blocked_by', 'model_override_id',
        'keyword', 'title', 'source_content', 'type', 'status', 'target_date', 'scheduled_publish_at',
        'content_manager_reviewed_at', 'planning_reviewed_at', 'publishing_queued_at', 'tone_override',
        'content_length_override', 'content_length_target_words', 'generation_mode_override', 'model_override_mode',
        'title_protection', 'review_checkpoint_enabled', 'publish_queue_status', 'created_at', 'updated_at', 'deleted_at',
        'publish_lease_expires_at', 'publish_attempt_token', 'publish_operation_key', 'publishing_started_at',
        'publisher_started_at', 'delivery_dispatched_at', 'next_publish_retry_at',
    ];

    /** @var array<string, array<int, string>> */
    private static array $columnCache = [];

    public function key(): string
    {
        return 'content_project_tasks';
    }

    public function relativeSubdir(): string
    {
        return 'projects/content_project_tasks';
    }

    public function dependencies(): array
    {
        return ['content_projects', 'sites', 'articles', 'users'];
    }

    protected function queryForExport(): \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\Relation
    {
        return SeoProjectTask::withTrashed();
    }

    protected function mapRecordForExport(mixed $row, BlobManager $blobs): ?array
    {
        $userRef = static fn (mixed $id): ?string => (int) ($id ?? 0) > 0 ? 'user:'.(int) $id : null;

        return [
            'ref' => 'project_task:'.$row->id,
            'project_ref' => 'project:'.$row->project_id,
            'site_ref' => 'site:'.$row->site_id,
            'article_ref' => $row->article_id ? ('article:'.$row->article_id) : null,
            'archived_from_project_ref' => $row->archived_from_project_id ? ('project:'.$row->archived_from_project_id) : null,
            'keyword' => (string) ($row->keyword ?? ''),
            'title' => (string) ($row->title ?? ''),
            'source_content' => (string) ($row->source_content ?? ''),
            'type' => (string) ($row->type ?? SeoProjectTask::TYPE_CREATE),
            'status' => (string) ($row->status ?? SeoProjectTask::STATUS_PENDING),
            'target_date' => $row->target_date ? (is_string($row->target_date) ? $row->target_date : $row->target_date->format('Y-m-d')) : null,
            'scheduled_publish_at' => $row->scheduled_publish_at?->toIso8601String(),
            'content_manager_reviewed_at' => $row->content_manager_reviewed_at?->toIso8601String(),
            'content_manager_reviewed_by_ref' => $userRef($row->content_manager_reviewed_by),
            'planning_reviewed_at' => $row->planning_reviewed_at?->toIso8601String(),
            'planning_reviewed_by_ref' => $userRef($row->planning_reviewed_by),
            'publishing_queued_at' => $row->publishing_queued_at?->toIso8601String(),
            'publishing_queued_by_ref' => $userRef($row->publishing_queued_by),
            'tone_override' => self::trimmedOrNull($row->tone_override),
            'content_length_override' => self::trimmedOrNull($row->content_length_override),
            'content_length_target_words' => isset($row->content_length_target_words) && is_numeric($row->content_length_target_words) ? (int) $row->content_length_target_words : null,
            'generation_mode_override' => self::trimmedOrNull($row->generation_mode_override),
            'model_override_id' => isset($row->model_override_id) && is_numeric($row->model_override_id) && (int) $row->model_override_id > 0 ? (int) $row->model_override_id : null,
            'model_override_mode' => self::trimmedOrNull($row->model_override_mode),
            'title_protection' => self::trimmedOrNull($row->title_protection),
            'review_checkpoint_enabled' => (bool) ($row->review_checkpoint_enabled ?? false),
            'created_at' => $row->created_at?->toIso8601String(),
            'updated_at' => $row->updated_at?->toIso8601String(),
            'deleted_at' => $row->deleted_at?->toIso8601String(),
            // Additive fields (contract revision 2).
            'publish_queue_status' => $row->getAttribute('publish_queue_status') instanceof \BackedEnum
                ? $row->getAttribute('publish_queue_status')->value
                : ($row->getRawOriginal('publish_queue_status') ?? null),
            'generation_blocked_by_ref' => $userRef($row->getAttribute('generation_blocked_by')),
            'model_override' => self::portableModelIdentity($row->model_override_id ?? null),
            'columns' => array_diff_key($row->getAttributes(), array_flip(self::EXPLICIT_COLUMNS)),
        ];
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
        $projectRef = (string) ($record['project_ref'] ?? '');
        $siteRef = (string) ($record['site_ref'] ?? '');

        $projectId = $refMap->get($projectRef);
        $siteId = $refMap->get($siteRef);

        if ($projectId === null || $siteId === null) {
            $run->recordWarning('content_project_tasks', $ref, "Missing dependency project [{$projectRef}] or site [{$siteRef}]", $partFile, $recordIndex, isMissingRef: true);

            return;
        }

        // F12: a ref that is present but unmapped is reported, never silently nulled.
        $resolveOptional = function (string $field) use ($record, $refMap, $run, $ref): ?int {
            $source = (string) ($record[$field] ?? '');
            if ($source === '') {
                return null;
            }
            $id = $refMap->get($source);
            if ($id === null) {
                $run->recordWarning('content_project_tasks', $ref, "Unresolved {$field} [{$source}]", isMissingRef: true);
            }

            return $id;
        };

        $articleId = $resolveOptional('article_ref');
        $task = new SeoProjectTask;
        $connection = (string) $task->getConnectionName();

        try {
            DB::connection($connection)->transaction(function () use ($task, $record, $refMap, $run, $ref, $projectId, $siteId, $articleId, $resolveOptional, $connection): void {
                $task->project_id = $projectId;
                $task->site_id = $siteId;
                $task->article_id = $articleId;
                $task->keyword = (string) ($record['keyword'] ?? '');
                $task->title = (string) ($record['title'] ?? '');
                $task->type = (string) ($record['type'] ?? SeoProjectTask::TYPE_CREATE);
                $task->status = (string) ($record['status'] ?? SeoProjectTask::STATUS_PENDING);
                $task->source_content = $this->resolveSourceContent($record, $articleId);
                $task->target_date = $record['target_date'] ?? null;
                foreach (['scheduled_publish_at', 'content_manager_reviewed_at', 'planning_reviewed_at', 'publishing_queued_at', 'created_at', 'updated_at', 'deleted_at'] as $dateField) {
                    if (! empty($record[$dateField])) {
                        $task->{$dateField} = $record[$dateField];
                    }
                }
                $task->content_manager_reviewed_by = $resolveOptional('content_manager_reviewed_by_ref');
                $task->planning_reviewed_by = $resolveOptional('planning_reviewed_by_ref');
                $task->publishing_queued_by = $resolveOptional('publishing_queued_by_ref');

                $this->applyGenerationPolicy($task, $record, $run, $ref);
                $legacyPublishState = $this->applyPublishState($task, $record, $run, $ref);

                $task->saveQuietly();
                $targetTaskId = (int) $task->id;

                $extra = $this->extraColumns($record, $connection, $task->getTable());
                if (! empty($record['generation_blocked_by_ref']) && in_array('generation_blocked_by', self::targetColumns($connection, $task->getTable()), true)) {
                    $extra['generation_blocked_by'] = $resolveOptional('generation_blocked_by_ref');
                }
                if ($extra !== []) {
                    DB::connection($connection)->table($task->getTable())->where('id', $targetTaskId)->update($extra);
                }

                if (! empty($record['archived_from_project_ref'])) {
                    $refMap->addDeferred('seo_project_tasks', $targetTaskId, 'archived_from_project_id', (string) $record['archived_from_project_ref']);
                }
                if ($legacyPublishState) {
                    $refMap->addDeferred('seo_project_tasks_publish', $targetTaskId, 'publish_queue_status', (string) $record['ref']);
                }
                // O(projects) counter sync after all tasks exist, instead of O(n²) per record.
                $counterKey = 'counter_sync:'.$record['project_ref'];
                if (! $refMap->has($counterKey)) {
                    $refMap->set($counterKey, 'counter_sync', $projectId);
                    $refMap->addDeferred('seo_projects_counter', $projectId, 'total_tasks', (string) $record['project_ref']);
                }
            });

            $refMap->trackCreated($this->key(), (int) $task->id);
            $refMap->set($ref, 'project_task', (int) $task->id);
            $run->recordImported('content_project_tasks', $ref, $partFile, $recordIndex);
        } catch (\Throwable $e) {
            $run->recordFailed('content_project_tasks', $ref, 'DB_ERROR', $e->getMessage(), $partFile, $recordIndex, rawRecord: $record);
        }
    }

    /**
     * A3: imported tasks must never become due by accident.
     *  - terminal states are kept (history preserved);
     *  - in-flight states become failed (source lease cannot continue here);
     *  - waiting/none with a past schedule become skipped (operator re-queues explicitly);
     *  - future schedules stay waiting;
     *  - legacy packages without the key are skipped now and resolved from WordPress links later.
     *
     * @param  array<string, mixed>  $record
     * @return bool true when the record is legacy (needs deferred resolution)
     */
    private function applyPublishState(SeoProjectTask $task, array $record, ImportRun $run, string $ref): bool
    {
        if (! self::targetHasColumn($task, 'publish_queue_status')) {
            return false;
        }
        foreach (self::PUBLISH_RUNTIME_COLUMNS as $column) {
            if (self::targetHasColumn($task, $column)) {
                $task->setAttribute($column, null);
            }
        }

        if (! array_key_exists('publish_queue_status', $record)) {
            $task->setAttribute('publish_queue_status', 'skipped');
            $run->recordWarning('content_project_tasks', $ref, 'LEGACY_PUBLISH_STATE: package has no publish_queue_status; task imported as skipped until WordPress link check.');

            return true;
        }

        $status = strtolower(trim((string) ($record['publish_queue_status'] ?? '')));
        if (in_array($status, self::TERMINAL_PUBLISH_STATES, true)) {
            $task->setAttribute('publish_queue_status', $status);

            return false;
        }
        if (in_array($status, self::IN_FLIGHT_PUBLISH_STATES, true)) {
            $task->setAttribute('publish_queue_status', 'failed');
            $run->recordWarning('content_project_tasks', $ref, "PUBLISH_IN_FLIGHT_RESET: source state [{$status}] imported as failed; re-queue explicitly on the target.");

            return false;
        }

        $scheduled = ! empty($record['scheduled_publish_at']) ? CarbonImmutable::parse((string) $record['scheduled_publish_at']) : null;
        if ($scheduled !== null && $scheduled->isFuture()) {
            $task->setAttribute('publish_queue_status', 'waiting');

            return false;
        }
        if ($scheduled !== null) {
            $task->setAttribute('publish_queue_status', 'skipped');
            $run->recordWarning('content_project_tasks', $ref, "PUBLISH_PAST_DUE_SKIPPED: source state [{$status}] scheduled in the past; imported as skipped.");

            return false;
        }
        $task->setAttribute('publish_queue_status', 'none');

        return false;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function applyGenerationPolicy(SeoProjectTask $task, array $record, ImportRun $run, string $ref): void
    {
        foreach (['tone_override', 'content_length_override', 'generation_mode_override', 'model_override_mode', 'title_protection'] as $field) {
            if (array_key_exists($field, $record)) {
                $task->{$field} = self::trimmedOrNull($record[$field]);
            }
        }
        if (array_key_exists('content_length_target_words', $record)) {
            $task->content_length_target_words = isset($record['content_length_target_words']) && is_numeric($record['content_length_target_words']) ? (int) $record['content_length_target_words'] : null;
        }
        if (array_key_exists('review_checkpoint_enabled', $record)) {
            $task->review_checkpoint_enabled = (bool) $record['review_checkpoint_enabled'];
        }

        // F08: AI model ids are catalog-local. Match by portable identity only.
        $hadOverride = (int) ($record['model_override_id'] ?? 0) > 0 || is_array($record['model_override'] ?? null);
        if (! $hadOverride) {
            return;
        }
        $task->model_override_id = self::resolvePortableModel($record['model_override'] ?? null);
        if ($task->model_override_id === null) {
            $run->recordWarning('content_project_tasks', $ref, 'MODEL_OVERRIDE_UNMATCHED: AI model override has no matching target model (provider + model name); routing default used.');
        }
    }

    /**
     * @return array{provider: ?string, raw_model_name: string}|null
     */
    private static function portableModelIdentity(mixed $modelId): ?array
    {
        if (! is_numeric($modelId) || (int) $modelId <= 0 || ! self::aiCatalogAvailable()) {
            return null;
        }
        $model = AiModel::query()->with('apiConnection')->find((int) $modelId);
        if (! $model instanceof AiModel || trim((string) $model->raw_model_name) === '') {
            return null;
        }

        return [
            'provider' => $model->apiConnection?->provider !== null ? (string) $model->apiConnection->provider : null,
            'raw_model_name' => trim((string) $model->raw_model_name),
        ];
    }

    private static function resolvePortableModel(mixed $identity): ?int
    {
        if (! is_array($identity) || trim((string) ($identity['raw_model_name'] ?? '')) === '') {
            return null; // V1 packages only carried the source id: never reused.
        }
        if (! self::aiCatalogAvailable()) {
            return null;
        }
        $query = AiModel::query()->where('raw_model_name', trim((string) $identity['raw_model_name']));
        $provider = $identity['provider'] ?? null;
        if (is_string($provider) && $provider !== '') {
            $query->whereHas('apiConnection', static fn ($q) => $q->where('provider', $provider));
        }
        $ids = $query->orderByDesc('priority')->orderBy('id')->limit(2)->pluck('id')->all();

        return count($ids) === 1 ? (int) $ids[0] : null; // ambiguous → no override
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function extraColumns(array $record, string $connection, string $table): array
    {
        $columns = $record['columns'] ?? null;
        if (! is_array($columns) || $columns === []) {
            return [];
        }
        $allowed = array_diff(self::targetColumns($connection, $table), self::EXPLICIT_COLUMNS);

        return array_intersect_key($columns, array_flip($allowed));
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

    private static ?bool $aiCatalog = null;

    /** The AI model catalog lives on the core connection and may be absent (e.g. a bare SEO target). */
    private static function aiCatalogAvailable(): bool
    {
        $model = new AiModel;

        return self::$aiCatalog ??= Schema::connection($model->getConnectionName())->hasTable($model->getTable());
    }

    private static function trimmedOrNull(mixed $value): ?string
    {
        return $value !== null && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    /**
     * Current packages carry source_content verbatim. Older packages lack it, so derive it
     * with the canonical domain rule (rewrite/improve → linked Existing Article title).
     *
     * @param  array<string, mixed>  $record
     */
    private function resolveSourceContent(array $record, ?int $targetArticleId): string
    {
        if (array_key_exists('source_content', $record) && $record['source_content'] !== null) {
            return (string) $record['source_content'];
        }

        $existingArticleTitle = null;
        if ($targetArticleId !== null && $targetArticleId > 0) {
            $title = SeoArticle::query()->withoutGlobalScopes()->whereKey($targetArticleId)->value('title');
            $existingArticleTitle = is_string($title) ? $title : null;
        }

        $derived = SeoProjectTask::deriveSourceContent(
            (string) ($record['type'] ?? SeoProjectTask::TYPE_CREATE),
            isset($record['keyword']) ? (string) $record['keyword'] : null,
            isset($record['title']) ? (string) $record['title'] : null,
            $existingArticleTitle,
        );

        return mb_substr($derived, 0, self::SOURCE_CONTENT_MAX_LENGTH);
    }
}
