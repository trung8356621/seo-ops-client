<?php

declare(strict_types=1);

namespace Tests\Feature\ClientTransfer;

use App\Models\Site;
use App\Models\User;
use App\Services\ClientTransfer\ClientTransferExporter;
use App\Services\ClientTransfer\ClientTransferImporter;
use App\Services\ClientTransfer\Datasets\ArticlesDataset;
use App\Services\ClientTransfer\Datasets\BaseDataset;
use App\Services\ClientTransfer\Datasets\ContentProjectTasksDataset;
use App\Services\ClientTransfer\Datasets\LinkMapsDataset;
use App\Services\ClientTransfer\Datasets\UsersDataset;
use App\Services\ClientTransfer\Logging\ImportRun;
use App\Services\ClientTransfer\Support\BlobManager;
use App\Services\ClientTransfer\Support\DeferredReferenceApplier;
use App\Services\ClientTransfer\Support\RecordImportExecutor;
use App\Services\ClientTransfer\Support\ReferenceMap;
use App\Services\ClientTransfer\Support\TransferLedger;
use App\Services\ClientTransfer\Support\TransferSecretPolicy;
use App\Support\LabSafety\ExternalEgressBlockedException;
use App\Support\LabSafety\ExternalEgressGuard;
use App\Support\LabSafety\LabMode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Omnichannel\Addons\Content\Models\ArticleMeta;
use Omnichannel\Addons\Content\Models\SeoArticle;
use Omnichannel\Addons\Content\Models\SeoFaq;
use Omnichannel\Addons\ContentProjects\Models\SeoProject;
use Omnichannel\Addons\ContentProjects\Models\SeoProjectTask;
use Omnichannel\Addons\Media\Models\SeoMedia;
use Omnichannel\Addons\Seo\Models\SeoArticleProfile;
use Omnichannel\Addons\WordPress\Models\WordpressArticleLink;
use Tests\Unit\ClientTransfer\TransferDatabaseTestCase;

/**
 * Master batch checkpoints A–C: secret policy, lab egress, publish safety, reference
 * remapping with offset target ids, exactly-once ledger, missing-ref retry, mcp_planning.
 */
