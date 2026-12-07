<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Restock;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HistoricalProductProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $sku): Product
    {
        return Product::create([
            'sku' => $sku, 'product_name' => $sku, 'category' => 'Test',
            'unit_price' => 100, 'in_stock' => 4, 'reorder_point' => 2, 'status' => 'Available',
        ]);
    }

    public function test_sales_and_demo_sales_block_product_deletion_without_changing_history(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_approved' => true]));
        foreach (['regular', Sale::DEMO_SOURCE] as $source) {
            $product = $this->product('SALE-'.$source);
            $sale = Sale::create([
                'product_id' => $product->id, 'receipt_number' => $source === 'regular' ? 'RC-00010' : 'IMP-0010',
                'sale_source' => $source, 'quantity_sold' => 1, 'total_amount' => 100,
            ]);
            $this->post(route('inventory.delete'), ['id' => $product->id])
                ->assertRedirect(route('inventory.index'))->assertSessionHasErrors('delete');
            $this->assertNotNull($product->fresh());
            $this->assertSame(1, DB::table('sales')->where('id', $sale->id)->count());
        }
    }

    public function test_restock_blocks_deletion_and_unlinked_product_can_still_be_deleted(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_approved' => true]));
        $linked = $this->product('RESTOCK-1');
        $restock = Restock::create(['product_id' => $linked->id, 'quantity_added' => 3, 'supplier' => 'Test']);
        $this->post(route('inventory.delete'), ['id' => $linked->id])
            ->assertRedirect(route('inventory.index'))->assertSessionHasErrors('delete');
        $this->assertNotNull($linked->fresh());
        $this->assertSame(1, DB::table('restocks')->where('id', $restock->id)->count());

        $free = $this->product('FREE-1');
        $this->post(route('inventory.delete'), ['id' => $free->id])
            ->assertRedirect(route('inventory.index'))->assertSessionHas('success');
        $this->assertNull($free->fresh());
    }

    public function test_restrictive_foreign_keys_are_present_in_isolated_sqlite_schema(): void
    {
        foreach (['sales', 'restocks'] as $table) {
            $foreign = collect(DB::select("PRAGMA foreign_key_list({$table})"))
                ->first(fn ($row) => $row->from === 'product_id');
            $this->assertNotNull($foreign);
            $this->assertSame('RESTRICT', strtoupper($foreign->on_delete));
        }
    }

    public function test_database_rejects_direct_deletion_of_linked_products(): void
    {
        $saleProduct = $this->product('FK-SALE');
        $restockProduct = $this->product('FK-RESTOCK');
        $sale = Sale::create(['product_id' => $saleProduct->id, 'quantity_sold' => 1, 'total_amount' => 100]);
        $restock = Restock::create(['product_id' => $restockProduct->id, 'quantity_added' => 1]);

        foreach ([$saleProduct, $restockProduct] as $product) {
            try {
                DB::table('products')->where('id', $product->id)->delete();
                $this->fail('A linked product was deleted despite a restrictive foreign key.');
            } catch (\Illuminate\Database\QueryException) {
                $this->assertNotNull($product->fresh());
            }
        }
        $this->assertSame(1, DB::table('sales')->where('id', $sale->id)->count());
        $this->assertSame(1, DB::table('restocks')->where('id', $restock->id)->count());
    }
}
