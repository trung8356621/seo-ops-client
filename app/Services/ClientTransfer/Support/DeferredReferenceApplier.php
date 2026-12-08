<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Support;

use App\Models\User;
use App\Services\ClientTransfer\Logging\ImportRun;
use Omnichannel\Addons\Content\Models\SeoArticle;
use Omnichannel\Addons\Content\Models\SeoArticleHeading;
use Omnichannel\Addons\ContentProjects\Models\SeoProject;
use Omnichannel\Addons\ContentProjects\Models\SeoProjectTask;
use Omnichannel\Addons\SearchFoundation\Models\SeoLinkMap;
use Omnichannel\Addons\SearchFoundation\Services\KeywordMetaRepository;
use Omnichannel\Addons\WordPress\Models\WordpressArticleLink;
use Illuminate\Support\Facades\Schema;

/**
 * Single implementation of deferred reference resolution, shared by the queued
 * ResolveDeferredSliceJob and the CLI importer (F20). Unknown entity types and
 * unresolved refs are reported, never silently ignored (F12/F15).
 */
final class DeferredReferenceApplier
{
    /** entity type => [model class, allowed fields] */
    private const COLUMN_TARGETS = [
        'users' => [User::class, ['parent_id', 'manager_id']],
        'articles' => [SeoArticle::class, ['parent_id']],
        'article_headings' => [SeoArticleHeading::class, ['parent_id']],
        'seo_projects' => [SeoProject::class, ['source_draft_project_id']],
        'seo_project_tasks' => [SeoProjectTask::class, ['archived_from_project_id']],
        'link_maps' => [SeoLinkMap::class, ['target_article_id']],
    ];

    private const DATASET_FOR_ENTITY = [
        'users' => 'users',
        'articles' => 'articles',
        'article_headings' => 'article_headings',
        'seo_projects' => 'content_projects',
        'seo_project_tasks' => 'content_project_tasks',
        'link_maps' => 'link_maps',
        'keyword_meta_site_article' => 'keywords',
        'keyword_meta_global_article' => 'keywords',
        'seo_projects_meta' => 'content_projects',
        'article_media_states' => 'articles',
        'seo_content_archive_items' => 'articles',
        'seo_projects_counter' => 'content_projects',
        'seo_project_tasks_publish' => 'content_project_tasks',
    ];

    /** article side table => columns resolvable by deferred refs */
    private const SIDE_TABLE_TARGETS = [
        'article_media_states' => ['media_id'],
        'seo_content_archive_items' => ['site_id', 'task_id', 'from_project_id', 'archived_by'],
    ];

    /** mcp_planning item field => [source ref prefix, required] */
    private const MCP_PLANNING_REFS = [
        'project_item_id' => ['project_task:', true],
        'source_planning_item_id' => ['project_task:', false],
        'site_id' => ['site:', true],
        'topic_id' => ['topic:', false],
        'keyword_id' => ['keyword:', false],
    ];

    /**
     * @param  array{id?: int, entity_type: string, target_id: int|string, field_name: string, target_ref: string}  $item
     */
    public function resolve(array $item, ReferenceMap $refMap, ImportRun $run): bool
    {
        $entityType = (string) $item['entity_type'];
        $targetId = (int) $item['target_id'];
        $field = (string) $item['field_name'];
        $targetRef = (string) $item['target_ref'];
        $dataset = self::DATASET_FOR_ENTITY[$entityType] ?? 'unknown';

        $resolvedId = $refMap->get($targetRef);
        if ($resolvedId === null || $resolvedId <= 0) {
            $run->recordWarning($dataset, "{$entityType}:{$targetId}", "Unresolved deferred reference [{$targetRef}] on [{$entityType}.{$field}]", isMissingRef: true);

            return false;
        }

        if ($entityType === 'seo_projects_counter' && $field === 'total_tasks') {
            return $this->syncProjectCounter($targetId);
        }

        if ($entityType === 'seo_project_tasks_publish' && $field === 'publish_queue_status') {
            return $this->resolveLegacyPublishState($targetId, $run);
        }

        if ($entityType === 'seo_projects_meta' && $field === 'mcp_planning') {
            return $this->remapMcpPlanning($targetId, $refMap, $run);
        }

        if ($entityType === 'keyword_meta_site_article' || $entityType === 'keyword_meta_global_article') {
            app(KeywordMetaRepository::class)->set($targetId, $field, (string) $resolvedId);

            return true;
        }

        // Article side tables have no model of their own: plain table on the article connection.
        if (isset(self::SIDE_TABLE_TARGETS[$entityType])) {
            if (! in_array($field, self::SIDE_TABLE_TARGETS[$entityType], true)) {
                $run->recordWarning($dataset, "{$entityType}:{$targetId}", "Unsupported deferred reference target [{$entityType}.{$field}]", isMissingRef: true);

                return false;
            }
            \Illuminate\Support\Facades\DB::connection((new SeoArticle)->getConnectionName())->table($entityType)->where('id', $targetId)->update([$field => $resolvedId]);

            return true;
        }

        $target = self::COLUMN_TARGETS[$entityType] ?? null;
        if ($target === null || ! in_array($field, $target[1], true)) {
            $run->recordWarning($dataset, "{$entityType}:{$targetId}", "Unsupported deferred reference target [{$entityType}.{$field}]", isMissingRef: true);

            return false;
        }

        /** @var class-string<\Illuminate\Database\Eloquent\Model> $class */
        $class = $target[0];
        $query = $class::query()->withoutGlobalScopes()->whereKey($targetId);
        // Base query: no model events and no updated_at bump on imported rows.
        $query->toBase()->update([$field => $resolvedId]);

        return true;
    }

