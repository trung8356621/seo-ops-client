<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Support;

use App\Services\ClientTransfer\Logging\ImportRun;
use Illuminate\Support\Facades\DB;
use Omnichannel\Addons\Content\Models\ArticleMeta;
use Omnichannel\Addons\Content\Models\SeoArticle;

/**
 * Post-import phase (runs after media, tasks and deferred refs are imported):
 * rewrites internal references inside imported articles and their article_meta.
 *
 * Shared by the queued flow (RemapArticleReferencesSliceJob) and the CLI importer
 * so both paths behave identically (F20).
 */
final class ArticleReferenceRemapPhase
{
    /** article_meta keys whose value is a WordPress / external identifier: never remapped. */
    public const EXTERNAL_ID_META_KEYS = ['category_ids', 'wp_category_ids', 'wp_parent_id', 'wp_post_id', 'wp_term_id'];

    /** Generic JSON blobs that may embed SeoMedia ids / media paths / editor HTML. */
    private const JSON_MEDIA_META_KEYS = ['media_rewrite_unmatched_images', 'wp_post_images'];

    private TransferLedger $ledger;

    public function __construct(private readonly ReferenceMap $refMap, ?TransferLedger $ledger = null)
    {
        $this->ledger = $ledger ?? new TransferLedger($refMap->importRunId);
    }

    /**
     * @return array{articles: int, changed_articles: int, changed_meta: int, remapped: int, unresolved: int, paths: int, has_more: bool, next_before_id: int}
     */
    public function runChunk(ImportRun $run, int $beforeJournalId = 0, int $limit = 200): array
    {
        $journal = $this->refMap->getCreatedRecordsChunk('articles', $beforeJournalId, $limit);
        $remapper = $this->makeRemapper();
        $totals = ['articles' => 0, 'changed_articles' => 0, 'changed_meta' => 0, 'remapped' => 0, 'unresolved' => 0, 'paths' => 0];
        $connection = (new SeoArticle)->getConnectionName();

        foreach ($journal as $entry) {
            $articleId = (int) $entry['target_key'];
            if ($articleId <= 0) {
                continue;
            }
            $totals['articles']++;
            $remapper->resetStats();
            $marker = 'remap:article:'.$articleId;

            // Idempotent: a remapped article must never be remapped again (its ids are
            // already target ids). The ledger marker commits with the rewrite itself.
            if ($this->ledger->has($connection, $marker)) {
                continue;
            }

            DB::connection($connection)->transaction(function () use ($articleId, $remapper, &$totals, $connection, $marker): void {
                if ($this->remapArticleContent($articleId, $remapper)) {
                    $totals['changed_articles']++;
                }
                $totals['changed_meta'] += $this->remapArticleMeta($articleId, $remapper);
                $this->ledger->record($connection, 'article_reference_remap', $marker, $articleId);
            });

            foreach (['remapped', 'unresolved', 'paths'] as $k) {
                $totals[$k] += $remapper->stats()[$k];
            }
            if ($remapper->stats()['unresolved'] > 0) {
                $run->recordWarning(
                    'articles',
                    'article_target:'.$articleId,
                    "Unresolved internal media reference(s) removed from article content/meta: {$remapper->stats()['unresolved']}",
                    isMissingRef: true,
                );
            }
        }

        $last = $journal === [] ? 0 : (int) $journal[array_key_last($journal)]['id'];

        return $totals + ['has_more' => count($journal) === $limit, 'next_before_id' => $last];
    }

    public function makeRemapper(): ArticleReferenceRemapper
    {
        $refMap = $this->refMap;

        return new ArticleReferenceRemapper(
            static fn (string $ref): ?int => $refMap->get($ref),
            $refMap->getPathMap(),
        );
    }

