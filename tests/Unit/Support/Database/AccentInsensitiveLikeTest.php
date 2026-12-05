<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Database;

use App\Filament\Tables\Columns\AccentInsensitiveTextColumn;
use App\Support\Database\AccentInsensitiveLike;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\PostgresConnection;
use Tests\TestCase;

/**
 * SQL shape of the SEARCH-01 fix; the behaviour itself is proven on real engines by
 * MysqlLaneTest and PostgresLaneTest (shared parity cases).
 */
final class AccentInsensitiveLikeTest extends TestCase
{
    public function test_mysql_sql_is_unchanged_plain_like(): void
    {
        $query = $this->mysql()->table('articles');
        AccentInsensitiveLike::where($query, 'articles.title', '%vai%');
        AccentInsensitiveLike::orWhere($query, AccentInsensitiveLike::raw('LOWER(phrase)'), '%bo%');

        self::assertSame('select * from `articles` where `articles`.`title` like ? or LOWER(phrase) like ?', $query->toSql());
        self::assertSame(['%vai%', '%bo%'], $query->getBindings());
    }

    public function test_pgsql_folds_both_sides_with_seo_phrase_key(): void
    {
        $query = $this->pgsql()->table('articles');
        AccentInsensitiveLike::where($query, 'articles.title', '%Vai%');
        AccentInsensitiveLike::where($query, 'slug', '%x%', 'or', true);

        self::assertSame(
            'select * from "articles" where seo_phrase_key(("articles"."title")::text) like seo_phrase_key(?) '
            .'or seo_phrase_key(("slug")::text) not like seo_phrase_key(?)',
            $query->toSql(),
        );
    }

    public function test_custom_escape_character_is_kept_on_both_drivers(): void
    {
        $mysql = AccentInsensitiveLike::where($this->mysql()->table('keywords'), 'phrase', '%a!%%', escape: '!');
        $pgsql = AccentInsensitiveLike::where($this->pgsql()->table('keywords'), 'phrase', '%a!%%', escape: '!');

        self::assertStringEndsWith("`phrase` like ? ESCAPE '!'", $mysql->toSql());
        self::assertStringEndsWith("like seo_phrase_key(?) ESCAPE '!'", $pgsql->toSql());
    }

    public function test_quote_or_backslash_escape_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        AccentInsensitiveLike::where($this->mysql()->table('t'), 'c', '%x%', escape: '\\');
    }

    public function test_filament_text_column_resolves_to_the_accent_insensitive_column(): void
    {
        self::assertInstanceOf(AccentInsensitiveTextColumn::class, TextColumn::make('title'));
    }

    private function mysql(): MySqlConnection
    {
        return new MySqlConnection(static fn () => null, 'x_test', '', ['driver' => 'mysql', 'name' => 'mysql_shape']);
    }

    private function pgsql(): PostgresConnection
    {
        return new PostgresConnection(static fn () => null, 'x_test', '', ['driver' => 'pgsql', 'name' => 'pgsql_shape']);
    }
}
