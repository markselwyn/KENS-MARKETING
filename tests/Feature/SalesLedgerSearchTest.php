<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Support\SalesReceiptNumbers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesLedgerSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_imported_product_name_and_receipt_open_the_matching_ledger_row(): void
    {
        $this->assertTrue(SalesReceiptNumbers::ready());
        $staff = User::factory()->create(['role' => 'staff', 'is_approved' => true]);
        $product = $this->product('CURRENT-CHAIR', 'Current Inventory Name');
        $sale = Sale::create([
            'product_id' => $product->id, 'customer_name' => 'Historical import',
            'receipt_number' => 'IMP-0655', 'sale_source' => 'historical_import',
            'import_product_name' => 'Original Chair Name', 'quantity_sold' => 2,
            'total_amount' => 3500, 'created_at' => '2026-06-01 00:00:00',
        ]);

        foreach (['IMP-0655', 'Original Chair Name'] as $search) {
            $this->actingAs($staff)->get(route('sales.index', ['search' => $search]))
                ->assertOk()->assertViewHas('recentSales', fn ($sales) =>
                    $sales->total() === 1 && $sales->first()->is($sale));
        }
    }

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

#[\PHPUnit\Framework\Attributes\DataProvider('ledgerRecordCounts')]
    public function test_sales_ledger_pages_five_records_in_stable_order(int $recordCount): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_approved' => true]);
        $product = $this->product('PAGE-COFFEE', 'Pagination Coffee');
        $ids = [];

        // Identical timestamps exercise the deterministic secondary ordering.
        for ($index = 0; $index < $recordCount; $index++) {
            $ids[] = Sale::create([
                'product_id' => $product->id,
                'customer_name' => 'Pagination Customer',
                'quantity_sold' => 1,
                'total_amount' => 100,
                'created_at' => '2026-08-12 10:30:00',
                'updated_at' => '2026-08-12 10:30:00',
            ])->id;
        }

        $expected = array_reverse($ids);
        $lastPage = max(1, (int) ceil($recordCount / 5));
        $seen = [];
        $url = route('sales.index');
        $last = null;

        for ($page = 1; $page <= $lastPage; $page++) {
            $response = $this->actingAs($staff)->get($url)->assertOk();
            $sales = $response->viewData('recentSales');
            $this->assertSame(5, $sales->perPage());
            $this->assertSame($recordCount, $sales->total());
            $this->assertSame($lastPage, $sales->lastPage());
            $this->assertSame($page, $sales->currentPage());
            $this->assertSame(array_slice($expected, ($page - 1) * 5, 5), $sales->getCollection()->modelKeys());
            $seen = array_merge($seen, $sales->getCollection()->modelKeys());

            $this->assertSame($page > 1, $sales->previousPageUrl() !== null);
            $this->assertSame($page < $lastPage, $sales->nextPageUrl() !== null);
            $url = $sales->nextPageUrl();
            $last = $sales;
        }

        $this->assertSame($expected, $seen);
        $this->assertCount(count($seen), array_unique($seen));

        for ($page = $lastPage - 1; $page >= 1; $page--) {
            $sales = $this->actingAs($staff)->get($last->previousPageUrl())
                ->assertOk()->viewData('recentSales');
            $this->assertSame($page, $sales->currentPage());
            $this->assertSame(array_slice($expected, ($page - 1) * 5, 5), $sales->getCollection()->modelKeys());
            $last = $sales;
        }
    }

    public static function ledgerRecordCounts(): array
    {
        return [
            'empty' => [0],
            'partial page' => [4],
            'exactly five' => [5],
            'second page' => [6],
            'two full pages' => [10],
            'third page' => [11],
            'multiple remaining records' => [16],
        ];
    }

    public function test_sales_search_preserves_its_filter_across_next_and_previous_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $matching = $this->product('PAGE-MATCH', 'Filtered Coffee');
        $other = $this->product('PAGE-OTHER', 'Unrelated Tea');
        $ids = [];

        for ($index = 0; $index < 20; $index++) {
            $isMatch = $index < 16;
            $sale = Sale::create([
                'product_id' => $isMatch ? $matching->id : $other->id,
                'customer_name' => $isMatch ? 'Matching Customer' : 'Other Customer',
                'quantity_sold' => 1,
                'total_amount' => 100,
                'created_at' => '2026-08-12 10:30:00',
                'updated_at' => '2026-08-12 10:30:00',
            ]);
            if ($isMatch) {
                $ids[] = $sale->id;
            }
        }

        $expected = array_reverse($ids);
        $seen = [];
        $url = route('sales.index', ['search' => 'Filtered Coffee']);
        $lastPage = (int) ceil(count($expected) / 5);
        $last = null;

        for ($page = 1; $page <= $lastPage; $page++) {
            $sales = $this->actingAs($admin)->get($url)->assertOk()->viewData('recentSales');
            $this->assertSame(5, $sales->perPage());
            $this->assertSame(16, $sales->total());
            $this->assertSame($lastPage, $sales->lastPage());
            $this->assertSame(array_slice($expected, ($page - 1) * 5, 5), $sales->getCollection()->modelKeys());
            $seen = array_merge($seen, $sales->getCollection()->modelKeys());

            foreach (array_filter([$sales->previousPageUrl(), $sales->nextPageUrl()]) as $link) {
                parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
                $this->assertSame('Filtered Coffee', $query['search']);
            }
            $url = $sales->nextPageUrl();
            $last = $sales;
        }

        $this->assertNull($last->nextPageUrl());
        $this->assertSame($expected, $seen);
        $this->assertCount(16, array_unique($seen));

        for ($page = $lastPage - 1; $page >= 1; $page--) {
            $sales = $this->actingAs($admin)->get($last->previousPageUrl())
                ->assertOk()->viewData('recentSales');
            $this->assertSame($page, $sales->currentPage());
            $this->assertSame(16, $sales->total());
            $this->assertSame(array_slice($expected, ($page - 1) * 5, 5), $sales->getCollection()->modelKeys());
            $last = $sales;
        }
        $this->assertNull($last->previousPageUrl());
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