    private function remapArticleContent(int $articleId, ArticleReferenceRemapper $remapper): bool
    {
        $article = SeoArticle::withTrashed()->withoutGlobalScopes()->find($articleId);
        if (! $article instanceof SeoArticle) {
            return false;
        }

        $updates = [];
        $body = (string) ($article->getRawOriginal('body') ?? '');
        $newBody = (string) $remapper->remapHtml($body);
        if ($newBody !== $body) {
            $updates['body'] = $newBody;
        }

        foreach (['editor_document', 'blocks'] as $column) {
            $raw = $article->getRawOriginal($column);
            if (! is_string($raw) || trim($raw) === '') {
                continue;
            }
            $new = $remapper->remapJsonString($raw);
            if ($new !== $raw) {
                $updates[$column] = $new;
            }
        }

        // Featured/inline image state lives in article_media_states (display_url is a local path).
        $connection = $article->getConnectionName();
        if (\Illuminate\Support\Facades\Schema::connection($connection)->hasTable('article_media_states')) {
            foreach (\Illuminate\Support\Facades\DB::connection($connection)->table('article_media_states')->where('article_id', $articleId)->get(['id', 'display_url']) as $state) {
                $url = (string) ($state->display_url ?? '');
                $newUrl = $url === '' ? $url : $remapper->remapPaths($url);
                if ($newUrl !== $url) {
                    \Illuminate\Support\Facades\DB::connection($connection)->table('article_media_states')->where('id', $state->id)->update(['display_url' => $newUrl]);
                }
            }
        }

        if ($updates === []) {
            return false;
        }

        // Raw update: no model events, no updated_at bump (content is unchanged for the business).
        $article->newQueryWithoutScopes()->whereKey($articleId)->toBase()->update($updates);

        return true;
    }

