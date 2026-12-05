<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Filament\Tables\Columns\AccentInsensitiveTextColumn;
use App\Support\Database\AccentInsensitiveLike;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEARCH-01 regression: identical expectations on real MySQL (utf8mb4_unicode_ci) and real
 * PostgreSQL. Used by MysqlLaneTest and PostgresLaneTest, so a driver may only pass by
 * returning exactly what the other one returns.
 */
trait AccentInsensitiveSearchParity
{
    protected const SEARCH_PARITY_TABLE = 'search_parity_items';

    /** @var array<int, string> */
    protected const SEARCH_PARITY_ROWS = [
        1 => 'Vải Canvas Bố',
        2 => 'So Sánh Hiệu Suất Và Độ Bền Của Vải Canvas Bố So Với Vải Sợi Tổng Hợp',
        3 => 'Đường phố',
        4 => 'duong pho',
        5 => 'Cà phê sữa đá',
        6 => 'Balo laptop chống sốc',
    ];

    /**
     * @return array<string, array{0: string, 1: list<int>}>
     */
    protected function searchParityCases(): array
    {
        return [
            'accented phrase' => ['Vải Canvas Bố', [1, 2]],
            'unaccented phrase (SEARCH-01)' => ['Vai Canvas Bo', [1, 2]],
            'lowercase unaccented' => ['vai canvas bo', [1, 2]],
            'ascii control token' => ['Canvas', [1, 2]],
            'd stays distinct from đ' => ['duong', [4]],
            'đ accented' => ['đường', [3]],
            'đ uppercase' => ['ĐƯỜNG PHỐ', [3]],
            'uppercase accented' => ['CÀ PHÊ', [5]],
            'unaccented multi word' => ['ca phe sua', [5]],
            'partial unaccented word' => ['chong soc', [6]],
            'no match' => ['khong ton tai', []],
        ];
    }

    protected function createSearchParityTable(string $connection): Model
    {
        $schema = Schema::connection($connection);
        $schema->dropIfExists(self::SEARCH_PARITY_TABLE);
        $schema->create(self::SEARCH_PARITY_TABLE, function (Blueprint $table): void {
            // Same column definition the app uses on MySQL (config/database.php collation).
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->unsignedInteger('id')->primary();
            $table->string('title');
        });

        $model = new class extends Model
        {
            protected $table = 'search_parity_items';

            public $timestamps = false;

            public $incrementing = false;

            protected $guarded = [];
        };
        $model->setConnection($connection);

        foreach (self::SEARCH_PARITY_ROWS as $id => $title) {
            $model->newQuery()->insert(['id' => $id, 'title' => $title]);
        }

        return $model;
    }

    protected function assertSearchParity(Model $model): void
    {
        $livewire = $this->createMock(HasTable::class);
        $livewire->method('makeFilamentTranslatableContentDriver')->willReturn(null);
        $column = new class('title') extends AccentInsensitiveTextColumn
        {
            public ?HasTable $testLivewire = null;

            public function getLivewire(): HasTable
            {
                return $this->testLivewire;
            }
        };
        $column->testLivewire = $livewire;

        $cases = $this->searchParityCases();
        // Decomposed (NFD) input is the one known difference: MySQL LIKE compares character by
        // character, so "a" + U+0309 never matches "ả" there, while seo_phrase_key() strips the
        // mark on PostgreSQL. PostgreSQL may return more here, never fewer.
        $cases['decomposed (NFD) input, driver-specific'] = [
            (string) \Normalizer::normalize('Vải Canvas', \Normalizer::FORM_D),
            $model->getConnection()->getDriverName() === 'mysql' ? [] : [1, 2],
        ];

        foreach ($cases as $label => [$search, $expected]) {
            // Shared helper: every word must match (AND), like the custom search services.
            $helper = $model->newQuery();
            foreach (preg_split('/\s+/u', trim($search)) ?: [] as $word) {
                AccentInsensitiveLike::where($helper, 'title', '%'.$word.'%');
            }
            self::assertSame($expected, $this->searchParityIds($helper), "helper: {$label}");

            // Filament table search: one where-group per word, as CanSearchRecords does.
            $filament = $model->newQuery();
            foreach (preg_split('/\s+/u', trim($search)) ?: [] as $word) {
                $filament->where(function (Builder $query) use ($column, $word): void {
                    $isFirst = true;
                    $column->applySearchConstraint($query, $word, $isFirst);
                });
            }
            self::assertSame($expected, $this->searchParityIds($filament), "filament column: {$label}");
        }
    }

    /**
     * @return list<int>
     */
    private function searchParityIds(Builder $query): array
    {
        return array_map('intval', $query->orderBy('id')->pluck('id')->all());
    }
}