final class ImportExportHardeningTest extends TransferDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Current target schema (the base test schema models an older target).
        Schema::table('articles', function (Blueprint $t): void {
            $t->bigInteger('parent_id')->nullable();
            $t->unsignedBigInteger('translation_group_id')->nullable();
            $t->string('type', 32)->nullable();
        });
        Schema::create('article_media_states', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('article_id');
            $t->unsignedBigInteger('media_id')->nullable();
            $t->string('role', 32);
            $t->unsignedInteger('position')->default(0);
            $t->string('source', 64)->nullable();
            $t->string('status', 16)->nullable();
            $t->string('display_url', 2048)->nullable();
            $t->timestamps();
        });
        Schema::table('seo_article_profiles', function (Blueprint $t): void {
            $t->string('seo_title')->nullable();
            $t->text('meta_description')->nullable();
            $t->boolean('is_indexable')->nullable();
        });
        Schema::table('seo_faqs', fn (Blueprint $t) => $t->longText('more')->nullable());
        Schema::table('seo_projects', fn (Blueprint $t) => $t->text('description')->nullable());
        Schema::table('seo_project_tasks', function (Blueprint $t): void {
            $t->string('publish_queue_status', 32)->nullable();
            $t->dateTime('publish_lease_expires_at')->nullable();
            $t->string('publish_attempt_token')->nullable();
            $t->string('publish_operation_key')->nullable();
            $t->dateTime('next_publish_retry_at')->nullable();
            $t->dateTime('publish_published_at')->nullable();
            $t->unsignedInteger('publish_attempt_count')->default(0);
            $t->string('rewrite_mode', 32)->nullable();
            $t->text('rewrite_notes')->nullable();
            $t->string('post_type', 32)->nullable();
        });
        Schema::create(TransferLedger::TABLE, function (Blueprint $t): void {
            $t->id();
            $t->string('run_id', 64);
            $t->string('dataset', 64);
            $t->string('source_ref', 191);
            $t->unsignedBigInteger('target_id')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['run_id', 'source_ref']);
        });

        TransferLedger::forgetAvailability();
        BaseDataset::forgetTargetColumnCache();
        ArticlesDataset::forgetColumnCache();
        ContentProjectTasksDataset::forgetColumnCache();
    }

    protected function tearDown(): void
    {
        LabMode::override(null);
        TransferLedger::forgetAvailability();
        parent::tearDown();
    }

    public function test_internal_references_are_remapped_and_wordpress_ids_are_kept(): void
    {
        $user = User::query()->create(['name' => 'Remap', 'email' => 'remap@test.local', 'role' => 'admin']);
        $site = Site::query()->create(['domain' => 'remap.test', 'user_id' => $user->id, 'status' => 'active']);

        $media = new SeoMedia;
        $media->site_id = (int) $site->id;
        $media->filename = 'anh.jpg';
        $media->slug = 'anh';
        $media->path = 'uploads/seo_media/anh.jpg';
        $media->url = '/storage/uploads/seo_media/anh.jpg';
        $media->source = 'upload';
        $media->save();
        $m = (int) $media->id;

        $parent = $this->article($site, $user, 'Danh mục cha', 'danh-muc-cha', '<p>cha</p>');
        $parent->parent_id = 0; // root term marker
        $parent->saveQuietly();

        $body = '<figure><img data-seo-media-id="'.$m.'" data-id="777" src="/storage/uploads/seo_media/anh.jpg"></figure>';
        $child = $this->article($site, $user, 'Bài con', 'bai-con', $body);
        $child->parent_id = (int) $parent->id;
        $child->translation_group_id = 3;
        $child->editor_document = ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['seoMediaId' => $m, 'asset' => 'local:'.$m, 'wpAsset' => 'wp:777']]]];
        $child->saveQuietly();
        DB::table('article_media_states')->insert(['article_id' => $child->id, 'media_id' => $m, 'role' => 'featured', 'source' => 'upload', 'status' => 'ready', 'display_url' => '/storage/uploads/seo_media/anh.jpg']);
        SeoArticleProfile::query()->create(['article_id' => $child->id, 'focus_keyword' => 'bài con', 'seo_title' => 'Tiêu đề SEO', 'meta_description' => 'Mô tả', 'is_indexable' => true]);
        foreach ([
            'wp_featured_attachment_id' => (string) $m,
            'wp_featured_image_url' => '/storage/uploads/seo_media/anh.jpg',
            'category_ids' => '[5,6]',
            'wp_parent_id' => '42',
        ] as $key => $value) {
            ArticleMeta::query()->create(['article_id' => $child->id, 'meta_key' => $key, 'meta_value' => $value]);
        }
        SeoFaq::query()->create(['article_id' => $child->id, 'question' => 'Hỏi?', 'answer' => 'Đáp.', 'more' => '<p>thêm</p>', 'sort_order' => 1]);

        $zip = $this->tempDir.DIRECTORY_SEPARATOR.'remap.zip';
        (new ClientTransferExporter)->export($zip);

        $this->wipeBusinessTables();
        // Offset target ids so a copied source id can never pass by accident.
        DB::statement("INSERT OR REPLACE INTO sqlite_sequence (name, seq) VALUES ('articles', 500)");
        DB::statement("INSERT OR REPLACE INTO sqlite_sequence (name, seq) VALUES ('seo_media', 900)");

        $result = (new ClientTransferImporter)->import($zip);
        self::assertSame(0, $result['total_failed']);

        $newMedia = (int) SeoMedia::query()->where('slug', 'anh')->value('id');
        $newParent = SeoArticle::query()->where('slug', 'danh-muc-cha')->firstOrFail();
        $newChild = SeoArticle::query()->where('slug', 'bai-con')->firstOrFail();
        self::assertGreaterThan(900, $newMedia);
        self::assertNotSame($m, $newMedia);

        self::assertSame(0, (int) $newParent->parent_id, 'root term marker 0 is not an id');
        self::assertSame((int) $newParent->id, (int) $newChild->parent_id);
        $state = DB::table('article_media_states')->where('article_id', $newChild->id)->first();
        self::assertNotNull($state, 'featured image state travels with the article');
        self::assertSame($newMedia, (int) $state->media_id, 'media_id resolved after media import (deferred)');
        self::assertSame('/storage/uploads/seo_media/anh.jpg', $state->display_url);
        self::assertGreaterThan(0, (int) $newChild->translation_group_id);

        self::assertStringContainsString('data-seo-media-id="'.$newMedia.'"', (string) $newChild->body);
        self::assertStringContainsString('data-id="777"', (string) $newChild->body, 'WordPress attachment id is external');
        $attrs = $newChild->editor_document['content'][0]['attrs'];
        self::assertSame($newMedia, $attrs['seoMediaId']);
        self::assertSame('local:'.$newMedia, $attrs['asset']);
        self::assertSame('wp:777', $attrs['wpAsset']);

        $meta = ArticleMeta::query()->where('article_id', $newChild->id)->pluck('meta_value', 'meta_key');
        self::assertSame((string) $newMedia, $meta['wp_featured_attachment_id']);
        self::assertSame('[5,6]', $meta['category_ids'], 'WordPress term ids are never remapped');
        self::assertSame('42', $meta['wp_parent_id']);

        $profile = SeoArticleProfile::query()->where('article_id', $newChild->id)->firstOrFail();
        self::assertSame('Tiêu đề SEO', $profile->seo_title);
        self::assertSame('Mô tả', $profile->meta_description);
        self::assertSame('<p>thêm</p>', SeoFaq::query()->where('article_id', $newChild->id)->value('more'));
    }

    public function test_publish_state_never_becomes_due_on_import(): void
    {
        [$refMap, $run, $dataset, $projectRef, $siteRef] = $this->taskImportContext();
        $future = now()->addDays(3)->toIso8601String();
        $past = now()->subDays(3)->toIso8601String();

        $cases = [
            'published' => ['publish_queue_status' => 'published', 'expect' => 'published'],
            'processing' => ['publish_queue_status' => 'processing', 'expect' => 'failed'],
            'retrying' => ['publish_queue_status' => 'retrying', 'expect' => 'failed'],
            'future' => ['publish_queue_status' => 'waiting', 'scheduled_publish_at' => $future, 'expect' => 'waiting'],
            'past' => ['publish_queue_status' => 'waiting', 'scheduled_publish_at' => $past, 'expect' => 'skipped'],
            'unscheduled' => ['publish_queue_status' => 'none', 'expect' => 'none'],
            'legacy' => ['expect' => 'skipped'],
        ];
        $i = 0;
        foreach ($cases as $name => $case) {
            $expect = $case['expect'];
            unset($case['expect']);
            $record = $case + [
                'ref' => 'project_task:'.(++$i),
                'project_ref' => $projectRef,
                'site_ref' => $siteRef,
                'keyword' => 'kw '.$name,
                'title' => 'Task '.$name,
                'source_content' => 'kw '.$name,
                'publish_lease_expires_at' => now()->addHour()->toIso8601String(),
            ];
            $dataset->importRecord($record, $refMap, $run, new BlobManager($this->tempDir.'/blobs'), 'part', $i);
            $task = SeoProjectTask::query()->where('keyword', 'kw '.$name)->firstOrFail();
            self::assertSame($expect, $task->publish_queue_status, "case {$name}");
            self::assertNull($task->getRawOriginal('publish_lease_expires_at'), "lease cleared for {$name}");
        }

        // Legacy row: promoted only when the target has a WordPress link for its article.
        $legacy = SeoProjectTask::query()->where('keyword', 'kw legacy')->firstOrFail();
        $deferred = array_values(array_filter($refMap->getDeferredReferences(), static fn (array $d): bool => $d['entity_type'] === 'seo_project_tasks_publish'));
        self::assertCount(1, $deferred);
        (new DeferredReferenceApplier)->resolve($deferred[0], $refMap, $run);
        self::assertSame('skipped', $legacy->fresh()->publish_queue_status, 'no WordPress link: stays skipped');

        $article = $this->article(Site::query()->firstOrFail(), User::query()->firstOrFail(), 'Đã đăng', 'da-dang', '<p>x</p>');
        $legacy->article_id = $article->id;
        $legacy->saveQuietly();
        SeoProjectTask::query()->whereKey($legacy->id)->toBase()->update(['created_at' => '2026-11-01 00:00:00']);
        WordpressArticleLink::query()->create(['article_id' => $article->id, 'wp_post_id' => 99, 'last_synced_at' => '2026-11-20 04:33:23']);
        (new DeferredReferenceApplier)->resolve($deferred[0], $refMap, $run);
        self::assertSame('published', $legacy->fresh()->publish_queue_status);
        // Regression (prod 2026-12-08): published without publish_published_at lands in "Cần xử lý".
        // The timestamp must be the WordPress link's last successful sync, never the import time.
        self::assertSame('2026-11-20 04:33:23', $legacy->fresh()->getRawOriginal('publish_published_at'));

        // Linked but never synced: promoted, timestamp stays null (no fabricated history).
        $neverSynced = SeoProjectTask::query()->whereKey($legacy->id)->toBase();
        $neverSynced->update(['publish_queue_status' => 'skipped', 'publish_published_at' => null]);
        WordpressArticleLink::query()->where('article_id', $article->id)->update(['last_synced_at' => null]);
        (new DeferredReferenceApplier)->resolve($deferred[0], $refMap, $run);
        self::assertSame('published', $legacy->fresh()->publish_queue_status);
        self::assertNull($legacy->fresh()->getRawOriginal('publish_published_at'));

        // Link synced before the task existed: proves nothing about this task → no timestamp.
        $neverSynced->update(['publish_queue_status' => 'skipped', 'publish_published_at' => null, 'created_at' => '2026-11-10 00:00:00']);
        WordpressArticleLink::query()->where('article_id', $article->id)->update(['last_synced_at' => '2026-08-31 03:41:58']);
        (new DeferredReferenceApplier)->resolve($deferred[0], $refMap, $run);
        self::assertSame('published', $legacy->fresh()->publish_queue_status);
        self::assertNull($legacy->fresh()->getRawOriginal('publish_published_at'));

        // O(projects) counter sync, once per project.
        $counters = array_values(array_filter($refMap->getDeferredReferences(), static fn (array $d): bool => $d['entity_type'] === 'seo_projects_counter'));
        self::assertCount(1, $counters);
        (new DeferredReferenceApplier)->resolve($counters[0], $refMap, $run);
        self::assertSame(count($cases), (int) SeoProject::query()->firstOrFail()->total_tasks);
    }

    public function test_ledger_gives_exactly_once_import_across_retries_and_crashes(): void
    {
        $refMap = new ReferenceMap('ledger-run');
        $run = new ImportRun('ledger-run', $refMap);
        $executor = new RecordImportExecutor($refMap, $run);
        $record = ['ref' => 'user:7', 'name' => 'Retry User', 'email' => 'retry@test.local', 'role' => 'admin'];
        $blobs = new BlobManager($this->tempDir.'/blobs');

        self::assertSame('imported', $executor->import(new UsersDataset, $record, $blobs, 'part', 0));
        self::assertSame('skipped', $executor->import(new UsersDataset, $record, $blobs, 'part', 0), 'slice retry');
        self::assertSame(1, User::query()->where('email', 'retry@test.local')->count());

        // Crash after commit, before the refmap write: ledger repairs the cache, no duplicate.
        $refMap->forget('user:7');
        self::assertSame('skipped', $executor->import(new UsersDataset, $record, $blobs, 'part', 0));
        self::assertSame((int) User::query()->where('email', 'retry@test.local')->value('id'), $refMap->get('user:7'));

        // Crash before commit: refmap says imported, ledger does not → stale cache is dropped and the row imported.
        $stale = ['ref' => 'user:8', 'name' => 'Rolled Back', 'email' => 'rolledback@test.local', 'role' => 'admin'];
        $refMap->set('user:8', 'user', 123456);
        self::assertSame('imported', $executor->import(new UsersDataset, $stale, $blobs, 'part', 1));
        self::assertSame(1, User::query()->where('email', 'rolledback@test.local')->count());
        self::assertNotSame(123456, $refMap->get('user:8'));
        self::assertSame(['users' => 2], (new TransferLedger('ledger-run'))->countsByDataset(null));
    }

    public function test_missing_ref_skips_are_retryable_but_imported_rows_are_not(): void
    {
        $refMap = new ReferenceMap('retry-run');
        $run = new ImportRun('retry-run', $refMap);
        $run->recordWarning('article_faqs', 'faq:1', 'Missing parent article', 'content/article_faqs/part-000001.ndjson', 0, isMissingRef: true);
        self::assertSame(1, $refMap->countFailures());
        self::assertArrayHasKey('faq:1', $refMap->getFailedRecordsForPart('article_faqs', 'content/article_faqs/part-000001.ndjson'));

        // Imported with only an optional ref missing: retrying would duplicate it.
        $run->recordWarning('link_maps', 'link_map:2', 'Unresolved target site', 'content/link_maps/part-000001.ndjson', 0, isMissingRef: true);
        $refMap->set('link_map:2', 'link_map', 5); // every imported row is mapped (F14)
        self::assertSame(1, $refMap->countFailures());
    }

    public function test_link_map_without_its_source_article_fails_as_missing_dependency_without_insert(): void
    {
        $refMap = new ReferenceMap('linkmap-run');
        $run = new ImportRun('linkmap-run', $refMap);
        $record = ['ref' => 'link_map:8318', 'source_article_ref' => 'article:973', 'anchor_text' => 'x', 'link_type' => 'managed_cross_site', 'target_external_url' => 'https://example.test/'];

        (new LinkMapsDataset)->importRecord($record, $refMap, $run, new BlobManager($this->tempDir.'/blobs'), 'seo/link_maps/part-000001.ndjson', 0);

        self::assertSame(0, DB::connection('omi_seo_ai')->table('seo_link_maps')->count());
        self::assertNull($refMap->get('link_map:8318'));
        self::assertArrayHasKey('link_map:8318', $refMap->getFailedRecordsForPart('link_maps', 'seo/link_maps/part-000001.ndjson'));
    }

    /**
     * CT-REL-01: one topic carrying two tags. Both assignments must be created; the refmap
     * value of a composite row is only a marker (the target topic id), so two source refs
     * sharing one target_id is expected and not a merge.
     */
    public function test_topic_with_two_tags_keeps_both_assignments_and_marks_refmap_with_topic_id(): void
    {
        $refMap = new ReferenceMap('tta-run');
        $run = new ImportRun('tta-run', $refMap);
        $refMap->set('topic:83', 'topic', 32);
        $refMap->set('topic_tag:2', 'topic_tag', 2);
        $refMap->set('topic_tag:3', 'topic_tag', 3);
        $dataset = new \App\Services\ClientTransfer\Datasets\TopicTagAssignmentsDataset;
        $blobs = new BlobManager($this->tempDir.'/blobs');

        foreach (['topic_tag:2', 'topic_tag:3'] as $i => $tagRef) {
            $dataset->importRecord(['topic_ref' => 'topic:83', 'tag_ref' => $tagRef, 'source' => 'ai'], $refMap, $run, $blobs, 'seo/topic_tag_assignments/part-000001.ndjson', $i);
        }

        $tuples = DB::connection('omi_seo_ai')->table('seo_topic_tag_assignments')
            ->orderBy('tag_id')->get(['topic_id', 'tag_id'])
            ->map(static fn (object $r): string => $r->topic_id.':'.$r->tag_id)->all();
        self::assertSame(['32:2', '32:3'], $tuples);
        self::assertSame(32, $refMap->get('topic:83_topic_tag:2'));
        self::assertSame(32, $refMap->get('topic:83_topic_tag:3'));
        self::assertSame(0, $refMap->countFailures());
    }

    public function test_mcp_planning_ids_are_remapped_once(): void
    {
        $refMap = new ReferenceMap('mcp-run');
        $run = new ImportRun('mcp-run', $refMap);
        $project = SeoProject::query()->create(['name' => 'Exec', 'meta' => ['mcp_planning' => ['items' => [
            ['project_item_id' => 11, 'source_planning_item_id' => 10, 'site_id' => 1, 'topic_id' => 5, 'keyword_id' => 9],
            ['project_item_id' => 12, 'site_id' => 1],
        ]], 'other' => 'kept']]);
        $refMap->set('project:1', 'project', (int) $project->id);
        $refMap->set('project_task:11', 'project_task', 211);
        $refMap->set('project_task:10', 'project_task', 210);
        $refMap->set('site:1', 'site', 31);
        $refMap->set('keyword:9', 'keyword', 49);

        $item = ['entity_type' => 'seo_projects_meta', 'target_id' => (int) $project->id, 'field_name' => 'mcp_planning', 'target_ref' => 'project:1'];
        (new DeferredReferenceApplier)->resolve($item, $refMap, $run);
        (new DeferredReferenceApplier)->resolve($item, $refMap, $run); // retried slice: must not remap twice

        $meta = $project->fresh()->meta;
        self::assertSame('kept', $meta['other']);
        self::assertCount(1, $meta['mcp_planning']['items'], 'item whose task ref is unresolved is dropped');
        self::assertSame(['project_item_id' => 211, 'source_planning_item_id' => 210, 'site_id' => 31, 'topic_id' => null, 'keyword_id' => 49], $meta['mcp_planning']['items'][0]);
        self::assertGreaterThan(0, $run->totalMissingRefs());
    }

    public function test_secret_policy_strips_credentials_but_keeps_keyword_settings(): void
    {
        $removed = 0;
        $clean = TransferSecretPolicy::stripSecretSettings([
            'api_key' => 'x', 'access_token' => 'y', 'password' => 'z', 'client_secret' => 's',
            'keyword_limit' => 50, 'keywords' => ['a'], 'nested' => ['refresh_token' => 'r', 'mode' => 'auto'],
        ], $removed);
        self::assertSame(['keyword_limit' => 50, 'keywords' => ['a'], 'nested' => ['mode' => 'auto']], $clean);
        self::assertSame(5, $removed);
        self::assertTrue(TransferSecretPolicy::isSecretSiteMetaKey('seo_read_token'));
    }

    public function test_lab_egress_guard_blocks_external_hosts_fail_closed(): void
    {
        LabMode::override(true);
        ExternalEgressGuard::assertAllowed('http://127.0.0.1:8088/health', 'GET', 'test');
        ExternalEgressGuard::assertAllowed('http://seo-ops.localhost/x', 'GET', 'test');

        $this->expectException(ExternalEgressBlockedException::class);
        ExternalEgressGuard::assertAllowed('https://example.com/wp-json/wp/v2/posts', 'POST', 'test');
    }

    private function article(Site $site, User $user, string $title, string $slug, string $body): SeoArticle
    {
        $a = new SeoArticle;
        $a->site_id = (int) $site->id;
        $a->user_id = (int) $user->id;
        $a->title = $title;
        $a->slug = $slug;
        $a->status = 'draft';
        $a->body = $body;
        $a->saveQuietly();

        return $a;
    }

    /**
     * @return array{0: ReferenceMap, 1: ImportRun, 2: ContentProjectTasksDataset, 3: string, 4: string}
     */
    private function taskImportContext(): array
    {
        $user = User::query()->create(['name' => 'Pub', 'email' => 'pub@test.local', 'role' => 'admin']);
        $site = Site::query()->create(['domain' => 'pub.test', 'user_id' => $user->id, 'status' => 'active']);
        $project = SeoProject::query()->create(['name' => 'Pub project', 'site_id' => $site->id]);
        $refMap = new ReferenceMap('pub-run');
        $refMap->set('project:1', 'project', (int) $project->id);
        $refMap->set('site:1', 'site', (int) $site->id);

        return [$refMap, new ImportRun('pub-run', $refMap), new ContentProjectTasksDataset, 'project:1', 'site:1'];
    }
}
