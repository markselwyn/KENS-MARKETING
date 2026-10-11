<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesLedgerSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_recent_sales_search_filters_by_customer_product_receipt_and_date(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_approved' => true]);
        $coffee = $this->product('SEARCH-COFFEE', 'Premium Coffee');
        $tea = $this->product('SEARCH-TEA', 'Green Tea');

        $matchingSale = Sale::create([
            'product_id' => $coffee->id,
            'customer_name' => 'Maria Santos',
            'quantity_sold' => 2,
            'total_amount' => 200,
            'created_at' => '2026-08-12 10:30:00',
            'updated_at' => '2026-08-12 10:30:00',
        ]);
        Sale::create([
            'product_id' => $tea->id,
            'customer_name' => 'Juan Cruz',
            'quantity_sold' => 1,
            'total_amount' => 80,
            'created_at' => '2026-08-13 11:00:00',
            'updated_at' => '2026-08-13 11:00:00',
        ]);
        Sale::create([
            'product_id' => $tea->id,
            'customer_name' => 'September Customer',
            'quantity_sold' => 1,
            'total_amount' => 80,
            'created_at' => '2026-09-01 11:00:00',
            'updated_at' => '2026-09-01 11:00:00',
        ]);

        foreach (['Maria Santos', 'Premium Coffee', '#RC-'.str_pad((string) $matchingSale->id, 5, '0', STR_PAD_LEFT), 'Aug 12, 2026', 'aug 12, 2026', 'Aug 12', '2026-08-12', '12/08/2026', 'Aug 12, 2026 10:30 AM'] as $search) {
            $this->actingAs($staff)
                ->get(route('sales.index', ['search' => $search]))
                ->assertOk()
                ->assertViewHas('recentSales', function ($sales) use ($matchingSale) {
                    return $sales->total() === 1
                        && $sales->first()->is($matchingSale);
                });
        }

        foreach (['Aug', 'august', 'August 2026'] as $monthSearch) {
            $this->actingAs($staff)
                ->get(route('sales.index', ['search' => $monthSearch]))
                ->assertOk()
                ->assertViewHas('recentSales', function ($sales) {
                    return $sales->total() === 2
                        && $sales->every(fn ($sale) => $sale->created_at->month === 8);
                });
        }
    }

    public function test_sales_search_explains_all_supported_fields(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_approved' => true]);

        $this->actingAs($staff)
            ->get(route('sales.index'))
            ->assertOk()
            ->assertSee('Search date, customer, product, or RC#...');
    }

    private function product(string $sku, string $name): Product
    {
        return Product::create([
            'sku' => $sku,
            'product_name' => $name,
            'category' => 'Search Test',
            'unit_price' => 100,
            'in_stock' => 10,
            'reorder_point' => 2,
            'status' => 'Available',
        ]);
    }
}
