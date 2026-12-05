<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Support\Database\LegacyFlatJsonIdListSql;
use App\Support\Database\SqlExpressions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Omnichannel\Addons\ContentProjects\Services\ContentProject\Operations\ContentProjectOpsMetrics;
use Omnichannel\Addons\SearchFoundation\Models\Keyword;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AccentInsensitiveSearchParity;
use Tests\Support\TestDatabaseGuard;
use Tests\TestCase;

/**
 * Real PostgreSQL lane (PG audit D). Runs only with PG_LANE=1 against databases
 * built from database/pg-baseline (see scripts/dev/pg-lane/run-pg-lane.sh).
 * Each test runs inside a rolled-back transaction.
 */
#[Group('pgsql')]
final class PostgresLaneTest extends TestCase
{
    use AccentInsensitiveSearchParity;

    private const SEO = 'omi_seo_ai';

    protected function setUp(): void
    {
        if (getenv('PG_LANE') !== '1') {
            $this->markTestSkipped('PostgreSQL lane disabled (set PG_LANE=1 inside the lane container).');
        }
        parent::setUp();

        $base = [
            'driver' => 'pgsql',
            'host' => (string) getenv('PG_LANE_HOST'),
            'port' => (int) (getenv('PG_LANE_PORT') ?: 5432),
            'username' => (string) getenv('PG_LANE_USER'),
            'password' => (string) getenv('PG_LANE_PASSWORD'),
            'charset' => 'utf8',
            'prefix' => '',
            'search_path' => 'public',
            'sslmode' => 'disable',
        ];
        Config::set('database.connections.mysql', $base + ['database' => (string) getenv('PG_LANE_CORE_DB')]);
        Config::set('database.connections.'.self::SEO, $base + ['database' => (string) getenv('PG_LANE_SEO_DB')]);
        Config::set('database.core_connection', 'mysql');
        DB::purge('mysql');
        DB::purge(self::SEO);
        TestDatabaseGuard::make()->assertConfiguredConnectionsAreTestSafe(['mysql', self::SEO]);

        DB::connection('mysql')->beginTransaction();
        DB::connection(self::SEO)->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (getenv('PG_LANE') === '1') {
            DB::connection(self::SEO)->rollBack();
            DB::connection('mysql')->rollBack();
        }
        parent::tearDown();
    }

    /**
     * SEARCH-01: unaccented search must find accented titles exactly like MySQL
     * utf8mb4_unicode_ci (same cases run in MysqlLaneTest), via the shared helper and via
     * Filament's table column search.
     */
    public function test_text_search_is_accent_insensitive_like_mysql_unicode_ci(): void
    {
        $this->assertSearchParity($this->createSearchParityTable(self::SEO));
    }

    /** Negative control: Filament's stock pgsql search reproduces SEARCH-01 on the same rows. */
    public function test_stock_filament_text_column_misses_unaccented_search_on_pgsql(): void
    {
        $model = $this->createSearchParityTable(self::SEO);
        $livewire = $this->createMock(\Filament\Tables\Contracts\HasTable::class);
        $column = new class('title') extends \Filament\Tables\Columns\TextColumn
        {
            public ?\Filament\Tables\Contracts\HasTable $testLivewire = null;

            public function getLivewire(): \Filament\Tables\Contracts\HasTable
            {
                return $this->testLivewire;
            }
        };
        $column->testLivewire = $livewire;
        $ids = static function (string $search) use ($model, $column): array {
            $query = $model->newQuery();
            foreach (explode(' ', $search) as $word) {
                $query->where(function ($q) use ($column, $word): void {
                    $isFirst = true;
                    $column->applySearchConstraint($q, $word, $isFirst);
                });
            }

            return array_map('intval', $query->orderBy('id')->pluck('id')->all());
        };

        $this->assertSame([1, 2], $ids('Vải Canvas Bố'));
        $this->assertSame([], $ids('Vai Canvas Bo'));
    }

