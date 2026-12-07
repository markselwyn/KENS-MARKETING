<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesPeakTracerTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_and_weekly_peak_tracer_data_use_correct_time_buckets(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-19 14:00:00'));

        $user = User::factory()->create(['role' => 'staff', 'is_approved' => true]);
        $product = Product::create([
            'sku' => 'PEAK-001',
            'product_name' => 'Peak Test Product',
            'category' => 'Test',
            'unit_price' => 10,
            'in_stock' => 100,
            'reorder_point' => 5,
            'status' => 'Healthy',
        ]);

        $weekStart = Carbon::now()->startOfWeek();
        foreach ([100, 200, 300, 400, 500, 600, 700] as $dayIndex => $amount) {
            Sale::create([
                'product_id' => $product->id,
                'customer_name' => 'Walk-in',
                'quantity_sold' => 1,
                'total_amount' => $amount,
                'created_at' => $weekStart->copy()->addDays($dayIndex)->setTime(12, 0),
                'updated_at' => $weekStart->copy()->addDays($dayIndex)->setTime(12, 0),
            ]);
        }

        $response = $this->actingAs($user)->get(route('sales.index'));

        $response->assertOk()
            ->assertViewHas('weeklyChartData', [100.0, 200.0, 300.0, 400.0, 500.0, 600.0, 700.0])
            ->assertViewHas('chartData', [0, 0, 300, 0, 0, 0])
            ->assertDontSee('id="dailyPeakButton"', false)
            ->assertDontSee('id="weeklyPeakButton"', false)
            ->assertDontSee('id="salesVelocityChart"', false)
            ->assertSee('Recent Sales Ledger')
            ->assertSee('Record Sale')
            ->assertSee('Top Sellers');

        Carbon::setTestNow();
    }

    public function test_top_sellers_displays_five_weekly_products_without_changing_ranking_or_sales(): void
    {
        $this->assertSame(['sqlite'], \PDO::getAvailableDrivers());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo(Carbon::parse('2026-10-24 12:00:00', 'Asia/Manila'));
        $user = User::factory()->create(['role' => 'staff', 'is_approved' => true]);
        $ids = [];
        foreach (range(1, 6) as $rank) {
            $product = Product::create([
                'sku' => 'TOP-'.$rank,
                'product_name' => [
                    'Classic Chair (ALL COLOR)', 'DESK FAN 16 INCHES BIG LEAF',
                    'Siesta mattress 2x30x75', '2 BURNER TWIN JET STAINLESS',
                    '24 inches led tv ac/dc', 'Sixth ranked product',
                ][$rank - 1],
                'category' => 'Fixture', 'unit_price' => 100, 'in_stock' => 100, 'reorder_point' => 5,
                'status' => 'Available',
            ]);
            $ids[] = $product->id;
            foreach ([1, 7 - $rank] as $qty) {
                Sale::create([
                    'product_id' => $product->id, 'quantity_sold' => $qty,
                    'total_amount' => $qty * 100, 'customer_name' => 'Isolated customer',
                    'created_at' => '2026-10-23 10:00:00', 'updated_at' => '2026-10-23 10:00:00',
                ]);
            }
        }
        Sale::create([
            'product_id' => $ids[5], 'quantity_sold' => 1000, 'total_amount' => 100000,
            'created_at' => '2026-10-17 10:00:00', 'updated_at' => '2026-10-17 10:00:00',
        ]);
        $before = \Illuminate\Support\Facades\DB::table('sales')->orderBy('id')->get()->toJson();
        $response = $this->actingAs($user)->get(route('sales.index'))->assertOk();
        $top = $response->viewData('topSellers');
        $this->assertCount(5, $top);
        $this->assertEquals(array_slice($ids, 0, 5), $top->pluck('product_id')->all());
        $this->assertEquals([7, 6, 5, 4, 3], $top->pluck('total_qty')->all());
        $this->assertEquals([700, 600, 500, 400, 300], $top->pluck('total_revenue')->all());
        $this->assertSame(5, $response->viewData('recentSales')->perPage());
        $this->assertSame($before, \Illuminate\Support\Facades\DB::table('sales')->orderBy('id')->get()->toJson());
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(5, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " sales-sellers ")]//*[contains(concat(" ", normalize-space(@class), " "), " sales-seller-details ")]')->length);
        $response->assertSee('This Week')->assertSee('View Full Inventory')->assertSee('aria-disabled="true"', false);
        $directory = getenv('KENS_TOP_SELLERS_FIXTURE_DIR');
        if (is_string($directory) && $directory !== '') {
            $directory = kb_group_directory($directory);
            $this->assertFileDoesNotExist($directory.'/sales.html');
            $stream = fopen($directory.'/sales.html', 'x');
            $this->assertNotFalse($stream);
            $this->assertSame(strlen($response->getContent()), fwrite($stream, $response->getContent()));
            fclose($stream);
        }
    }

    public function test_sales_product_dropdown_has_complete_dark_mode_states(): void
    {
        $user = User::factory()->create([
            'role' => 'staff',
            'is_approved' => true,
            'preferences' => [
                'theme' => 'dark',
                'landing_page' => 'sales.index',
                'sidebar_state' => 'expanded',
                'reduced_motion' => false,
            ],
        ]);

        $this->actingAs($user)
            ->get(route('sales.index'))
            ->assertOk()
            ->assertSee('.dark .select2-container .select2-selection--single', false)
            ->assertSee('.dark .select2-dropdown', false)
            ->assertSee('.dark .select2-search--dropdown .select2-search__field', false)
            ->assertSee('.dark .select2-container--default .select2-results__option[aria-selected="true"]', false)
            ->assertSee('.dark .select2-container--default .select2-results__option--highlighted[aria-selected]', false);
    }
}
