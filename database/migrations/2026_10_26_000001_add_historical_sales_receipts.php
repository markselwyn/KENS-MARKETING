<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->string('receipt_number', 64)->nullable()->unique();
            $table->string('sale_source', 32)->default('regular');
            $table->string('import_product_name')->nullable();
        });

        // Legacy receipts were displayed as RC-{sales.id}; preserve those exact references.
        DB::table('sales')->orderBy('id')->select('id')->chunkById(500, function ($sales): void {
            foreach ($sales as $sale) {
                DB::table('sales')->where('id', $sale->id)->update([
                    'receipt_number' => 'RC-'.str_pad((string) $sale->id, 5, '0', STR_PAD_LEFT),
                ]);
            }
        });

        Schema::create('sales_receipt_counters', function (Blueprint $table): void {
            $table->string('name', 32)->primary();
            $table->unsignedBigInteger('next_value');
        });

        DB::table('sales_receipt_counters')->insert([
            'name' => 'regular',
            'next_value' => ((int) DB::table('sales')->max('id')) + 1,
        ]);
    }

    public function down(): void
    {
        // Preserve imported references and transactions even if a rollback is requested.
        if (DB::table('sales')->where('sale_source', '!=', 'regular')->exists()
            || DB::table('sales')->where('receipt_number', 'like', 'IMP-%')->exists()) {
            throw new RuntimeException('Historical sales exist; receipt storage cannot be rolled back safely.');
        }

        Schema::dropIfExists('sales_receipt_counters');
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropUnique(['receipt_number']);
            $table->dropColumn(['receipt_number', 'sale_source', 'import_product_name']);
        });
    }
};