    public function test_filament_text_column_is_bound_to_the_accent_insensitive_column(): void
    {
        $this->assertInstanceOf(
            \App\Filament\Tables\Columns\AccentInsensitiveTextColumn::class,
            \Filament\Tables\Columns\TextColumn::make('title'),
        );
    }

    public function test_keyword_identity_matches_mysql_unicode_ci_including_d_stroke(): void
    {
        $db = DB::connection(self::SEO);
        $db->table('keywords')->insert([['phrase' => 'Cà phê sữa đá'], ['phrase' => 'đường phố']]);

        // Case, accents and NFC/NFD are folded, like utf8mb4_unicode_ci.
        foreach (['cà phê sữa đá', 'CA PHE SUA ĐA', 'ca phe sua đa', \Normalizer::normalize('Cà phê sữa đá', \Normalizer::FORM_D)] as $probe) {
            $this->assertSame(1, Keyword::query()->wherePhraseIdentity($probe)->count(), $probe);
        }
        // đ and d stay distinct (MySQL unicode_ci: đ ≠ d).
        $this->assertSame(0, Keyword::query()->wherePhraseIdentity('duong pho')->count());
        $this->assertSame(0, Keyword::query()->wherePhraseIdentity('ca phe sua da')->count());
        $this->assertSame(1, Keyword::query()->wherePhraseIdentity('ĐƯỜNG PHỐ')->count());

        // Unique index enforces the same identity; the d variant is a different keyword.
        $db->table('keywords')->insert(['phrase' => 'duong pho']);
        $db->statement('SAVEPOINT dup');
        try {
            $db->table('keywords')->insert(['phrase' => 'ĐƯỜNG PHỐ']);
            $this->fail('Duplicate keyword identity was accepted.');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame('23505', (string) $e->getCode());
            $db->statement('ROLLBACK TO SAVEPOINT dup');
        }

        $plan = implode("\n", array_map(static fn ($r): string => (string) array_values((array) $r)[0],
            $db->select("EXPLAIN SELECT id FROM keywords WHERE seo_phrase_key(phrase) = seo_phrase_key('x')")));
        $this->assertStringContainsString('keywords_phrase_unique', $plan);
    }

    public function test_json_cast_and_aggregate_helpers(): void
    {
        $db = DB::connection(self::SEO);
        $c = self::SEO;
        $row = $db->selectOne(
            'SELECT SUM('.SqlExpressions::castUnsigned(SqlExpressions::jsonText('u', 'prompt_tokens', $c), $c).') AS p, '
            .'SUM('.SqlExpressions::castDecimal(SqlExpressions::jsonText('u', 'estimated_cost', $c), 14, 6, $c).') AS cost, '
            .SqlExpressions::groupConcat(SqlExpressions::jsonText('u', 'model', $c), $c).' AS models '
            ."FROM (VALUES ('{\"prompt_tokens\":10,\"estimated_cost\":0.5,\"model\":\"a\"}'), ('{\"prompt_tokens\":\"x\",\"estimated_cost\":1.25,\"model\":\"b\"}'), ('{}')) AS t(u)"
        );
        $this->assertSame(10, (int) $row->p);
        $this->assertEqualsWithDelta(1.75, (float) $row->cost, 0.000001);
        $this->assertSame('a,b', (string) $row->models);

        $ms = $db->selectOne('SELECT '.SqlExpressions::millisBetween("TIMESTAMP '2026-01-01 00:00:00'", "TIMESTAMP '2026-01-01 00:00:01.5'", $c).' AS ms');
        $this->assertEqualsWithDelta(1500.0, (float) $ms->ms, 0.001);

        $recent = $db->selectOne('SELECT (LOCALTIMESTAMP - interval \'5 minutes\') >= '.SqlExpressions::minutesAgo(10, $c).' AS ok');
        $this->assertTrue((bool) $recent->ok);
    }