    /**
     * F13: rewrite project.meta.mcp_planning.items ids to target ids. Items whose
     * required refs (task, site) cannot be resolved are dropped and reported.
     */
    private function remapMcpPlanning(int $projectId, ReferenceMap $refMap, ImportRun $run): bool
    {
        $connection = (new SeoProject)->getConnectionName();
        $ledger = new TransferLedger($run->runId);
        $marker = 'remap:project_meta:'.$projectId;
        if ($ledger->has($connection, $marker)) {
            return true; // already rewritten by an earlier (retried) slice: ids are target ids now
        }

        return (bool) \Illuminate\Support\Facades\DB::connection($connection)->transaction(function () use ($projectId, $refMap, $run, $ledger, $connection, $marker): bool {
            $complete = $this->rewriteMcpPlanning($projectId, $refMap, $run);
            $ledger->record($connection, 'content_projects', $marker, $projectId);

            return $complete;
        });
    }

    private function rewriteMcpPlanning(int $projectId, ReferenceMap $refMap, ImportRun $run): bool
    {
        $project = SeoProject::query()->withoutGlobalScopes()->find($projectId);
        if ($project === null) {
            $run->recordWarning('content_projects', 'seo_projects:'.$projectId, 'Project for mcp_planning remap not found', isMissingRef: true);

            return false;
        }
        $meta = is_array($project->meta) ? $project->meta : [];
        $items = $meta['mcp_planning']['items'] ?? null;
        if (! is_array($items)) {
            return true;
        }

        $out = [];
        $complete = true;
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $keep = true;
            foreach (self::MCP_PLANNING_REFS as $key => [$prefix, $required]) {
                $sourceId = (int) ($item[$key] ?? 0);
                if ($sourceId <= 0) {
                    continue;
                }
                $mapped = $refMap->get($prefix.$sourceId);
                if ($mapped === null || $mapped <= 0) {
                    $complete = false;
                    $run->recordWarning('content_projects', 'seo_projects:'.$projectId, "Unresolved mcp_planning {$key} [{$prefix}{$sourceId}]", isMissingRef: true);
                    if ($required) {
                        $keep = false;
                        break;
                    }
                    $item[$key] = null;

                    continue;
                }
                $item[$key] = $mapped;
            }
            if ($keep) {
                $out[] = $item;
            }
        }
        $meta['mcp_planning']['items'] = $out;
        SeoProject::query()->withoutGlobalScopes()->whereKey($projectId)->toBase()
            ->update(['meta' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);

        return $complete;
    }

    /**
     * Same rule as SeoProject::syncTotalTasksCounter(), run once per project after all
     * tasks are imported (was once per task: O(n^2)). Idempotent.
     */
    private function syncProjectCounter(int $projectId): bool
    {
        $count = SeoProjectTask::query()->withoutGlobalScopes()->where('project_id', $projectId)->planned()->count();
        SeoProject::query()->withoutGlobalScopes()->whereKey($projectId)->toBase()->update(['total_tasks' => $count]);

        return true;
    }

    /**
     * A3 legacy packages (no publish_queue_status): the task was imported as skipped.
     * Promote to published only when the target has a WordPress link for its article.
     * Idempotent: only rows still skipped are touched.
     */
    private function resolveLegacyPublishState(int $taskId, ImportRun $run): bool
    {
        $task = SeoProjectTask::query()->withoutGlobalScopes()->withTrashed()->find($taskId);
        if ($task === null) {
            return false;
        }
        $articleId = (int) ($task->article_id ?? 0);
        $link = $articleId > 0 && class_exists(WordpressArticleLink::class)
            ? WordpressArticleLink::query()->withoutGlobalScopes()->where('article_id', $articleId)->first()
            : null;
        if ($link !== null) {
            $update = ['publish_queue_status' => 'published'];
            // Published items without publish_published_at classify as "Cần xử lý" in the Publishing Queue.
            // The only success evidence a legacy package carries is the WordPress link's last sync:
            // use it, never "now" (that would rewrite history). No sync recorded, or a sync older than
            // the task itself (the link predates it, so it proves nothing about this task) → leave it null.
            $syncedAt = $link->getRawOriginal('last_synced_at');
            $taskCreatedAt = $task->getRawOriginal('created_at');
            if ($syncedAt !== null && $syncedAt !== ''
                && ($taskCreatedAt === null || (string) $syncedAt >= (string) $taskCreatedAt)
                && Schema::connection($task->getConnectionName())->hasColumn($task->getTable(), 'publish_published_at')) {
                $update['publish_published_at'] = $syncedAt;
            }
            SeoProjectTask::query()->withoutGlobalScopes()->whereKey($taskId)->where('publish_queue_status', 'skipped')->toBase()
                ->update($update);

            return true;
        }
        $run->recordWarning('content_project_tasks', 'project_task_target:'.$taskId, 'LEGACY_PUBLISH_STATE_SKIPPED: no WordPress link on target; task stays skipped (re-queue explicitly if needed).');

        return true;
    }
}
