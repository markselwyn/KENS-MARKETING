<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class Sale extends Model
{
    use HasFactory;

    // Allow mass assignment for our simple sales form
    protected $guarded = [];

    public const DEMO_SOURCE = 'simulated_demo';
    public const DEMO_SCOPE = 'exclude_simulated_demo';

    protected static function booted(): void
    {
        static::addGlobalScope(self::DEMO_SCOPE, function (Builder $query): void {
            // The receipt migration is pending on the live database.
            if (Schema::hasColumn('sales', 'sale_source')) {
                $query->where(function (Builder $source): void {
                    $source->whereNull('sales.sale_source')
                        ->orWhere('sales.sale_source', '!=', self::DEMO_SOURCE);
                });
            }
        });
    }

    public static function demoQuery(): Builder
    {
        return static::withoutGlobalScope(self::DEMO_SCOPE)
            ->where('sales.sale_source', self::DEMO_SOURCE);
    }

    public function getReceiptReferenceAttribute(): string
    {
        return $this->receipt_number ?: 'RC-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function getHasRecordedTimeAttribute(): bool
    {
        return !in_array($this->sale_source ?? 'regular', ['historical_import', self::DEMO_SOURCE], true);
    }

    // Optional but helpful: Let Laravel know a Sale belongs to a Product
    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
