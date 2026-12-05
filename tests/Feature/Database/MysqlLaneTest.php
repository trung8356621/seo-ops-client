<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AccentInsensitiveSearchParity;
use Tests\Support\TestDatabaseGuard;
use Tests\TestCase;

/**
 * Real MySQL lane: the reference behaviour that PostgresLaneTest must match.
 * Runs only with MYSQL_LANE=1 against a throwaway mysql:8.4 (docker/lab/scripts/mysql-lane.sh).
 */
#[Group('mysql-lane')]
final class MysqlLaneTest extends TestCase
{
    use AccentInsensitiveSearchParity;

    private const SEO = 'omi_seo_ai';

    protected function setUp(): void
    {
        if (getenv('MYSQL_LANE') !== '1') {
            $this->markTestSkipped('MySQL lane disabled (set MYSQL_LANE=1 inside the lane container).');
        }
        parent::setUp();

        $base = [
            'driver' => 'mysql',
            'host' => (string) getenv('MYSQL_LANE_HOST'),
            'port' => (int) (getenv('MYSQL_LANE_PORT') ?: 3306),
            'username' => (string) getenv('MYSQL_LANE_USER'),
            'password' => (string) getenv('MYSQL_LANE_PASSWORD'),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ];
        Config::set('database.connections.mysql', $base + ['database' => (string) getenv('MYSQL_LANE_CORE_DB')]);
        Config::set('database.connections.'.self::SEO, $base + ['database' => (string) getenv('MYSQL_LANE_SEO_DB')]);
        Config::set('database.core_connection', 'mysql');
        DB::purge('mysql');
        DB::purge(self::SEO);
        TestDatabaseGuard::make()->assertConfiguredConnectionsAreTestSafe(['mysql', self::SEO]);
    }

    protected function tearDown(): void
    {
        if (getenv('MYSQL_LANE') === '1') {
            Schema::connection(self::SEO)->dropIfExists(self::SEARCH_PARITY_TABLE);
        }
        parent::tearDown();
    }

    public function test_text_search_is_accent_insensitive_with_unicode_ci(): void
    {
        $this->assertSearchParity($this->createSearchParityTable(self::SEO));
    }

    public function test_helper_keeps_mysql_sql_unchanged(): void
    {
        $sql = \App\Support\Database\AccentInsensitiveLike::where(DB::connection(self::SEO)->table('t'), 'title', '%x%')->toSql();

        $this->assertSame('select * from `t` where `title` like ?', $sql);
    }
}
