<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SalesReceiptNumbers
{
    public static function ready(): bool
    {
        return Schema::hasColumn('sales', 'receipt_number')
            && Schema::hasColumn('sales', 'sale_source')
            && Schema::hasColumn('sales', 'import_product_name')
            && Schema::hasTable('sales_receipt_counters');
    }

    /** Call within the normal sale's database transaction. */
    public static function nextRegular(): string
    {
        $counter = DB::table('sales_receipt_counters')->where('name', 'regular')->lockForUpdate()->first();
        if (!$counter) {
            throw new \RuntimeException('Regular receipt counter is unavailable.');
        }

        $number = (int) $counter->next_value;
        DB::table('sales_receipt_counters')->where('name', 'regular')->update(['next_value' => $number + 1]);

        return 'RC-'.str_pad((string) $number, 5, '0', STR_PAD_LEFT);
    }
}
