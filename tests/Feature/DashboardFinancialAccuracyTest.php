<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardFinancialAccuracyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', $this->app->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertNull(config('database.connections.sqlite.url'));
        $this->assertSame('sqlite', config('activitylog.database_connection'));
        $this->assertSame(['sqlite'], \PDO::getAvailableDrivers());
        $this->assertFalse(extension_loaded('pdo_mysql'));
        $this->assertFalse(extension_loaded('mysqli'));
        $this->assertFalse((bool) ini_get('enable_dl'));
        $this->withoutVite();
        $this->travelTo(now()->setDate(2026, 10, 23)->setTime(12, 0));
    }

    public function test_dashboard_and_reports_share_recorded_revenue_and_markup_estimated_profit(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $product = Product::create([
            'sku' => 'FIN-'.str()->uuid(), 'product_name' => 'Financial fixture',
            'category' => 'Fixture', 'unit_price' => 130, 'in_stock' => 5,
            'reorder_point' => 2, 'status' => 'Available',
        ]);
        $this->sale($product, '100.10', '2026-10-01 09:00:00');
        $this->sale($product, '0.20', '2026-10-23 11:00:00');
        $this->sale($product, '50.00', '2026-09-30 23:59:59');

        $dashboard = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->assertSame(150.3, (float) $dashboard->viewData('grossRevenue'));
        $this->assertSame('34.68', $dashboard->viewData('estimatedGrossProfit'));
        $this->assertSame(100.3, (float) $dashboard->viewData('dataYear')[9]);
        $this->assertSame(23.15, (float) $dashboard->viewData('estimatedDataYear')[9]);
        $dashboard->assertSee('Estimated Gross Profit')->assertSee('&#8369;34.68', false)
            ->assertDontSee('@else')
            ->assertSee('30% markup; discounts may make it high.')
            ->assertDontSee('Net Profit');
        $this->assertDoesNotMatchRegularExpression(
            '/<p[^>]*data-kpi="profit"[^>]*>\s*Unavailable/s',
            $dashboard->getContent(),
        );

        $reports = $this->get(route('reports'))->assertOk();
        $trend = $reports->viewData('revenueTrendPeriods')['jul_dec_2026'];
        $this->assertSame('2026-10', $trend['months'][3]['key']);
        $this->assertSame(100.3, (float) $trend['series'][0]['values'][3]);
        $this->assertSame([0, 0, 11.54, 23.15, null, null], $trend['series'][1]['values']);
        $reports->assertSee('6-Month Revenue vs. Estimated Gross Profit Trend')
            ->assertSee('discounts may make it too high')
            ->assertDontSee('Net Profit (30%)')->assertDontSee('Est. Cost (70%)');
    }

    public function test_negative_sales_make_the_profit_estimate_unavailable_without_changing_revenue(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $product = Product::create([
            'sku' => 'NEG-'.str()->uuid(), 'product_name' => 'Negative amount fixture',
            'category' => 'Fixture', 'unit_price' => 130, 'in_stock' => 5,
            'reorder_point' => 2, 'status' => 'Available',
        ]);
        $this->sale($product, '100.00', '2026-10-10 09:00:00');
        $this->sale($product, '-20.00', '2026-10-11 09:00:00');

        $dashboard = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->assertNull($dashboard->viewData('estimatedGrossProfit'));
        $this->assertNull($dashboard->viewData('estimatedDataYear')[9]);

        $trend = $this->get(route('reports'))->assertOk()->viewData('revenueTrendPeriods')['jul_dec_2026'];
        $this->assertSame('2026-10', $trend['months'][3]['key']);
        $this->assertSame(80.0, (float) $trend['series'][0]['values'][3]);
        $this->assertNull($trend['series'][1]['values'][3]);
        $this->assertSame(1, $trend['months'][3]['negative_records']);
    }

    public function test_dashboard_and_reports_periods_exclude_future_dated_sales(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $product = Product::create([
            'sku' => 'FUTURE-'.str()->uuid(), 'product_name' => 'Future date fixture',
            'category' => 'Fixture', 'unit_price' => 130, 'in_stock' => 5,
            'reorder_point' => 2, 'status' => 'Available',
        ]);
        $this->sale($product, '100.00', '2026-10-23 11:00:00');
        $this->sale($product, '900.00', '2026-10-24 09:00:00');

        $dashboard = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->assertSame(100.0, (float) $dashboard->viewData('dataYear')[9]);
        $this->assertSame(23.08, (float) $dashboard->viewData('estimatedDataYear')[9]);

        $reports = $this->get(route('reports'))->assertOk();
        $trend = $reports->viewData('revenueTrendPeriods')['jul_dec_2026'];
        $this->assertSame('2026-10', $trend['months'][3]['key']);
        $this->assertSame(100.0, (float) $trend['series'][0]['values'][3]);
        $this->assertSame(23.08, (float) $trend['series'][1]['values'][3]);
    }

    private function sale(Product $product, string $amount, string $date): void
    {
        Sale::create([
            'product_id' => $product->id,
            'quantity_sold' => 1,
            'total_amount' => $amount,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
    }
}
