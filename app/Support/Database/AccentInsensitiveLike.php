<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression as RawExpression;

/**
 * Text-search LIKE with MySQL utf8mb4_unicode_ci semantics on every driver.
 *
 * On MySQL the column collation already folds case and accents ("Vai Canvas Bo" finds
 * "Vải Canvas Bố"; đ stays distinct from d), so the SQL is left exactly as before.
 * PostgreSQL LIKE is case- and accent-sensitive; there both sides go through
 * seo_phrase_key() (lower + NFD + strip U+0300–U+036F, defined in every PG baseline),
 * which is the same folding the keyword identity already uses.
 *
 * Use it for searches over human text (titles, phrases, names, alt text). Machine tokens
 * (job payloads, meta_key prefixes, JSON fragments, URLs) keep plain LIKE.
 */
final class AccentInsensitiveLike
{
    /**
     * @template T of EloquentBuilder|QueryBuilder
     *
     * @param  T  $query
     * @param  string|Expression  $column  column name (wrapped by the grammar) or a raw SQL expression
     * @param  string  $pattern  LIKE pattern including any % / _ wildcards
     * @return T
     */
    public static function where(EloquentBuilder|QueryBuilder $query, string|Expression $column, string $pattern, string $boolean = 'and', bool $not = false, ?string $escape = null): EloquentBuilder|QueryBuilder
    {
        $connection = $query->getConnection();
        $operator = $not ? 'not like' : 'like';

        if ($connection->getDriverName() !== 'pgsql') {
            if ($escape === null) {
                return $query->where($column, $operator, $pattern, $boolean);
            }

            $sql = $connection->getQueryGrammar()->wrap($column);

            return $query->whereRaw("{$sql} {$operator} ? ESCAPE ".self::quoteEscape($escape), [$pattern], $boolean);
        }

        return $query->whereRaw(self::pgsqlPredicate($connection->getQueryGrammar()->wrap($column), $operator, $escape), [$pattern], $boolean);
    }

    /**
     * @template T of EloquentBuilder|QueryBuilder
     *
     * @param  T  $query
     * @return T
     */
    public static function orWhere(EloquentBuilder|QueryBuilder $query, string|Expression $column, string $pattern, ?string $escape = null): EloquentBuilder|QueryBuilder
    {
        return self::where($query, $column, $pattern, 'or', false, $escape);
    }

    /**
     * Raw SQL expression variant, e.g. AccentInsensitiveLike::where($q, self::raw('LOWER(phrase)'), $like).
     */
    public static function raw(string $sql): Expression
    {
        return new RawExpression($sql);
    }

    /**
     * The PostgreSQL predicate, exposed for callers that build SQL strings directly.
     */
    public static function pgsqlPredicate(string $sqlExpression, string $operator = 'like', ?string $escape = null): string
    {
        $operator = strtolower($operator) === 'not like' ? 'not like' : 'like';
        $escapeSql = $escape === null ? '' : ' ESCAPE '.self::quoteEscape($escape);

        return "seo_phrase_key(({$sqlExpression})::text) {$operator} seo_phrase_key(?){$escapeSql}";
    }

    private static function quoteEscape(string $escape): string
    {
        // Backslash is already the default escape on both drivers (pass null); as a literal
        // it would need driver-specific quoting ('\' is an open string on MySQL).
        if (mb_strlen($escape) !== 1 || $escape === "'" || $escape === '\\') {
            throw new \InvalidArgumentException('LIKE escape must be one character other than a quote or backslash (omit it for the default backslash).');
        }

        return "'{$escape}'";
    }
}
