<?php

namespace App\Support;

use App\Models\Sale;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Schema;

final class RecordedSales
{
    /** Keep generated demonstration rows out of real-business query-builder totals. */
    public static function business(Builder|JoinClause $query, string $column = 'sales.sale_source'): Builder|JoinClause
    {
        if (Schema::hasColumn('sales', 'sale_source')) {
            $query->where(function ($source) use ($column): void {
                $source->whereNull($column)->orWhere($column, '!=', Sale::DEMO_SOURCE);
            });
        }

        return $query;
    }
}
