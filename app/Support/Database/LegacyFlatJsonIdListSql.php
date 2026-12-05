<?php

declare(strict_types=1);

namespace App\Support\Database;

/**
 * Matches a numeric id inside legacy article_meta.category_ids stored as a
 * flattened JSON-ish list, e.g. `[1, 2, 3]` or `1,2,3`.
 *
 * Exact list-element match (FIND_IN_SET on MySQL/MariaDB, string_to_array on
 * PostgreSQL, PG audit F18). Do not replace with substring LIKE (false positives)
 * or JSON_CONTAINS until storage is proven JSON on all rows.
 */
final class LegacyFlatJsonIdListSql
{
    /**
     * @param  string|null  $driver  explicit driver; null = driver of the omi_seo_ai connection (article_meta)
     */
    public static function contains(string $idExpression = '?', ?string $driver = null): string
    {
        if (($driver ?? SqlExpressions::driver('omi_seo_ai')) === 'pgsql') {
            return sprintf(
                "(%s)::text = ANY(string_to_array(regexp_replace(\"meta_value\", '[[:space:]\[\]]', '', 'g'), ','))",
                $idExpression,
            );
        }

        return sprintf(
            'FIND_IN_SET(%s, REPLACE(REPLACE(REPLACE(`meta_value`, " ", ""), "[", ""), "]", "")) > 0',
            $idExpression,
        );
    }
}
