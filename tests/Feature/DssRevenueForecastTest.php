<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Support\RevenueForecast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class DssRevenueForecastTest extends TestCase
{
    protected function setUp(): void
    {
        // Require the existing process-level isolation before Laravel boot or fixture writes.
        $this->assertTrue(function_exists('kb_php'), 'Use the prepared SQLite-only test bootstrap.');
        \kb_php();
        parent::setUp();
        \kb_database($this->app);
        $this->assertSame(['sqlite'], \PDO::getAvailableDrivers());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', config('activitylog.database_connection'));
        $this->assertFalse(extension_loaded('pdo_mysql') || extension_loaded('mysqli'));
        $this->assertFalse((bool) ini_get('enable_dl'));
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-10-22 12:00:00', 'Asia/Manila'));

        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->string('password');
            $t->string('role'); $t->boolean('is_approved')->default(true);
            $t->timestamp('email_verified_at')->nullable(); $t->timestamp('revoked_at')->nullable();
            $t->timestamp('last_seen')->nullable(); $t->text('preferences')->nullable();
            $t->text('profile_photo_path')->nullable(); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id(); $t->string('sku'); $t->string('product_name'); $t->string('category');
            $t->decimal('unit_price', 14, 2); $t->integer('in_stock'); $t->integer('reorder_point');
            $t->string('status'); $t->timestamp('promo_applied_at')->nullable(); $t->timestamps();
        });
        Schema::create('sales', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('product_id');
            $t->string('customer_name')->nullable();
            $t->integer('quantity_sold'); $t->decimal('total_amount', 14, 2);
            $t->string('sale_source')->nullable(); $t->timestamps();
        });
    }

    private function user(string $role = 'admin', string $theme = 'light'): User
    {
        return User::factory()->create([
            'role' => $role, 'is_approved' => true,
            'preferences' => ['theme' => $theme, 'sidebar_state' => 'expanded'],
        ]);
    }

    private function seedHistory(float $amount = 100.25): Product
    {
        $product = Product::create([
            'sku' => 'FORECAST-CHAIR', 'product_name' => 'Office Chair', 'category' => 'Furniture',
            'unit_price' => 450, 'in_stock' => 28, 'reorder_point' => 5, 'status' => 'Healthy',
            'created_at' => now()->subDays(160), 'updated_at' => now()->subDays(160),
        ]);
        for ($day = 57; $day >= 1; $day--) {
            $stamp = now()->subDays($day)->setTime(10, 0);
            Sale::create([
                'product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => $amount,
                'customer_name' => 'Fixture Customer', 'created_at' => $stamp, 'updated_at' => $stamp,
            ]);
        }
        return $product;
    }

    private function actual(array $result, string $date): mixed
    {
        $period = $result['periods']['30days'];
        $index = array_search($date, $period['dates'], true);
        $this->assertNotFalse($index);
        return $period['actual'][$index];
    }

    public function test_daily_aggregation_uses_recorded_totals_and_manila_sale_dates(): void
    {
        $product = $this->seedHistory();
        $stamp = now()->subDays(2)->setTime(23, 59, 59);
        Sale::create(['product_id' => $product->id, 'quantity_sold' => 2, 'total_amount' => 12.35,
            'created_at' => $stamp, 'updated_at' => $stamp]);
        Sale::create(['product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => 0.65,
            'created_at' => $stamp->copy()->startOfDay(), 'updated_at' => $stamp]);
        $product->update(['unit_price' => 9900]);
        $before = DB::table('sales')->orderBy('id')->get()->toJson();
        $result = app(RevenueForecast::class)->fromSales();
        $this->assertSame('ready', $result['status']);
        $this->assertSame('Asia/Manila', $result['timezone']);
        $this->assertEquals(113.25, $this->actual($result, '2026-10-20'));
        $this->assertEquals(100.25, $this->actual($result, '2026-10-21'));
        $this->assertSame($before, DB::table('sales')->orderBy('id')->get()->toJson());
        $this->assertEquals(9900, $product->fresh()->unit_price);
    }

    public function test_today_is_visible_but_excluded_from_training_and_future_sales_do_not_rewrite_revenue(): void
    {
        $product = $this->seedHistory();
        foreach ([[now()->startOfDay(), 50], [now()->addDays(2), 999999], [now()->setTime(18, 0), 999999]] as [$stamp, $amount]) {
            Sale::create(['product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => $amount,
                'created_at' => $stamp, 'updated_at' => $stamp]);
        }
        DB::table('sales')->where('id', 10)->update(['updated_at' => now()]);
        $result = app(RevenueForecast::class)->fromSales();
        $this->assertSame('ready', $result['status']);
        $this->assertEquals(50, $this->actual($result, '2026-10-22'));
        $this->assertEquals(3007.50, $result['periods']['30days']['historical']['actualTotal']);
        $this->assertEquals(3007.50, $result['periods']['30days']['total']);
        $this->assertTrue($result['periods']['30days']['historical']['includesToday']);
        $this->assertNotContains(999999, $result['history']['amounts']);
    }

    public function test_missing_dates_remain_unknown_while_explicit_zero_is_a_recorded_observation(): void
    {
        $this->seedHistory();
        DB::table('sales')->whereDate('created_at', '2026-10-20')->update(['total_amount' => 0]);
        $result = app(RevenueForecast::class)->fromSales();
        $this->assertSame('ready', $result['status']);
        $this->assertEquals(0, $this->actual($result, '2026-10-20'));
        DB::table('sales')->whereDate('created_at', '2026-10-20')->delete();
        $result = app(RevenueForecast::class)->fromSales();
        $this->assertSame('ready', $result['status']);
        $this->assertNull($this->actual($result, '2026-10-20'));
        $this->assertEquals($result['periods']['7days']['historical']['actualTotal'], $result['periods']['7days']['total']);
        $this->assertTrue($result['periods']['7days']['forecastAvailable']);
    }

    public function test_sparse_coverage_details_disclose_provisional_forecasts_without_filling_history_gaps(): void
    {
        $this->seedHistory();
        DB::table('sales')->whereDate('created_at', '2026-10-20')->delete();

        $response = $this->actingAs($this->user())->get(route('dss-insights'))->assertOk()
            ->assertDontSee('forecastConfidenceNote')
            ->assertSee('forecastDetailsWarning')
            ->assertSee('Provisional estimate. Missing sales records may affect accuracy.')
            ->assertSee('Next 7 Days')->assertSee('Next 30 Days')->assertSee('Next Quarter')
            ->assertSee('data: period.chart.actual')->assertSee('data: period.chart.predicted');

        $result = $response->viewData('revenueForecast');
        foreach (['7days', '30days', 'quarter'] as $id) {
            $period = $result['periods'][$id];
            $this->assertTrue($period['forecastAvailable']);
            $this->assertNotNull($period['total']);
            $this->assertSame($id === 'quarter' ? 90 : $period['days'], $period['historical']['windowDays']);
            $this->assertLessThan($period['days'], $period['historical']['recordedDays']);
            $this->assertNotNull($period['historical']['actualTotal']);
            $this->assertCount($period['days'], array_filter($period['predicted'], static fn ($value) => $value !== null));
        }
        $week = $result['periods']['7days'];
        $this->assertNull($week['actual'][array_search('2026-10-20', $week['dates'], true)]);
        $this->assertSame(100.25, $week['actual'][array_search('2026-10-21', $week['dates'], true)]);
    }

    public function test_guests_are_restricted_by_the_existing_authentication_route(): void
    {
        $this->get(route('dss-insights'))->assertRedirect(route('login'));
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_simplified_forecast_keeps_large_sales_and_all_records_unchanged(): void
    {
        $this->seedHistory();
        DB::table('sales')->whereDate('created_at', '2026-10-21')->update(['total_amount' => 5000000]);
        DB::table('sales')->whereDate('created_at', '2026-10-20')->update(['total_amount' => 95000]);
        $before = DB::table('sales')->orderBy('id')->get()->toJson();
        $products = DB::table('products')->orderBy('id')->get()->toJson();
        $response = $this->actingAs($this->user())->get(route('dss-insights'))->assertOk()
            ->assertSee('View Sales History')->assertSee('Forecast Details')
            ->assertSee('forecastDailyAverage')->assertSee('forecastActualPeriod')->assertSee('forecastEstimatedTotal')
            ->assertSee('5,000,000.00')->assertSee('95,000.00')
            ->assertViewHas('revenueForecast', fn ($r) => $r['status'] === 'ready'
                && $this->actual($r, '2026-10-21') == 5000000
                && $this->actual($r, '2026-10-20') == 95000);
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/<details id="forecastDetails" class="dss-forecast-details" hidden>/', $html);
        $this->assertMatchesRegularExpression('/<details id="recordedHistory" class="dss-recorded-history" hidden>/', $html);
        $this->assertSame($before, DB::table('sales')->orderBy('id')->get()->toJson());
        $this->assertSame($products, DB::table('products')->orderBy('id')->get()->toJson());
    }

    public function test_admin_manager_and_staff_keep_existing_cards_simulator_and_forecast_access(): void
    {
        $product = $this->seedHistory();
        foreach (['admin', 'manager', 'staff'] as $role) {
            $this->actingAs($this->user($role))->get(route('dss-insights'))
                ->assertOk()->assertSee('Fast-Selling Product')->assertSee('Slow-Moving Product')
                ->assertSee('Non-Moving Product')->assertSee('Restock Action Required')
                ->assertSee('forecastTimeframe')->assertSee('simDiscountSlider')->assertSee('applyDiscountForm')
                ->assertDontSee('Historical Revenue (sample)')->assertDontSee('Live System Analysis Active')
                ->assertViewHas('revenueForecast', fn ($data) => $data['status'] === 'ready');
        }
        $this->assertEquals(450, $product->fresh()->unit_price);
        $this->assertDatabaseCount('sales', 57);
    }

    public function test_rendered_chart_and_all_period_options_share_the_server_forecast_result(): void
    {
        $this->seedHistory();
        $response = $this->actingAs($this->user())->get(route('dss-insights'))->assertOk()
            ->assertSee('Next 7 Days')->assertSee('Next 30 Days')->assertSee('Next Quarter')
            ->assertSee('Recorded Revenue')->assertSee('Estimated Revenue')
            ->assertSee('forecastDetailsWarning')
            ->assertSee('data: period.chart.actual')->assertSee('data: period.chart.predicted')
            ->assertSee('spanGaps: false')->assertSee('afterDatasetsDraw(chart)')
            ->assertSee('selectedForecastPeriod().chart.buckets[items[0].dataIndex]');
        $response->assertViewHas('revenueForecast', function (array $result): bool {
            return $result['status'] === 'ready'
                && $result['periods']['7days']['forecastAvailable']
                && $result['periods']['30days']['forecastAvailable']
                && $result['periods']['quarter']['forecastAvailable']
                && $result['periods']['quarter']['start'] === '2027-01-01';
        });
    }

    public function test_no_sales_records_has_a_clear_empty_state_without_fabricated_results(): void
    {
        $this->actingAs($this->user('staff'))->get(route('dss-insights'))
            ->assertOk()->assertSee('No sales records available yet.')
            ->assertDontSee('28 days for training')->assertDontSee('28 days for backtesting')
            ->assertViewHas('revenueForecast', fn ($data) => $data['status'] === 'empty'
                && $data['periods']['quarter']['total'] === null);
    }

    public function test_sales_read_failure_is_local_to_forecasting_and_keeps_dss_page_renderable(): void
    {
        Schema::drop('sales'); // Guarded :memory: fixture only, never a production migration.
        $this->actingAs($this->user('staff'))->get(route('dss-insights'))
            ->assertOk()->assertSee('sales data could not be safely evaluated')
            ->assertSee('simDiscountSlider')
            ->assertViewHas('revenueForecast', fn ($data) => $data['status'] === 'unavailable');
    }


    public function test_all_authenticated_roles_can_forecast_from_sparse_records_without_sales_or_price_writes(): void
    {
        $this->seedHistory();
        DB::table('sales')->whereNotIn('id', [1, 20, 57])->delete();
        $before = DB::table('sales')->orderBy('id')->get()->toJson();
        $prices = DB::table('products')->orderBy('id')->get()->toJson();
        foreach (['admin', 'manager', 'staff'] as $role) {
            $this->actingAs($this->user($role))->get(route('dss-insights'))->assertOk()
                ->assertDontSee('forecastRecordingStart')->assertDontSee('forecastCoverageConfirmed')
                ->assertSee('Provisional estimate. Missing sales records may affect accuracy.')
                ->assertViewHas('revenueForecast', fn ($r) => $r['status'] === 'ready'
                    && $r['periods']['30days']['historical']['recordedDays'] === 1
                    && $r['periods']['30days']['total'] !== null);
        }
        $this->assertSame($before, DB::table('sales')->orderBy('id')->get()->toJson());
        $this->assertSame($prices, DB::table('products')->orderBy('id')->get()->toJson());
    }

    public function test_obsolete_coverage_parameters_cannot_invent_zero_revenue_days(): void
    {
        $this->seedHistory();
        DB::table('sales')->where('id', '!=', 57)->delete();
        $expected = app(RevenueForecast::class)->fromSales();
        $this->actingAs($this->user('staff'))->get(route('dss-insights').'?'.http_build_query([
            'forecast_recording_start' => '2026-01-01', 'forecast_coverage_through' => '2026-10-21',
            'forecast_coverage_confirmed' => '1',
        ]))->assertOk()->assertViewHas('revenueForecast', fn ($r) => $r === $expected);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_repeated_matching_transactions_are_summed_without_join_inflation_or_automatic_deduplication(): void
    {
        $product = $this->seedHistory();
        $stamp = now()->subDay()->setTime(10, 0);
        for ($i = 0; $i < 2; $i++) {
            Sale::create(['product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => 95000,
                'created_at' => $stamp, 'updated_at' => $stamp]);
        }
        $before = DB::table('sales')->orderBy('id')->get()->toJson();
        $result = app(RevenueForecast::class)->fromSales();
        $this->assertEquals(190100.25, $this->actual($result, '2026-10-21'));
        $this->assertEquals(193007.50, $result['periods']['30days']['historical']['actualTotal']);
        $this->assertSame($before, DB::table('sales')->orderBy('id')->get()->toJson());
    }

    public function test_historical_import_uses_original_date_and_demo_rows_remain_separate(): void
    {
        $product = $this->seedHistory();
        $stamp = now()->subDays(2)->setTime(10, 0);
        Sale::create(['product_id' => $product->id, 'quantity_sold' => 2, 'total_amount' => 125.50,
            'sale_source' => 'historical_import', 'created_at' => $stamp, 'updated_at' => now()]);
        Sale::create(['product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => 5000,
            'sale_source' => 'simulated_demo', 'created_at' => $stamp, 'updated_at' => now()]);
        $result = app(RevenueForecast::class)->fromSales();
        $this->assertEquals(225.75, $this->actual($result, '2026-10-20'));
        $this->assertNotContains(5000, $result['history']['amounts']);
        $this->assertEquals(827.25, $result['periods']['7days']['total']);
        $weekChart = $result['periods']['7days']['chart'];
        $dayIndex = array_search('2026-10-20', array_column($weekChart['buckets'], 'start'), true);
        $this->assertNotFalse($dayIndex);
        $this->assertEquals(225.75, $weekChart['actual'][$dayIndex]);
        $monthChart = $result['periods']['30days']['chart'];
        $this->assertEquals($result['periods']['30days']['historical']['actualTotal'],
            array_sum(array_filter($monthChart['actual'], static fn ($value) => $value !== null)));
        $this->assertSame(59, DB::table('sales')->count());
    }

    public function test_weekly_chart_keeps_missing_dates_as_gaps_without_writing_zero_sales(): void
    {
        $this->seedHistory();
        DB::table('sales')->whereNotIn('id', [1, 57])->delete();
        $sales = DB::table('sales')->orderBy('id')->get()->toJson();
        $products = DB::table('products')->orderBy('id')->get()->toJson();
        $this->actingAs($this->user('staff'))->get(route('dss-insights'))->assertOk()
            ->assertViewHas('revenueForecast', function ($result) {
                $week = $result['periods']['7days'];
                return count($week['dates']) === 15 && $week['dates'][0] === '2026-10-15'
                    && $week['dates'][14] === '2026-10-29'
                    && array_slice($week['actual'], 0, 8) == [null, null, null, null, null, null, 100.25, null]
                    && count(array_filter($week['predicted'], static fn ($value) => $value !== null)) === 7
                    && $week['historical']['recordedDays'] === 1
                    && $week['historical']['actualTotal'] == 100.25 && $week['total'] == 100.25
                    && count($result['history']['dates']) === 2;
            });
        $this->assertSame($sales, DB::table('sales')->orderBy('id')->get()->toJson());
        $this->assertSame($products, DB::table('products')->orderBy('id')->get()->toJson());
    }

    public function test_month_and_quarter_leave_unknown_dates_blank_without_writing_sales_or_product_changes(): void
    {
        $this->seedHistory();
        DB::table('sales')->whereNotIn('id', [1, 57])->delete();
        $sales = DB::table('sales')->orderBy('id')->get()->toJson();
        $products = DB::table('products')->orderBy('id')->get()->toJson();
        $this->actingAs($this->user('staff'))->get(route('dss-insights'))->assertOk()
            ->assertViewHas('revenueForecast', function ($result) {
                foreach (['30days' => 30, 'quarter' => 90] as $id => $days) {
                    $period = $result['periods'][$id];
                    $this->assertCount($period['historical']['recordedDays'], array_filter($period['actual'], static fn ($value) => $value !== null));
                    $this->assertCount($period['days'], array_filter($period['predicted'], static fn ($value) => $value !== null));
                    $this->assertSame('2026-10-22', $period['dates'][$period['historical']['windowDays']]);
                    $this->assertNull($period['actual'][$period['historical']['windowDays']]);
                    $this->assertEqualsWithDelta($period['historical']['actualTotal'] / $period['historical']['windowDays'], $period['historical']['averageDailyRevenue'], 0.00001);
                    $this->assertEquals(round($period['historical']['actualTotal'] * $period['days'] / $period['historical']['windowDays'], 2), $period['total']);
                    foreach ($period['dates'] as $index => $date) {
                        if ($date > $result['asOf'] && $date < $period['start']) {
                            $this->assertNull($period['actual'][$index]);
                            $this->assertNull($period['predicted'][$index]);
                        }
                    }
                }
                return count($result['history']['dates']) === 2;
            });
        $this->assertSame($sales, DB::table('sales')->orderBy('id')->get()->toJson());
        $this->assertSame($products, DB::table('products')->orderBy('id')->get()->toJson());
    }

    public function test_export_actual_blade_fixtures_for_the_focused_browser_suite(): void
    {
        $product = $this->seedHistory();
        $directory = getenv('REVENUE_FORECAST_FIXTURES');
        if (!$directory) {
            $this->assertSame('ready', app(RevenueForecast::class)->fromSales()['status']);
            return;
        }
        \kb_group_directory($directory);
        foreach ([['light', 'admin'], ['dark', 'admin'], ['light', 'staff']] as [$theme, $role]) {
            $this->actingAs($this->user($role, $theme));
            $this->writeFixture($directory.'/'.$theme.'-'.$role.'.html', $this->get(route('dss-insights'))->assertOk()->getContent());
        }
        DB::table('sales')->whereDate('created_at', '2026-10-21')->update(['total_amount' => 5000000]);
        DB::table('sales')->whereDate('created_at', '2026-10-20')->update(['total_amount' => 95000]);
        $this->writeFixture($directory.'/large-sales.html', $this->get(route('dss-insights'))->assertOk()->getContent());
        DB::table('sales')->whereNotIn('id', [56, 57])->update(['total_amount' => 0]);
        $this->writeFixture($directory.'/zero-outlier.html', $this->get(route('dss-insights'))->assertOk()->getContent());
        DB::table('sales')->update(['total_amount' => 100.25]);
        DB::table('sales')->whereNotIn('id', [1, 20, 57])->delete();
        foreach (['light', 'dark'] as $theme) {
            $this->actingAs($this->user('admin', $theme));
            $this->writeFixture($directory.'/limited-'.$theme.'.html', $this->get(route('dss-insights'))->assertOk()->getContent());
        }
        DB::table('sales')->delete();
        Sale::create(['product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => 73.29,
            'created_at' => now()->setTime(10, 0), 'updated_at' => now()->setTime(10, 0)]);
        $this->writeFixture($directory.'/today-only.html', $this->get(route('dss-insights'))->assertOk()->getContent());
        DB::table('sales')->delete();
        $this->writeFixture($directory.'/empty.html', $this->get(route('dss-insights'))->assertOk()->getContent());
        foreach (['calendar-oct23' => '2026-10-23', 'calendar-year-end' => '2026-12-31', 'calendar-leap-day' => '2028-02-28', 'calendar-q92' => '2027-06-30'] as $name => $date) {
            DB::table('sales')->delete();
            $this->travelTo(CarbonImmutable::parse($date.' 12:00:00', 'Asia/Manila'));
            $this->actingAs($this->user('admin', 'light'));
            foreach ([4 => 93806, 3 => 6026, 1 => 1844] as $daysAgo => $amount) {
                $stamp = now()->subDays($daysAgo)->setTime(10, 0);
                Sale::create(['product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => $amount,
                    'created_at' => $stamp, 'updated_at' => $stamp]);
            }
            $this->writeFixture($directory.'/'.$name.'.html', $this->get(route('dss-insights'))->assertOk()->getContent());
        }
        DB::table('sales')->delete();
        $this->travelTo(CarbonImmutable::parse('2026-10-23 12:00:00', 'Asia/Manila'));
        Sale::create(['product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => 150,
            'created_at' => '2024-01-03 10:00:00', 'updated_at' => '2024-01-03 10:00:00']);
        $this->writeFixture($directory.'/stale-history.html', $this->get(route('dss-insights'))->assertOk()->getContent());
    }

    private function writeFixture(string $path, string $html): void
    {
        $this->assertFileDoesNotExist($path);
        $handle = fopen($path, 'x');
        $this->assertNotFalse($handle);
        try {
            $this->assertSame(strlen($html), fwrite($handle, $html));
        } finally {
            fclose($handle);
        }
    }
}