    public function test_json_contains_skips_invalid_json_and_text_id_joins(): void
    {
        $db = DB::connection(self::SEO);
        $keywordId = (int) $db->table('keywords')->insertGetId(['phrase' => 'json probe']);
        $brokenId = (int) $db->table('keywords')->insertGetId(['phrase' => 'json probe broken']);
        $db->table('keyword_meta')->insert([
            ['keyword_id' => $keywordId, 'meta_key' => 'tags', 'meta_value' => '[3,7]'],
            ['keyword_id' => $brokenId, 'meta_key' => 'tags', 'meta_value' => 'not json'],
            ['keyword_id' => $keywordId, 'meta_key' => 'main_article_id', 'meta_value' => 'abc'],
        ]);

        $match = $db->table('keyword_meta')->whereIn('keyword_id', [$keywordId, $brokenId])->whereRaw(SqlExpressions::jsonContains('meta_value', self::SEO), [json_encode(7)])->count();
        $this->assertSame(1, $match);
        $this->assertSame(1, Keyword::query()->whereKey($keywordId)->whereHasAnyTagId([7])->count());
        $this->assertSame(0, Keyword::query()->whereKey($keywordId)->whereHasAnyTagId([4])->count());

        // bigint = text without operator error; non-numeric text never matches.
        $join = $db->table('keywords as k')
            ->join('keyword_meta as km', fn ($j) => $j->whereRaw(SqlExpressions::idEqualsText('k.id', 'km.meta_value', self::SEO)))
            ->where('km.keyword_id', $keywordId)->count();
        $this->assertSame(0, $join);

        $legacy = $db->selectOne('SELECT '.str_replace('"meta_value"', 'v', LegacyFlatJsonIdListSql::contains('?')).' AS hit FROM (VALUES (\'[1, 12, 3]\')) AS t(v)', [12]);
        $this->assertTrue((bool) $legacy->hit);
        $miss = $db->selectOne('SELECT '.str_replace('"meta_value"', 'v', LegacyFlatJsonIdListSql::contains('?')).' AS hit FROM (VALUES (\'[1, 12, 3]\')) AS t(v)', [2]);
        $this->assertFalse((bool) $miss->hit);
    }

    public function test_ops_metrics_atomic_increment_uses_on_conflict(): void
    {
        $metrics = new ContentProjectOpsMetrics;
        $metrics->increment('pg_lane_probe', 2, 5, 9);
        $metrics->increment('pg_lane_probe', 3, 5, 9);

        $value = DB::connection(self::SEO)->table('seo_content_project_ops_metrics')
            ->where('metric_key', 'pg_lane_probe')->where('site_id', 5)->where('project_id', 9)->value('value');
        $this->assertSame(5, (int) $value);
    }

    public function test_semantic_tag_boundary_lookup_matches_stored_case_like_mysql(): void
    {
        DB::connection(self::SEO)->table('keywords')->insert([['phrase' => 'Balo Túi Xách Lane'], ['phrase' => 'vải canvas lane']]);

        $found = \Omnichannel\Addons\Content\Services\InternalLink\SemanticTag\ArticleTagCandidateExtractor::globalKeywordKeys(
            ['balo túi xách lane', 'vải canvas lane', 'không tồn tại lane']
        );

        $this->assertSame(['balo túi xách lane' => true, 'vải canvas lane' => true], $found);
    }