    private function remapArticleMeta(int $articleId, ArticleReferenceRemapper $remapper): int
    {
        $metas = ArticleMeta::query()->where('article_id', $articleId)->get(['id', 'meta_key', 'meta_value']);
        if ($metas->isEmpty()) {
            return 0;
        }
        $byKey = [];
        foreach ($metas as $meta) {
            $byKey[(string) $meta->meta_key] = $meta;
        }

        $changed = 0;
        $write = static function (ArticleMeta $meta, ?string $value) use (&$changed): void {
            if ($value === $meta->meta_value) {
                return;
            }
            ArticleMeta::query()->whereKey($meta->id)->toBase()->update(['meta_value' => $value]);
            $changed++;
        };

        // Featured: local SeoMedia id only when the paired URL is a local media URL.
        if (isset($byKey['wp_featured_attachment_id'])) {
            $url = (string) ($byKey['wp_featured_image_url']->meta_value ?? '');
            $raw = trim((string) $byKey['wp_featured_attachment_id']->meta_value);
            if ($raw !== '' && ctype_digit($raw) && ArticleReferenceRemapper::isLocalMediaUrl($url)) {
                $target = $remapper->mapMediaId($raw);
                $write($byKey['wp_featured_attachment_id'], $target !== null ? (string) $target : null);
                $this->countResolution($remapper, $target);
            }
        }
        if (isset($byKey['wp_featured_image_url'])) {
            $write($byKey['wp_featured_image_url'], $remapper->remapPaths((string) $byKey['wp_featured_image_url']->meta_value));
        }

        // Gallery: items carry {id,url}; ids are local only for local media URLs.
        $localGalleryIds = [];
        if (isset($byKey['wp_product_gallery'])) {
            $items = json_decode((string) $byKey['wp_product_gallery']->meta_value, true);
            if (is_array($items)) {
                foreach ($items as $i => $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $isLocal = ArticleReferenceRemapper::isLocalMediaUrl((string) ($item['url'] ?? ''))
                        || in_array((string) ($item['source'] ?? ''), ['local', 'generated', 'uploaded'], true);
                    if ($isLocal && isset($item['id']) && is_numeric($item['id']) && (int) $item['id'] > 0) {
                        $target = $remapper->mapMediaId($item['id']);
                        $localGalleryIds[(int) $item['id']] = $target;
                        $this->countResolution($remapper, $target);
                        $items[$i]['id'] = $target ?? 0;
                    }
                    if (isset($item['url'])) {
                        $items[$i]['url'] = $remapper->remapPaths((string) $item['url']);
                    }
                    if (isset($item['asset_key']) && is_string($item['asset_key'])) {
                        $items[$i]['asset_key'] = $remapper->remapJson($item['asset_key']);
                    }
                }
                $write($byKey['wp_product_gallery'], json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
        }
        if (isset($byKey['wp_product_gallery_attachment_ids'])) {
            $ids = json_decode((string) $byKey['wp_product_gallery_attachment_ids']->meta_value, true);
            if (is_array($ids)) {
                $out = [];
                foreach ($ids as $id) {
                    $id = (int) $id;
                    // Only ids proven local by the paired gallery list are remapped; others are WP ids.
                    $out[] = array_key_exists($id, $localGalleryIds) ? (int) ($localGalleryIds[$id] ?? 0) : $id;
                }
                $out = array_values(array_filter($out, static fn (int $v): bool => $v > 0));
                $write($byKey['wp_product_gallery_attachment_ids'], json_encode($out));
            }
        }

        // Content Project provenance: project/task remapped; runs are not transferred.
        if (isset($byKey['content_project_run'])) {
            $data = json_decode((string) $byKey['content_project_run']->meta_value, true);
            if (is_array($data)) {
                foreach (['project_id' => 'project:', 'task_id' => 'project_task:'] as $field => $prefix) {
                    if (isset($data[$field]) && is_numeric($data[$field]) && (int) $data[$field] > 0) {
                        $target = $this->refMap->get($prefix.(int) $data[$field]);
                        $this->countResolution($remapper, $target);
                        $data[$field] = $target;
                    }
                }
                if (array_key_exists('run_id', $data) && $data['run_id'] !== null) {
                    $data['source_run_id'] = $data['run_id'];
                    $data['run_id'] = null; // seo_project_runs are runtime history, not part of the contract.
                }
                $write($byKey['content_project_run'], json_encode($data, JSON_UNESCAPED_UNICODE));
            }
        }

        // Automation origin: task id only when the origin type is a content project task.
        if (isset($byKey['automation_origin_id'], $byKey['automation_origin_type'])
            && (string) $byKey['automation_origin_type']->meta_value === 'seo_project_task') {
            $raw = trim((string) $byKey['automation_origin_id']->meta_value);
            if ($raw !== '' && ctype_digit($raw)) {
                $target = $this->refMap->get('project_task:'.$raw);
                $this->countResolution($remapper, $target);
                $write($byKey['automation_origin_id'], $target !== null ? (string) $target : null);
            }
        }

        // Legacy extracted links cache: target_article_id is an internal article id.
        if (isset($byKey['seo_extracted_links'])) {
            $links = json_decode((string) $byKey['seo_extracted_links']->meta_value, true);
            if (is_array($links)) {
                foreach ($links as $i => $link) {
                    if (is_array($link) && isset($link['target_article_id']) && is_numeric($link['target_article_id']) && (int) $link['target_article_id'] > 0) {
                        $target = $this->refMap->get('article:'.(int) $link['target_article_id']);
                        $this->countResolution($remapper, $target);
                        $links[$i]['target_article_id'] = $target;
                    }
                }
                $write($byKey['seo_extracted_links'], json_encode($links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
        }

        foreach (self::JSON_MEDIA_META_KEYS as $key) {
            if (isset($byKey[$key])) {
                $write($byKey[$key], $remapper->remapJsonString((string) $byKey[$key]->meta_value));
            }
        }

        return $changed;
    }

    private function countResolution(ArticleReferenceRemapper $remapper, ?int $target): void
    {
        $remapper->count($target !== null);
    }
}
