<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Support\ReportsRevenueTrend;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportsRevenueTrendTest extends TestCase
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
        $this->travelTo(Carbon::parse('2026-10-23 12:00:00', 'Asia/Manila'));
    }

    public function test_recorded_amounts_produce_documented_markup_estimates_without_changing_sales(): void
    {
        $product = $this->product();
        foreach (['0.10', '0.20', '123.45'] as $amount) {
            $this->sale($product, $amount, '2026-09-01 10:00:00');
        }
        $before = DB::table('sales')->orderBy('id')->get()->toJson();
        $result = $this->trend();
        $this->assertSame('123.75', $result['months'][4]['amount']);
        $this->assertSame(3, $result['months'][4]['records']);
        $product->update(['unit_price' => 99999]);
        $this->assertSame($result, $this->trend());
        $this->assertSame($before, DB::table('sales')->orderBy('id')->get()->toJson());
        $this->assertCount(2, $result['series']);
        $this->assertSame('estimated_gross_profit', $result['series'][1]['key']);
        $this->assertTrue($result['series'][1]['estimated']);
        $this->assertTrue($result['series'][1]['available']);
        $this->assertSame('Estimated Gross Profit (assumption)', $result['series'][1]['label']);
        $this->assertSame([null, null, null, null, 28.56, null], $result['series'][1]['values']);
        $this->assertSame('95.19', $result['months'][4]['estimated_cogs']);
        $this->assertSame('28.56', $result['months'][4]['estimated_gross_profit']);
        $this->assertStringContainsString('30/130', $result['profit_note']);
        $this->assertStringContainsString('Discounts may make it too high', $result['profit_note']);
        $this->assertSame('revenue', $result['series'][0]['key']);
        $this->assertSame('Recorded Revenue (₱)', $result['series'][0]['label']);
        $this->assertSame([null, null, null, null, 123.75, null], $result['series'][0]['values']);
    }

    public function test_estimated_series_uses_rounded_monthly_revenue_and_zero_is_a_real_estimate(): void
    {
        $product = $this->product();
        $this->sale($product, '123.45', '2026-09-01 09:00:00');
        $this->sale($product, '0.00', '2026-10-01 09:00:00');
        $result = $this->trend();

        $this->assertSame('28.49', $result['months'][4]['estimated_gross_profit']);
        $this->assertSame('94.96', $result['months'][4]['estimated_cogs']);
        $this->assertSame('0.00', $result['months'][5]['estimated_gross_profit']);
        $this->assertSame('0.00', $result['months'][5]['estimated_cogs']);
    }

    public function test_half_open_month_boundaries_and_snapshot_exclude_future_transactions(): void
    {
        $product = $this->product();
        foreach ([
            ['999', '2026-04-30 23:59:59'], ['1.01', '2026-05-01 00:00:00'],
            ['2.02', '2026-05-31 23:59:59'], ['3.03', '2026-06-01 00:00:00'],
            ['4.04', '2026-10-23 12:00:00'], ['999', '2026-10-23 12:00:01'],
            ['999', '2026-10-31 23:59:59'], ['999', '2026-11-01 00:00:00'],
        ] as [$amount, $date]) {
            $this->sale($product, $amount, $date);
        }
        $result = $this->trend();
        $this->assertSame([3.03, 3.03, null, null, null, 4.04], $result['series'][0]['values']);
        $this->assertSame('2026-10-23 12:00:00', $result['months'][5]['end']);
        $this->assertTrue($result['months'][5]['partial']);
        $this->assertFalse($result['months'][0]['partial']);
    }

    public function test_backdated_import_contract_uses_original_date_not_later_upload_timestamp(): void
    {
        $product = $this->product();
        $sale = $this->sale($product, '987.65', '2026-06-15 08:30:00');
        DB::table('sales')->where('id', $sale->id)->update(['updated_at' => '2026-10-23 11:00:00']);
        $result = $this->trend();
        $this->assertSame('987.65', $result['months'][1]['amount']);
        $this->assertNull($result['months'][5]['amount']);
        $this->assertSame('unknown', $result['months'][5]['state']);
    }

    public function test_recorded_zero_is_distinct_from_unknown_coverage_and_missing_months(): void
    {
        $this->sale($this->product(), '0.00', '2026-09-10 09:00:00');
        $result = $this->trend();
        $this->assertTrue($result['has_data']);
        $this->assertSame('0.00', $result['months'][4]['amount']);
        $this->assertSame('recorded', $result['months'][4]['state']);
        $this->assertSame(1, $result['months'][4]['records']);
        $this->assertSame('unknown', $result['months'][3]['state']);
        $this->assertNull($result['months'][3]['amount']);
        foreach ($result['months'] as $month) {
            $this->assertSame('unverified', $month['coverage']);
        }
    }

    public function test_empty_history_has_six_unknown_months_and_no_invented_zeros(): void
    {
        $result = $this->trend();
        $this->assertFalse($result['has_data']);
        $this->assertSame(array_fill(0, 6, null), $result['series'][0]['values']);
        foreach ($result['months'] as $month) {
            $this->assertSame('unknown', $month['state']);
            $this->assertSame('No sales recorded; coverage unknown.', $month['description']);
        }
        $response = $this->actingAs($this->user())->get(route('reports'))->assertOk();
        $this->fixture('empty.html', $response->getContent());
    }

    public function test_undated_records_are_disclosed_and_not_assigned_to_a_month(): void
    {
        DB::table('sales')->insert([
            'product_id' => $this->product()->id, 'quantity_sold' => 1,
            'total_amount' => 100, 'created_at' => null, 'updated_at' => null,
        ]);
        $result = $this->trend();
        $this->assertSame(1, $result['undated_records']);
        $this->assertFalse($result['has_data']);
        $this->assertStringContainsString('undated record(s)', $result['note']);
    }

    public function test_invalid_recorded_amount_makes_the_month_unknown_instead_of_showing_a_partial_sum(): void
    {
        $product = $this->product();
        $this->sale($product, '100.00', '2026-09-01 09:00:00');
        $invalid = $this->sale($product, '10.00', '2026-09-02 09:00:00');
        DB::table('sales')->where('id', $invalid->id)->update(['total_amount' => 'invalid']);
        $result = $this->trend();
        $this->assertSame('invalid', $result['months'][4]['state']);
        $this->assertSame(1, $result['months'][4]['invalid_records']);
        $this->assertNull($result['months'][4]['amount']);
        $this->assertNull($result['series'][0]['values'][4]);
    }

    public function test_signed_recorded_totals_are_preserved_without_inventing_refund_rules(): void
    {
        $product = $this->product();
        $this->sale($product, '100.00', '2026-09-01 09:00:00');
        $this->sale($product, '-20.25', '2026-09-02 09:00:00');
        $result = $this->trend();
        $this->assertSame('79.75', $result['months'][4]['amount']);
        $this->assertNull($result['months'][4]['estimated_gross_profit']);
        $this->assertNull($result['series'][1]['values'][4]);
    }

    #[DataProvider('calendarCases')]
    public function test_six_consecutive_calendar_months_across_year_and_leap_boundaries(
        string $asOf, array $keys, string $range, string $end
    ): void {
        $result = (new ReportsRevenueTrend)->build(CarbonImmutable::parse($asOf, 'Asia/Manila'));
        $this->assertSame($keys, array_column($result['months'], 'key'));
        $this->assertSame($range, $result['range']);
        $this->assertSame($end, $result['months'][4]['end']);
        $this->assertCount(6, $result['series'][0]['values']);
    }

    public static function calendarCases(): array
    {
        return [
            'new year' => ['2027-01-01 00:00:00', ['2026-08', '2026-09', '2026-10', '2026-11', '2026-12', '2027-01'], 'Aug 2026 – Jan 2027', '2026-12-31 23:59:59'],
            'leap year' => ['2028-03-31 12:00:00', ['2027-10', '2027-11', '2027-12', '2028-01', '2028-02', '2028-03'], 'Oct 2027 – Mar 2028', '2028-02-29 23:59:59'],
        ];
    }

    public function test_as_of_is_converted_to_manila_before_selecting_months(): void
    {
        $product = $this->product();
        $this->sale($product, '10.00', '2026-11-01 00:00:00');
        $this->sale($product, '20.00', '2026-10-31 23:59:59');
        $this->sale($product, '999', '2026-11-01 00:00:01');
        $result = (new ReportsRevenueTrend)->build(CarbonImmutable::parse('2026-10-31 16:00:00', 'UTC'));
        $this->assertSame('2026-11', $result['months'][5]['key']);
        $this->assertSame('10.00', $result['months'][5]['amount']);
        $this->assertSame('20.00', $result['months'][4]['amount']);
    }

    #[DataProvider('roles')]
    public function test_existing_authorized_reports_access_is_preserved(string $role): void
    {
        $this->actingAs($this->user($role))->get(route('reports'))->assertOk()
            ->assertViewHas('revenueTrend')->assertViewHas('dailySnapshot')->assertViewHas('archives');
    }

    public static function roles(): array
    {
        return [['admin'], ['manager'], ['staff']];
    }

    public function test_guest_cannot_access_reports(): void
    {
        $this->get(route('reports'))->assertRedirect(route('login'));
        $this->getJson(route('reports'))->assertUnauthorized();
    }

    public function test_january_to_june_counts_each_recorded_sale_once_by_original_date_and_excludes_demo(): void
    {
        $product = $this->product();
        $imported = $this->sale($product, '100.10', '2026-01-12 00:00:00');
        $imported->update(['sale_source' => 'historical_import', 'updated_at' => '2026-10-23 12:00:00']);
        $this->sale($product, '50.25', '2026-01-20 09:00:00');
        $this->sale($product, '39.65', '2026-03-01 00:00:00');
        $this->sale($product, '100.00', '2026-06-30 23:59:59');
        $this->sale($product, '999.00', '2026-07-01 00:00:00');
        $demo = $this->sale($product, '10000.00', '2026-05-15 00:00:00');
        $demo->update(['sale_source' => Sale::DEMO_SOURCE]);

        $result = (new ReportsRevenueTrend)->buildForPeriod('jan_jun_2026', CarbonImmutable::parse('2026-10-23 12:00:00', 'Asia/Manila'));
        $this->assertSame(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'], array_column($result['months'], 'key'));
        $this->assertSame('Jan 2026 – Jun 2026', $result['range']);
        $this->assertSame(2, $result['months'][0]['records']);
        $this->assertSame('150.35', $result['months'][0]['amount']);
        $this->assertSame('no_recorded_sales', $result['months'][4]['state']);
        $this->assertSame('unverified', $result['months'][4]['coverage']);
        $this->assertStringNotContainsString('current month is partial', $result['note']);
        $this->assertSame([150.35, 0, 39.65, 0, 0, 100], $result['series'][0]['values']);
        $this->assertSame([34.7, 0, 9.15, 0, 0, 23.08], $result['series'][1]['values']);
    }

    public function test_july_to_december_keeps_future_months_blank_and_current_month_partial(): void
    {
        $product = $this->product();
        $this->sale($product, '123.45', '2026-07-31 23:59:59');
        $this->sale($product, '20.00', '2026-10-23 12:00:00');
        $this->sale($product, '999.00', '2026-10-23 12:00:01');
        $this->sale($product, '888.00', '2026-12-01 00:00:00');

        $result = (new ReportsRevenueTrend)->buildForPeriod('jul_dec_2026', CarbonImmutable::parse('2026-10-23 12:00:00', 'Asia/Manila'));
        $this->assertSame(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], array_column($result['months'], 'key'));
        $this->assertSame([123.45, 0, 0, 20, null, null], $result['series'][0]['values']);
        $this->assertSame([28.49, 0, 0, 4.62, null, null], $result['series'][1]['values']);
        $this->assertTrue($result['months'][3]['partial']);
        $this->assertSame('2026-10-23 12:00:00', $result['months'][3]['end']);
        $this->assertSame('future', $result['months'][4]['state']);
        $this->assertSame('future', $result['months'][5]['state']);
        $this->assertSame(0, $result['months'][5]['records']);
        $this->assertStringContainsString('current month is partial', $result['note']);
        $this->assertStringContainsString('Future months are blank', $result['note']);
    }

    public function test_reports_chart_selector_defaults_to_first_half_and_exposes_both_periods_without_changing_reports(): void
    {
        $response = $this->actingAs($this->user())->get(route('reports'))->assertOk()
            ->assertSee('id="reportsRevenuePeriod"', false)
            ->assertSee('January – June 2026')->assertSee('July – December 2026')
            ->assertSee('kens-reports-revenue-period')->assertSee('reportBuilderForm')
            ->assertSee('report-archive-results');
        $this->assertSame('jan_jun_2026', $response->viewData('revenueTrend')['period']);
        $this->assertSame(['jan_jun_2026', 'jul_dec_2026'], array_keys($response->viewData('revenueTrendPeriods')));
    }

    public function test_honest_dual_series_chart_preserves_builder_insights_and_archive_and_exports_isolated_fixture(): void
    {
        $product = $this->product();
        foreach ([
            ['120000.25', '2026-01-15 09:00:00'], ['180000.50', '2026-02-15 09:00:00'],
            ['0', '2026-03-15 09:00:00'], ['210000.75', '2026-05-15 09:00:00'],
            ['98765.43', '2026-06-15 09:00:00'],
        ] as [$amount, $date]) {
            $this->sale($product, $amount, $date);
        }
        $response = $this->actingAs($this->user())->get(route('reports'))->assertOk()
            ->assertSee('6-Month Revenue vs. Estimated Gross Profit Trend')->assertSee('January – June 2026')
            ->assertSee('Jun 2026')->assertSee('No sales recorded in this completed month; coverage unverified.')
            ->assertSee('Recorded Revenue (')->assertSee('Estimated Gross Profit (assumption)')->assertDontSee('Net Profit')
            ->assertDontSee('Revenue vs. Profit Trend')->assertSee('Discounts may make it too high')
            ->assertDontSee('Year: 2026')->assertSee('reportsTrendCoverage')
            ->assertSee('Daily Revenue Overview')->assertSee('reportBuilderForm')
            ->assertSee('report-timeframe')->assertSee('report-archive-results')->assertSee('name="_token"', false);
        $result = $response->viewData('revenueTrend');
        $this->assertSame([120000.25, 180000.5, 0, 0, 210000.75, 98765.43], $result['series'][0]['values']);
        $this->assertSame([27692.37, 41538.58, 0, 0, 48461.71, 22792.02], $result['series'][1]['values']);
        $this->fixture('reports.html', $response->getContent());
        $this->fixture('trend.json', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function test_missing_historical_cost_basis_is_disclosed_as_an_assumption_without_changing_revenue(): void
    {
        $recorded = '123.45';
        $product = $this->product();
        $this->sale($product, $recorded, '2026-09-01 09:00:00');
        $before = DB::table('sales')->orderBy('id')->get()->toJson();
        $price = $product->unit_price;
        $result = $this->trend();
        $this->assertSame($recorded, $result['months'][4]['amount']);
        $this->assertSame('28.49', $result['months'][4]['estimated_gross_profit']);
        $this->assertSame(28.49, $result['series'][1]['values'][4]);
        $this->assertNull($result['series'][1]['values'][3]);
        $this->assertSame($before, DB::table('sales')->orderBy('id')->get()->toJson());
        $this->assertEquals($price, $product->fresh()->unit_price);
        $this->assertStringContainsString('30% markup on supplier cost', $result['assumption']);
        $this->assertStringContainsString('Discounts may make it too high', $result['profit_note']);
    }

    private function trend(): array
    {
        return (new ReportsRevenueTrend)->build();
    }

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_approved' => true]);
    }

    private function product(): Product
    {
        return Product::create([
            'sku' => 'TREND-'.str()->uuid(), 'product_name' => 'Isolated revenue fixture',
            'category' => 'Fixture', 'unit_price' => 100, 'in_stock' => 10,
            'reorder_point' => 2, 'status' => 'Available',
        ]);
    }

    private function sale(Product $product, string $amount, string $date): Sale
    {
        return Sale::create([
            'product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => $amount,
            'created_at' => $date, 'updated_at' => $date,
        ]);
    }

    private function fixture(string $name, string $contents): void
    {
        $directory = getenv('KENS_REVENUE_TREND_FIXTURE_DIR');
        if (!is_string($directory) || $directory === '') {
            return;
        }
        $directory = kb_group_directory($directory);
        $path = $directory.'/'.$name;
        $this->assertFileDoesNotExist($path);
        $stream = fopen($path, 'x');
        $this->assertNotFalse($stream);
        $this->assertSame(strlen($contents), fwrite($stream, $contents));
        fclose($stream);
    }
}