    public function test_pg_migrate_applies_post_baseline_migrations_and_refuses_mysql_only_sql(): void
    {
        $dir = sys_get_temp_dir().'/pg-migrate-lane-'.bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            file_put_contents($dir.'/2099_01_01_000000_create_pg_migrate_probe.php', <<<'PHP'
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::create('pg_migrate_probe', function (Blueprint $t): void { $t->id(); $t->unsignedInteger('n')->default(0); }); }
    public function down(): void { Schema::dropIfExists('pg_migrate_probe'); }
};
PHP);
            // Artisan::call, not $this->artisan(): the test helper swaps console output, which hides the
            // nested --pretend output from the scan (the command then refuses — covered below).
            $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('seo-ops:pg-migrate', ['--connection' => [self::SEO], '--path' => [$dir]]));
            $this->assertTrue(\Illuminate\Support\Facades\Schema::connection(self::SEO)->hasTable('pg_migrate_probe'));
            $this->assertSame(1, DB::connection(self::SEO)->table('migrations')->where('migration', '2099_01_01_000000_create_pg_migrate_probe')->count());

            file_put_contents($dir.'/2099_01_02_000000_mysql_only_probe.php', <<<'PHP'
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void { DB::statement('ALTER TABLE `pg_migrate_probe` ADD `x` INT UNSIGNED'); }
};
PHP);
            $this->assertSame(1, \Illuminate\Support\Facades\Artisan::call('seo-ops:pg-migrate', ['--connection' => [self::SEO], '--path' => [$dir]]));
            $this->assertSame(0, DB::connection(self::SEO)->table('migrations')->where('migration', '2099_01_02_000000_mysql_only_probe')->count());
            $this->assertFalse(\Illuminate\Support\Facades\Schema::connection(self::SEO)->hasColumn('pg_migrate_probe', 'x'));

            // Fail closed when the dry run output cannot be captured (test helper output swap).
            $this->assertSame(1, $this->artisan('seo-ops:pg-migrate', ['--connection' => [self::SEO], '--path' => [$dir]])->run());
            $this->assertFalse(\Illuminate\Support\Facades\Schema::connection(self::SEO)->hasColumn('pg_migrate_probe', 'x'));
        } finally {
            array_map('unlink', glob($dir.'/*.php') ?: []);
            rmdir($dir);
        }
    }

    public function test_keyword_word_count_filter_and_anchor_audit_scope_run_on_pgsql(): void
    {
        // Were MySQL-only (backtick identifiers + CHAR(); "" string literals): 500 on /seo/keywords/anchor-audit.
        DB::connection(self::SEO)->table('keywords')->insert([['phrase' => "hai\ttừ lane"], ['phrase' => 'đơnlane']]);
        $phrases = \Omnichannel\Addons\SearchIntelligence\Filament\Resources\KeywordResource::applyMinimumKeywordWordCount(
            Keyword::query()->where('phrase', 'like', '%lane')
        )->pluck('phrase')->all();
        $this->assertCount(1, $phrases);
        $this->assertStringStartsWith('hai', $phrases[0]);

        $audit = \Omnichannel\Addons\Seo\Support\AnchorTextAuditCriteria::applyNeedsAuditScope(
            \Omnichannel\Addons\SearchFoundation\Models\SeoLinkMap::query()
        );
        $this->assertIsInt($audit->count());
    }

    public function test_keyword_main_articles_relation_joins_text_meta_value_on_pgsql(): void
    {
        // keyword_meta.meta_value is text: the BelongsToMany join was bigint = text (500 on /seo/keywords/focus).
        $db = DB::connection(self::SEO);
        $articleId = (int) $db->table('articles')->insertGetId(['site_id' => 1, 'title' => 'Lane focus article']);
        $keywordId = (int) $db->table('keywords')->insertGetId(['phrase' => 'focus lane phrase']);
        $otherId = (int) $db->table('keywords')->insertGetId(['phrase' => 'focus lane other']);
        $db->table('keyword_meta')->insert([
            ['keyword_id' => $keywordId, 'meta_key' => 'main_article_id', 'meta_value' => (string) $articleId],
            ['keyword_id' => $otherId, 'meta_key' => 'main_article_id', 'meta_value' => 'not-a-number'],
        ]);

        $counts = Keyword::query()->whereIn('id', [$keywordId, $otherId])->withCount('mainArticles')->pluck('main_articles_count', 'id')->all();
        $this->assertSame([$keywordId => 1, $otherId => 0], array_map('intval', $counts) + [], var_export($counts, true));
        $this->assertSame([$keywordId], Keyword::query()->whereIn('id', [$keywordId, $otherId])->whereHas('mainArticles')->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([$articleId], Keyword::query()->findOrFail($keywordId)->mainArticles()->pluck('articles.id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([$articleId], Keyword::query()->with('mainArticles')->findOrFail($keywordId)->mainArticles->pluck('id')->map(fn ($v) => (int) $v)->all());

        // Site scopes compare keyword_meta.meta_value (text) with article ids (text = bigint, 500 on keyword relationships).
        $this->assertTrue(Keyword::query()->forSite(1)->whereKey($keywordId)->exists());
        $this->assertFalse(Keyword::query()->forSite(1)->whereKey($otherId)->exists());
        $this->assertTrue(Keyword::query()->forSites([1, 2])->whereKey($keywordId)->exists());

        // Dictionary list state: focus article = COALESCE(meta_value) subquery (bigint = text, 500 on /seo/keywords).
        $row = app(\Omnichannel\Addons\SearchIntelligence\Support\KeywordWorkspace\KeywordDictionaryQuery::class)
            ->withListState(Keyword::query()->whereKey($keywordId), 1)->first();
        $this->assertSame(1, (int) $row->focus_article_count);
    }

    public function test_topic_list_topical_share_sort_runs_on_pgsql(): void
    {
        // Was ORDER BY CASE WHEN mcp_excluded = 1 ... eligible_article_count_sort (boolean = integer,
        // then an output alias inside an ORDER BY expression): 500 on /seo/keywords/clusters.
        $db = DB::connection(self::SEO);
        if (! \Illuminate\Support\Facades\Schema::connection(self::SEO)->hasColumn('seo_topics', 'mcp_excluded')) {
            $this->markTestSkipped('seo_topics.mcp_excluded not in this baseline.');
        }
        $db->table('seo_topics')->insert([
            ['site_id' => 1, 'name' => 'Lane topic A', 'mcp_excluded' => false],
            ['site_id' => 1, 'name' => 'Lane topic B', 'mcp_excluded' => true],
        ]);
        $list = app(\Omnichannel\Addons\SearchIntelligence\Services\Topic\TopicListQuery::class);
        foreach (['topical_share_desc', 'topical_share_asc', 'articles_desc', 'name_asc'] as $sort) {
            $names = collect($list->paginate(1, ['sort' => $sort])->items())->pluck('name')->filter(fn ($n) => str_starts_with((string) $n, 'Lane topic'))->values()->all();
            $this->assertEqualsCanonicalizing(['Lane topic A', 'Lane topic B'], $names, $sort);
        }
    }

    public function test_installer_probe_reaches_pgsql_core_without_a_port_setting(): void
    {
        // The installer probe built a MySQL DSN for every driver: a PG install was never
        // detected as INSTALLED (and with installed.lock it reported DATABASE_UNAVAILABLE).
        $config = config('database.connections.mysql');
        unset($config['port']);
        Config::set('database.connections.mysql', $config);

        $this->assertTrue((new \App\Core\Installation\InstallationStateManager(sys_get_temp_dir().'/pg-lane-installer-'.getmypid()))->probeDatabaseReachable());
    }

    public function test_notification_json_path_on_core_baseline(): void
    {
        $core = DB::connection('mysql');
        $core->table('notifications')->insert([
            'id' => '00000000-0000-0000-0000-000000000001',
            'type' => 'probe',
            'notifiable_type' => 'user',
            'notifiable_id' => 1,
            'data' => json_encode(['dedup_key' => 'k-1', 'title' => 'x']),
        ]);
        $this->assertSame(1, $core->table('notifications')->where('data->dedup_key', 'k-1')->count());
    }
}
