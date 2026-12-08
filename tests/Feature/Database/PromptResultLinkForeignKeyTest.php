<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Support\Database\PromptResultLinkForeignKey;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\TestDatabaseGuard;
use Tests\TestCase;

/**
 * Generate FAQ hotfix 2026-12-08: the SEO-side FK seo_prompt_result_links.prompt_result_id →
 * prompt_results must be removed on every driver, idempotently, without touching other FKs.
 *
 * Driver lane: PG_LANE=1 (PG_LANE_* env) → PostgreSQL, MYSQL_LANE=1 (MYSQL_LANE_* env) → MySQL,
 * otherwise SQLite :memory: (default suite). Lane databases must be disposable *_test names.
 */
#[Group('pgsql')]
#[Group('mysql-lane')]
final class PromptResultLinkForeignKeyTest extends TestCase
{
    private const SEO = PromptResultLinkForeignKey::CONNECTION;

    private const CORRECTIVE = 'ai-prompt/database/migrations/2026_12_08_100000_drop_cross_database_prompt_result_link_fk.php';

    private const CORE_MIGRATION = 'database/migrations/2026_09_28_120000_create_core_prompt_and_task_tables.php';

    protected function setUp(): void
    {
        parent::setUp();

        $lane = $this->laneConfig();
        if ($lane !== null) {
            Config::set('database.connections.'.self::SEO, $lane);
            DB::purge(self::SEO);
            TestDatabaseGuard::make()->assertConfiguredConnectionsAreTestSafe([self::SEO]);
        }

        $this->dropFixture();
        $schema = Schema::connection(self::SEO);
        // Stale SEO-side copy of prompt_results (real rows live on Core) + the link table exactly
        // as 2026_06_10_094500_create_seo_prompt_result_links_table builds it (subset of columns).
        $schema->create('prompt_results', function (Blueprint $table): void {
            $table->id();
        });
        $schema->create('articles', function (Blueprint $table): void {
            $table->id();
        });
        $schema->create(PromptResultLinkForeignKey::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->foreignId('prompt_result_id')->constrained('prompt_results')->cascadeOnDelete();
            $table->foreignId('article_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->string('source', 60)->default('unknown');
            $table->timestamps();
        });
        DB::connection(self::SEO)->table('articles')->insert(['id' => 471]);
    }

    protected function tearDown(): void
    {
        $this->dropFixture();
        parent::tearDown();
    }

    public function test_fk_rejects_core_prompt_result_ids_before_fix(): void
    {
        $this->expectException(QueryException::class);
        $this->insertLink(5);
    }

    public function test_corrective_migration_drops_only_the_prompt_result_fk_and_is_idempotent(): void
    {
        $expected = DB::connection(self::SEO)->getDriverName() === 'sqlite'
            ? ['']
            : ['seo_prompt_result_links_prompt_result_id_foreign'];
        self::assertSame($expected, PromptResultLinkForeignKey::find());

        $this->correctiveMigration()->up();

        self::assertSame([], PromptResultLinkForeignKey::find());
        $remaining = array_map(
            static fn (array $fk): string => strtolower((string) $fk['foreign_table']),
            Schema::connection(self::SEO)->getForeignKeys(PromptResultLinkForeignKey::TABLE),
        );
        self::assertSame(['articles'], $remaining, 'article_id FK must be kept');

        $this->insertLink(5);
        self::assertSame(1, DB::connection(self::SEO)->table(PromptResultLinkForeignKey::TABLE)->where('prompt_result_id', 5)->count());

        // Second run (already-fixed install / hot-fixed production) is a no-op.
        $this->correctiveMigration()->up();
        self::assertSame([], PromptResultLinkForeignKey::drop());
    }

    public function test_drop_is_noop_when_link_table_absent(): void
    {
        $this->dropFixture();
        self::assertSame([], PromptResultLinkForeignKey::drop());
    }

    public function test_drop_skips_unconfigured_connection(): void
    {
        self::assertSame([], PromptResultLinkForeignKey::drop('connection_that_does_not_exist'));
    }

    public function test_core_migration_step_7_has_no_mysql_only_sql_or_silent_catch(): void
    {
        $source = (string) file_get_contents(base_path(self::CORE_MIGRATION));
        $start = strpos($source, '// 7.');
        $end = strpos($source, '// 8.');
        self::assertNotFalse($start);
        self::assertNotFalse($end);
        $step7 = substr($source, $start, $end - $start);

        self::assertStringContainsString('PromptResultLinkForeignKey::drop()', $step7);
        self::assertStringNotContainsString('DATABASE()', $step7);
        self::assertStringNotContainsString('catch', $step7);
    }

    private function insertLink(int $promptResultId): void
    {
        DB::connection(self::SEO)->table(PromptResultLinkForeignKey::TABLE)->insert([
            'prompt_result_id' => $promptResultId,
            'article_id' => 471,
            'source' => 'article_faq_generate',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function correctiveMigration(): object
    {
        $path = $this->addonsRoot().'/'.self::CORRECTIVE;
        self::assertFileExists($path);

        return require $path;
    }

    private function addonsRoot(): string
    {
        foreach ([base_path('addons'), dirname(base_path()).'/omnichannel-addons', dirname(base_path()).'/seo-ops-addons'] as $candidate) {
            if (is_dir($candidate.'/ai-prompt')) {
                return $candidate;
            }
        }
        self::fail('omnichannel-addons root not found');
    }

    private function dropFixture(): void
    {
        $schema = Schema::connection(self::SEO);
        $schema->dropIfExists(PromptResultLinkForeignKey::TABLE);
        $schema->dropIfExists('articles');
        $schema->dropIfExists('prompt_results');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function laneConfig(): ?array
    {
        if (getenv('PG_LANE') === '1') {
            return [
                'driver' => 'pgsql',
                'host' => (string) getenv('PG_LANE_HOST'),
                'port' => (int) (getenv('PG_LANE_PORT') ?: 5432),
                'username' => (string) getenv('PG_LANE_USER'),
                'password' => (string) getenv('PG_LANE_PASSWORD'),
                'database' => (string) getenv('PG_LANE_SEO_DB'),
                'charset' => 'utf8',
                'prefix' => '',
                'search_path' => 'public',
                'sslmode' => 'disable',
            ];
        }
        if (getenv('MYSQL_LANE') === '1') {
            return [
                'driver' => 'mysql',
                'host' => (string) getenv('MYSQL_LANE_HOST'),
                'port' => (int) (getenv('MYSQL_LANE_PORT') ?: 3306),
                'username' => (string) getenv('MYSQL_LANE_USER'),
                'password' => (string) getenv('MYSQL_LANE_PASSWORD'),
                'database' => (string) getenv('MYSQL_LANE_SEO_DB'),
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
            ];
        }

        return null;
    }
}
