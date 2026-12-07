<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Report;
use App\Models\Sale;
use App\Models\User;
use App\Support\BusinessPerformanceInsights;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportsBusinessInsightsTest extends TestCase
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

    #[DataProvider('revenueCases')]
    public function test_recorded_revenue_comparisons_are_exact_and_zero_safe(
        float $current, float $previous, string $status, ?float $percentage
    ): void {
        $product = $this->product();
        $this->sale($product, $current, '2026-10-05 10:00:00');
        $this->sale($product, $previous, '2026-09-05 10:00:00');
        $response = $this->actingAs($this->user())->getJson($this->endpoint('this_month'))->assertOk()
            ->assertJsonPath('revenue.current_amount', number_format($current, 2, '.', ''))
            ->assertJsonPath('revenue.previous_amount', number_format($previous, 2, '.', ''))
            ->assertJsonPath('revenue.status', $status)
            ->assertJsonPath('period.complete', false)
            ->assertJsonPath('period.timezone', 'Asia/Manila');
        if ($percentage === null) $this->assertNull($response->json('revenue.percentage_change'));
        else $this->assertEqualsWithDelta($percentage, $response->json('revenue.percentage_change'), 0.000001);
    }

    public static function revenueCases(): array
    {
        return [
            'growth' => [1152.0, 1000.0, 'growth', 15.2],
            'decline' => [750.0, 1000.0, 'decline', -25.0],
            'unchanged' => [123.45, 123.45, 'stable', 0],
            'zero previous' => [100.0, 0.0, 'insufficient', null],
            'both explicitly zero' => [0.0, 0.0, 'stable', null],
            'current explicitly zero' => [0.0, 100.0, 'decline', -100.0],
            'centavos' => [0.03, 0.02, 'growth', 50.0],
        ];
    }

    #[DataProvider('periodCases')]
    public function test_calendar_periods_and_partial_comparisons_are_explicit(
        string $timeframe, string $asOf, string $currentStart, string $currentEnd,
        string $previousStart, string $previousEnd, bool $complete, bool $capped
    ): void {
        $result = (new BusinessPerformanceInsights)->build($timeframe, CarbonImmutable::parse($asOf, 'Asia/Manila'));
        $period = $result['period'];
        $this->assertSame($currentStart, $period['current_start']);
        $this->assertSame($currentEnd, $period['current_end']);
        $this->assertSame($previousStart, $period['previous_start']);
        $this->assertSame($previousEnd, $period['previous_end']);
        $this->assertSame($complete, $period['complete']);
        $this->assertSame($capped, $period['comparison_capped']);
        $this->assertStringContainsString($complete ? 'Complete' : 'Partial', $period['summary']);
        $this->assertStringContainsString('Asia/Manila', $period['range_label']);
    }

    public static function periodCases(): array
    {
        return [
            'today' => ['today', '2026-10-23 12:00:00', '2026-10-23 00:00:00', '2026-10-23 12:00:00', '2026-10-22 00:00:00', '2026-10-22 12:00:00', false, false],
            'Monday week across years' => ['this_week', '2027-01-01 12:00:00', '2026-12-28 00:00:00', '2027-01-01 12:00:00', '2026-12-21 00:00:00', '2026-12-25 12:00:00', false, false],
            'month to date' => ['this_month', '2026-10-23 12:00:00', '2026-10-01 00:00:00', '2026-10-23 12:00:00', '2026-09-01 00:00:00', '2026-09-23 12:00:00', false, false],
            'short preceding month caps both' => ['this_month', '2026-03-31 12:00:00', '2026-03-01 00:00:00', '2026-03-28 23:59:59', '2026-02-01 00:00:00', '2026-02-28 23:59:59', false, true],
            'leap preceding month' => ['this_month', '2028-03-30 12:00:00', '2028-03-01 00:00:00', '2028-03-29 23:59:59', '2028-02-01 00:00:00', '2028-02-29 23:59:59', false, true],
            'completed month without overflow' => ['last_month', '2026-03-31 12:00:00', '2026-02-01 00:00:00', '2026-02-28 23:59:59', '2026-01-01 00:00:00', '2026-01-31 23:59:59', true, false],
            'completed quarter across years' => ['q1', '2026-10-23 12:00:00', '2026-01-01 00:00:00', '2026-03-31 23:59:59', '2025-10-01 00:00:00', '2025-12-31 23:59:59', true, false],
            'current quarter' => ['q4', '2026-10-23 12:00:00', '2026-10-01 00:00:00', '2026-10-23 12:00:00', '2026-07-01 00:00:00', '2026-07-23 12:00:00', false, false],
        ];
    }

    public function test_boundaries_and_future_sales_cannot_distort_partial_comparisons(): void
    {
        $product = $this->product();
        foreach ([
            '2026-08-31 23:59:59' => 900,
            '2026-09-01 00:00:00' => 100,
            '2026-09-23 12:00:00' => 100,
            '2026-09-23 12:00:01' => 900,
            '2026-09-30 23:59:59' => 900,
            '2026-10-01 00:00:00' => 200,
            '2026-10-23 12:00:00' => 100,
            '2026-10-23 12:00:01' => 900,
            '2026-11-01 00:00:00' => 900,
        ] as $date => $amount) $this->sale($product, $amount, $date);
        $this->actingAs($this->user())->getJson($this->endpoint('this_month'))->assertOk()
            ->assertJsonPath('revenue.current_amount', '300.00')
            ->assertJsonPath('revenue.previous_amount', '200.00')
            ->assertJsonPath('revenue.percentage_change', 50)
            ->assertJsonPath('revenue.current_records', 2)->assertJsonPath('revenue.previous_records', 2);
    }

    public function test_no_records_are_not_presented_as_verified_zero_business_activity(): void
    {
        $this->actingAs($this->user())->getJson($this->endpoint('this_month'))->assertOk()
            ->assertJsonPath('revenue.status', 'insufficient')->assertJsonPath('revenue.percentage_change', null)
            ->assertJsonPath('revenue.current_records', 0);
        $product = $this->product();
        $this->sale($product, 100, '2026-10-02 10:00:00');
        $response = $this->getJson($this->endpoint('this_month'))->assertOk()
            ->assertJsonPath('revenue.current_amount', '100.00')->assertJsonPath('revenue.percentage_change', null);
        $this->assertStringContainsString('does not confirm zero', $response->json('revenue.message'));
    }

    public function test_negative_and_undated_records_require_review_without_inventing_refund_rules(): void
    {
        $product = $this->product();
        $this->sale($product, 100, '2026-09-02 10:00:00');
        $sale = $this->sale($product, -20, '2026-10-02 10:00:00');
        $this->actingAs($this->user())->getJson($this->endpoint('this_month'))->assertOk()
            ->assertJsonPath('revenue.status', 'insufficient')->assertJsonPath('revenue.current_amount', null)
            ->assertJsonPath('revenue.percentage_change', null);
        DB::table('sales')->where('id', $sale->id)->update(['total_amount' => 20, 'created_at' => null]);
        $this->getJson($this->endpoint('this_month'))->assertOk()
            ->assertJsonPath('revenue.status', 'insufficient')->assertJsonPath('revenue.percentage_change', null);
    }

    public function test_incomplete_quantities_are_not_used_to_claim_reliable_financial_performance(): void
    {
        $product = $this->product();
        $this->sale($product, 100, '2026-09-02 10:00:00');
        $sale = $this->sale($product, 200, '2026-10-02 10:00:00');
        DB::table('sales')->where('id', $sale->id)->update(['quantity_sold' => 0]);
        $this->actingAs($this->user())->getJson($this->endpoint('this_month'))->assertOk()
            ->assertJsonPath('revenue.status', 'insufficient')->assertJsonPath('revenue.percentage_change', null);
    }

    public function test_profitability_is_unavailable_and_current_product_prices_never_rewrite_recorded_results(): void
    {
        $product = $this->product();
        $this->sale($product, 0.10, '2026-10-02 10:00:00');
        $this->sale($product, 0.20, '2026-10-03 10:00:00');
        $this->sale($product, 0.30, '2026-09-02 10:00:00');
        $this->actingAs($this->user());
        $before = $this->getJson($this->endpoint('this_month'))->assertOk()
            ->assertJsonPath('revenue.current_amount', '0.30')
            ->assertJsonPath('profitability.status', 'insufficient')
            ->assertJsonPath('profitability.gross_profit', null)
            ->assertJsonPath('profitability.gross_profit_margin', null)->json();
        $product->update(['unit_price' => 9999]);
        $after = $this->getJson($this->endpoint('this_month'))->assertOk()->json();
        $this->assertSame($before['revenue'], $after['revenue']);
        $this->assertSame($before['profitability'], $after['profitability']);
        $this->assertStringContainsString('historical cost', $after['profitability']['message']);
    }

    #[DataProvider('roles')]
    public function test_existing_reports_role_access_and_get_only_data_behavior_are_preserved(string $role): void
    {
        $product = $this->product();
        $sale = $this->sale($product, 123.45, '2026-10-02 10:00:00');
        $before = $sale->fresh()->getAttributes();
        $response = $this->actingAs($this->user($role))->getJson($this->endpoint('this_month'))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame($before, $sale->fresh()->getAttributes());
        $this->assertSame(10, (int) $product->fresh()->in_stock);
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('restocks', 0);
        $this->get(route('reports'))->assertOk()->assertSee('Daily Revenue Overview');
    }

    public static function roles(): array
    {
        return ['admin' => ['admin'], 'manager' => ['manager'], 'staff' => ['staff']];
    }

    public function test_guests_and_unapproved_accounts_receive_no_financial_json(): void
    {
        $this->getJson($this->endpoint('this_month'))->assertUnauthorized()->assertJsonMissingPath('revenue');
        $this->get(route('reports'))->assertRedirect(route('login'));
        $user = User::factory()->create(['role' => 'staff', 'is_approved' => false]);
        $this->actingAs($user)->getJson($this->endpoint('this_month'))->assertRedirect(route('login'))->assertDontSee('current_amount');
    }

    public function test_invalid_arrays_and_unreached_quarters_are_rejected(): void
    {
        $this->travelTo(Carbon::parse('2026-02-01 12:00:00', 'Asia/Manila'));
        $this->actingAs($this->user());
        foreach (['', 'q2', 'q0', 'all', ['this_month']] as $value) {
            $this->getJson(route('reports', ['insights_timeframe' => $value]))->assertUnprocessable()->assertJsonValidationErrors('insights_timeframe');
        }
    }

    public function test_timezone_is_manila_even_when_the_snapshot_is_given_in_utc(): void
    {
        $product = $this->product();
        $this->sale($product, 50, '2026-10-24 00:00:00');
        $this->sale($product, 25, '2026-10-23 00:00:00');
        $this->sale($product, 900, '2026-10-24 00:00:01');
        $result = (new BusinessPerformanceInsights)->build('today', CarbonImmutable::parse('2026-10-23 16:00:00', 'UTC'));
        $this->assertSame('2026-10-24 00:00:00', $result['period']['current_start']);
        $this->assertSame('50.00', $result['revenue']['current_amount']);
        $this->assertSame('25.00', $result['revenue']['previous_amount']);
    }

    public function test_builder_chart_archive_and_initial_insight_rendering_remain_present(): void
    {
        $product = $this->product();
        $this->sale($product, 200, '2026-10-02 10:00:00');
        $this->sale($product, 100, '2026-09-02 10:00:00');
        $response = $this->actingAs($this->user())->get(route('reports'))->assertOk()
            ->assertSee('Daily Revenue Overview')->assertSee('Recent recorded daily sales totals.')
            ->assertDontSee('Revenue Performance')->assertDontSee('Profitability Analysis')
            ->assertDontSee('Macro Analysis')->assertDontSee('Revenue Target Met')->assertDontSee('Capital Tied Up')
            ->assertSee('reportBuilderForm')->assertSee('report-timeframe')->assertSee('macroAnalyticsChart')
            ->assertSee('report-archive-results')->assertSee('Generate Report')->assertSee('name="_token"', false);
        $this->assertCount(2, $response->viewData('dailySnapshot'));
        $directory = getenv('KENS_BUSINESS_INSIGHTS_FIXTURE_DIR');
        if (is_string($directory) && $directory !== '') {
            $directory = kb_group_directory($directory);
            $this->writeNew($directory.'/reports.html', $response->getContent());
            $cases = [];
            foreach (['today', 'this_week', 'this_month', 'last_month', 'q1', 'q2', 'q3', 'q4'] as $timeframe) {
                $cases[$timeframe] = $this->getJson($this->endpoint($timeframe))->assertOk()->json();
            }
            $this->writeNew($directory.'/insights.json', json_encode($cases, JSON_THROW_ON_ERROR));
        }
    }

    private function writeNew(string $path, string $text): void
    {
        $this->assertFileDoesNotExist($path);
        $stream = fopen($path, 'x');
        $this->assertNotFalse($stream);
        $this->assertSame(strlen($text), fwrite($stream, $text));
        fclose($stream);
    }

    private function endpoint(string $timeframe): string
    {
        return route('reports', ['insights_timeframe' => $timeframe]);
    }

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_approved' => true]);
    }

    private function product(): Product
    {
        return Product::create([
            'sku' => 'INSIGHT-'.str()->uuid(), 'product_name' => 'Recorded revenue fixture',
            'category' => 'Fixture', 'unit_price' => 100, 'in_stock' => 10,
            'reorder_point' => 2, 'status' => 'Available',
        ]);
    }

    private function sale(Product $product, float $amount, string $date): Sale
    {
        return Sale::create([
            'product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => $amount,
            'created_at' => $date, 'updated_at' => $date,
        ]);
    }
}
