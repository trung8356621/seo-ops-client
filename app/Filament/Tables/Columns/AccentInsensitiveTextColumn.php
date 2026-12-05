<?php

declare(strict_types=1);

namespace App\Filament\Tables\Columns;

use App\Support\Database\AccentInsensitiveLike;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Expression;

use function Filament\Support\generate_search_column_expression;

/**
 * Bound in place of Filament's TextColumn (AppServiceProvider), so every ->searchable()
 * text column searches the same way on PostgreSQL as on MySQL utf8mb4_unicode_ci.
 *
 * Filament's own pgsql search is `lower(col::text) like lower(term)`: case-insensitive but
 * accent-sensitive, so "Vai Canvas Bo" missed "Vải Canvas Bố" (SEARCH-01). MySQL, custom
 * searchQuery closures and translatable attributes keep Filament's implementation.
 */
class AccentInsensitiveTextColumn extends TextColumn
{
    public function applySearchConstraint(EloquentBuilder $query, string $search, bool &$isFirst): EloquentBuilder
    {
        $connection = $query->getConnection();

        if ($this->searchQuery || $connection->getDriverName() !== 'pgsql') {
            return parent::applySearchConstraint($query, $search, $isFirst);
        }

        $model = $query->getModel();
        $translatable = $this->getLivewire()->makeFilamentTranslatableContentDriver();
        foreach ($this->getSearchColumns() as $searchColumn) {
            if ($translatable?->isAttributeTranslatable($model::class, attribute: $searchColumn)) {
                return parent::applySearchConstraint($query, $search, $isFirst);
            }
        }

        $pattern = "%{$search}%";

        foreach ($this->getSearchColumns() as $searchColumn) {
            $boolean = $isFirst ? 'and' : 'or';

            if ($this->hasRelationship($model)) {
                $expression = self::columnExpression($searchColumn, $connection);
                $query->has(
                    $this->getRelationshipName(),
                    '>=',
                    1,
                    $boolean,
                    static fn (EloquentBuilder $related): EloquentBuilder => AccentInsensitiveLike::where($related, $expression, $pattern),
                );
            } else {
                // Same JSON-path fallback as Filament: dot notation without a relationship.
                if (filled($relationshipName = $this->getRelationshipName())) {
                    $searchColumn = (string) str($relationshipName)->append('.')->append($searchColumn)->replace('.', '->');
                }

                AccentInsensitiveLike::where($query, self::columnExpression($searchColumn, $connection), $pattern, $boolean);
            }

            $isFirst = false;
        }

        return $query;
    }

    private static function columnExpression(string $column, \Illuminate\Database\Connection $connection): Expression
    {
        // Not case-forced: seo_phrase_key() lowers, and this keeps Filament's quoting/JSON handling.
        $expression = generate_search_column_expression($column, false, $connection);

        return $expression instanceof Expression ? $expression : new Expression($expression);
    }
}
