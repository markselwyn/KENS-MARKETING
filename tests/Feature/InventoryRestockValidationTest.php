<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryRestockValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_masterlist_uses_pagination_instead_of_a_vertical_scrollbar(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'is_approved' => true]);

        foreach (range(1, 11) as $number) {
            Product::create([
                'sku' => "PAGE-{$number}",
                'product_name' => "Pagination Product {$number}",
                'category' => 'Pagination',
                'unit_price' => 100,
                'in_stock' => 10,
                'reorder_point' => 2,
                'status' => 'Available',
            ]);
        }

        $this->actingAs($user)
            ->get(route('inventory.index'))
            ->assertOk()
            ->assertViewHas('products', fn ($products) => $products->perPage() === 10 && $products->lastPage() === 2)
            ->assertSee('Page <span class="text-navy-900 font-bold" id="currentPageDisplay">1</span> of <span class="text-navy-900 font-bold" id="lastPageDisplay">2</span>', false)
            ->assertDontSee('overflow-y-auto locked-table-scroll', false)
            ->assertDontSee('height: 750px', false);
    }

    public function test_inventory_promo_handoff_names_the_product_and_ten_percent_without_sending_a_price(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'is_approved' => true]);
        $product = Product::create([
            'sku' => 'PROMO-1', 'product_name' => 'Inverter Refrigerator', 'category' => 'Appliances',
            'unit_price' => '47500.00', 'in_stock' => 5, 'reorder_point' => 2, 'status' => 'Available',
        ]);

        $this->actingAs($user)->get(route('inventory.index'))->assertOk()
            ->assertSee(route('dss-insights', ['simulate_id' => $product->id, 'suggested_discount' => 10]))
            ->assertSee('Suggested Promo Price:')
            ->assertSee('42,750.00')
            ->assertSee('Potential recorded sales revenue:')
            ->assertDontSee('within 14 days');
        $this->assertSame(47500.0, (float) $product->fresh()->unit_price);
    }

    public function test_restock_quantity_uses_a_user_friendly_integer_message(): void
    {
        $user = User::factory()->create([
            'role' => 'admin',
            'is_approved' => true,
        ]);
        $product = Product::create([
            'sku' => 'TEST-001',
            'product_name' => 'Test Product',
            'category' => 'Test',
            'unit_price' => 10,
            'in_stock' => 5,
            'reorder_point' => 2,
            'status' => 'Available',
        ]);

        $this->actingAs($user)
            ->post(route('inventory.restock'), [
                'product_id' => $product->id,
                'quantity_added' => 1.5,
            ])
            ->assertSessionHasErrors([
                'quantity_added' => 'Please enter a whole number, like 1, 5, or 15. Do not use decimals.',
            ]);
    }

    public function test_oversized_restock_quantity_returns_a_friendly_error(): void
    {
        $user = User::factory()->create([
            'role' => 'admin',
            'is_approved' => true,
        ]);
        $product = Product::create([
            'sku' => 'TEST-002',
            'product_name' => 'Test Product',
            'category' => 'Test',
            'unit_price' => 10,
            'in_stock' => 5,
            'reorder_point' => 2,
            'status' => 'Available',
        ]);

        $this->actingAs($user)
            ->post(route('inventory.restock'), [
                'product_id' => $product->id,
                'quantity_added' => 999999999999,
            ])
            ->assertSessionHasErrors([
                'quantity_added' => 'That quantity is too large. Please enter a smaller number of items.',
            ]);

        $this->assertDatabaseCount('restocks', 0);
        $this->assertSame(5, $product->fresh()->in_stock);
    }

    public function test_restock_quantity_is_limited_by_the_products_current_stock(): void
    {
        $user = User::factory()->create([
            'role' => 'admin',
            'is_approved' => true,
        ]);
        $product = Product::create([
            'sku' => 'TEST-003',
            'product_name' => 'Nearly Full Product',
            'category' => 'Test',
            'unit_price' => 10,
            'in_stock' => 999995,
            'reorder_point' => 2,
            'status' => 'Available',
        ]);

        $this->actingAs($user)
            ->post(route('inventory.restock'), [
                'product_id' => $product->id,
                'quantity_added' => 10,
            ])
            ->assertSessionHasErrors([
                'quantity_added' => 'That delivery would make the total stock too large. You can add up to 5 items.',
            ]);

        $this->assertDatabaseCount('restocks', 0);
        $this->assertSame(999995, $product->fresh()->in_stock);
    }

    public function test_new_product_stock_cannot_exceed_one_million(): void
    {
        $user = User::factory()->create([
            'role' => 'admin',
            'is_approved' => true,
        ]);

        $this->actingAs($user)
            ->post(route('inventory.store'), [
                'sku' => 'TEST-004',
                'product_name' => 'Oversized Stock Product',
                'category' => 'Test',
                'unit_price' => 10,
                'in_stock' => 1000001,
                'reorder_point' => 2,
            ])
            ->assertSessionHasErrors([
                'in_stock' => 'Stock cannot be more than 1,000,000 units per product.',
            ]);

        $this->assertDatabaseMissing('products', ['sku' => 'TEST-004']);
    }

    public function test_stock_dialogs_include_all_matching_products_and_escape_quick_restock_metadata(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'is_approved' => true]);
        $payload = 'Desk "quoted" & <svg data-stock-probe onload="window.__stockXss=true"></svg>';
        $limited = [];
        foreach (range(1, 11) as $number) {
            $limited[] = $this->stockProduct('LOW-'.$number, $number === 1 ? $payload : 'Limited product '.$number, 1 + $number % 5);
        }
        $out = $this->stockProduct('OUT-1', 'Empty item', 0);
        $this->stockProduct('HEALTHY-1', 'Healthy item', 20);
        $response = $this->actingAs($user)->get(route('inventory.index'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(11, $xpath->query('//*[@id="limitedStockModal"]//*[@data-stock-row]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="outOfStockModal"]//*[@data-stock-row]')->length);
        $this->assertSame(12, $xpath->query('//*[@data-quick-restock]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-stock-probe]')->length);
        $button = $xpath->query('//*[@id="limitedStockModal"]//*[@data-product-id="'.$limited[0]->id.'"]')->item(0);
        $this->assertSame($payload, $button->getAttribute('data-product-name'));
        $this->assertFalse($button->hasAttribute('onclick'));
        $this->assertSame(1, $xpath->query('//*[@id="outOfStockModal"]//*[@data-product-id="'.$out->id.'"]')->length);
        $response->assertSee('11 items found')->assertSee('Quick Restock');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('stockRoles')]
    public function test_quick_restock_keeps_the_existing_receive_shipment_flow(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_approved' => true]);
        $product = $this->stockProduct('TARGET', 'Restock target', 0);
        $other = $this->stockProduct('OTHER', 'Other product', 2);
        $page = $this->actingAs($user)->get(route('inventory.index'))->assertOk();
        $page->assertSee('data-product-id="'.$product->id.'"', false)
            ->assertSee('action="'.route('inventory.restock').'"', false)
            ->assertSee('name="_token"', false);
        $this->post(route('inventory.restock'), [
            'product_id' => $product->id, 'quantity_added' => 8,
            'supplier' => 'Isolated Supplier', 'reference_no' => 'FIXTURE-RESTOCK',
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(8, (int) $product->fresh()->in_stock);
        $this->assertSame('Available', $product->fresh()->status);
        $this->assertSame(100.0, (float) $product->fresh()->unit_price);
        $this->assertSame(2, (int) $other->fresh()->in_stock);
        $this->assertDatabaseHas('restocks', ['product_id' => $product->id, 'quantity_added' => 8, 'reference_no' => 'FIXTURE-RESTOCK']);
        $this->assertDatabaseCount('restocks', 1);
    }

    public static function stockRoles(): array
    {
        return ['administrator' => ['admin'], 'manager' => ['manager'], 'staff' => ['staff']];
    }

    public function test_guest_cannot_submit_a_quick_restock(): void
    {
        $product = $this->stockProduct('GUEST', 'Guest restriction', 0);
        $this->post(route('inventory.restock'), ['product_id' => $product->id, 'quantity_added' => 10])
            ->assertRedirect(route('login'));
        $this->assertSame(0, (int) $product->fresh()->in_stock);
        $this->assertDatabaseCount('restocks', 0);
    }

    public function test_empty_stock_dialogs_keep_search_and_truthful_counts(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $this->actingAs($user)->get(route('inventory.index'))->assertOk()
            ->assertSee('No limited stock items found.')->assertSee('No out of stock items found.')
            ->assertSee('0 items found')->assertSee('data-stock-search', false);
    }

    public function test_export_stock_dialog_preview_with_isolated_products(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        foreach (range(1, 9) as $number) {
            $this->stockProduct('LOW-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT), 'Limited product '.$number, 1 + $number % 5);
        }
        foreach (range(1, 5) as $number) {
            $this->stockProduct('OUT-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT), 'Out of stock product '.$number, 0);
        }
        $response = $this->actingAs($user)->get(route('inventory.index'))->assertOk()
            ->assertSee('9 items found')->assertSee('5 items found');
        $directory = getenv('KENS_INVENTORY_STOCK_FIXTURE_DIR');
        if (is_string($directory) && $directory !== '') {
            $resolved = realpath($directory);
            $this->assertNotFalse($resolved);
            $this->assertStringStartsWith(realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR, $resolved.DIRECTORY_SEPARATOR);
            $path = $resolved.DIRECTORY_SEPARATOR.'inventory.html';
            $this->assertFileDoesNotExist($path);
            $handle = fopen($path, 'x');
            $this->assertNotFalse($handle);
            $this->assertSame(strlen($response->getContent()), fwrite($handle, $response->getContent()));
            fclose($handle);
        }
    }

    private function stockProduct(string $sku, string $name, int $stock): Product
    {
        return Product::create([
            'sku' => $sku, 'product_name' => $name, 'category' => 'Furniture',
            'unit_price' => 100, 'in_stock' => $stock, 'reorder_point' => 5,
            'status' => $stock === 0 ? 'Out of Stock' : ($stock <= 5 ? 'Limited Stock' : 'Available'),
        ]);
    }

    public function test_masterlist_uses_one_accessible_actions_menu_and_escaped_product_metadata(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'is_approved' => true]);
        $name = 'Chair "quoted" & <svg data-action-probe onload="window.__actionXss=true"></svg>';
        $product = $this->stockProduct('ACTIONS-1', $name, 3);
        $response = $this->actingAs($user)->get(route('inventory.index'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $triggers = $xpath->query('//table[contains(@class,"inventory-table")]//*[@data-inventory-actions]');
        $this->assertSame(1, $triggers->length);
        $trigger = $triggers->item(0);
        $this->assertSame($name, $trigger->getAttribute('data-product-name'));
        $this->assertSame((string) $product->id, $trigger->getAttribute('data-product-id'));
        $this->assertSame('3', $trigger->getAttribute('data-product-stock'));
        $this->assertSame('5', $trigger->getAttribute('data-reorder-point'));
        $this->assertSame('menu', $trigger->getAttribute('aria-haspopup'));
        $this->assertSame('false', $trigger->getAttribute('aria-expanded'));
        $this->assertFalse($trigger->hasAttribute('onclick'));
        $this->assertSame(0, $xpath->query('//*[@data-action-probe]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="inventory-product-actions-menu"]')->length);
        $this->assertSame(2, $xpath->query('//*[@id="inventory-product-actions-menu"]//*[@role="menuitem"]')->length);
        $this->assertSame(0, $xpath->query('//table[contains(@class,"inventory-table")]//button[@onclick]')->length);
        $response->assertSee('data-inventory-action="restock"', false)
            ->assertSee('data-inventory-action="edit"', false);
    }

}
