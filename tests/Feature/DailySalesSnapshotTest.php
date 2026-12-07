<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrackUserActivity;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Support\DailySalesSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DailySalesSnapshotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->assertTrue(function_exists('kb_php'), 'Use the prepared SQLite-only bootstrap.');
        \kb_php();
        parent::setUp();
        \kb_database($this->app);
        $this->assertSame(['sqlite'], \PDO::getAvailableDrivers());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
        $this->withoutMiddleware(TrackUserActivity::class);
        $this->travelTo(CarbonImmutable::parse('2026-10-24 12:00:00', 'Asia/Manila'));
    }

    public function test_exact_daily_totals_preserve_original_dates_and_amounts_without_inventing_gaps(): void
    {
        $product = $this->product();
        $this->sale($product, '0.10', '2026-10-23 00:00:00');
        $this->sale($product, '0.20', '2026-10-23 23:59:59');
        $old = $this->sale($product, '1234.56', '2026-07-01 09:00:00');
        DB::table('sales')->where('id', $old->id)->update(['updated_at' => now()]);
        $before = DB::table('sales')->orderBy('id')->get()->toJson();
        $rows = (new DailySalesSnapshot)->build();
        $this->assertSame(['2026-10-23', '2026-07-01'], array_column($rows, 'date'));
        $this->assertSame(['0.30', '1234.56'], array_column($rows, 'amount'));
        $this->assertSame('1,234.56', $rows[1]['formatted_amount']);
        $this->assertSame('Jul 1, 2026', $rows[1]['label']);
        $product->update(['unit_price' => 99999]);
        $this->assertSame($rows, (new DailySalesSnapshot)->build());
        $this->assertSame($before, DB::table('sales')->orderBy('id')->get()->toJson());
    }

    public function test_latest_five_distinct_dates_include_every_sale_on_the_oldest_selected_day(): void
    {
        $product = $this->product();
        for ($i = 0; $i < 12; $i++) {
            $this->sale($product, '1.00', now()->subDays($i)->setTime(10, 0)->toDateTimeString());
        }
        $this->sale($product, '2.25', '2026-10-20 01:00:00');
        $rows = (new DailySalesSnapshot)->build();
        $this->assertCount(5, $rows);
        $this->assertSame('2026-10-24', $rows[0]['date']);
        $this->assertSame('2026-10-20', $rows[4]['date']);
        $this->assertSame('3.25', $rows[4]['amount']);
        $this->assertCount(5, array_slice($rows, 0, 5));
    }

    public function test_manila_midnight_and_as_of_exclude_future_records(): void
    {
        $product = $this->product();
        $this->sale($product, '25.00', '2026-10-23 23:59:59');
        $this->sale($product, '50.00', '2026-10-24 00:00:00');
        $this->sale($product, '900.00', '2026-10-24 00:00:01');
        $rows = (new DailySalesSnapshot)->build(CarbonImmutable::parse('2026-10-23 16:00:00', 'UTC'));
        $this->assertSame(['2026-10-24', '2026-10-23'], array_column($rows, 'date'));
        $this->assertSame(['50.00', '25.00'], array_column($rows, 'amount'));
    }

    public function test_explicit_zero_is_retained_but_incomplete_or_undated_sales_are_not_valid_rows(): void
    {
        $product = $this->product();
        $this->sale($product, '0.00', '2026-10-20 09:00:00');
        $negative = $this->sale($product, '-5.00', '2026-10-21 09:00:00');
        $badQuantity = $this->sale($product, '500.00', '2026-10-22 09:00:00');
        DB::table('sales')->where('id', $badQuantity->id)->update(['quantity_sold' => 0]);
        $undated = $this->sale($product, '700.00', '2026-10-23 09:00:00');
        DB::table('sales')->where('id', $undated->id)->update(['created_at' => null]);
        $rows = (new DailySalesSnapshot)->build();
        $this->assertCount(1, $rows);
        $this->assertSame('0.00', $rows[0]['amount']);
        $this->assertSame('2026-10-20', $rows[0]['date']);
        $this->assertSame('-5.00', number_format((float) $negative->fresh()->total_amount, 2, '.', ''));
    }

    public function test_guests_and_unapproved_accounts_cannot_access_snapshot(): void
    {
        $this->get(route('reports'))->assertRedirect(route('login'))->assertDontSee('daily-snapshot-rows');
        $this->withMiddleware(TrackUserActivity::class);
        $this->actingAs(User::factory()->create(['role' => 'staff', 'is_approved' => false]))
            ->get(route('reports'))->assertRedirect(route('login'))->assertDontSee('daily-snapshot-rows');
    }

    public function test_empty_and_sparse_history_render_friendly_states_and_export_isolated_fixtures(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $empty = $this->actingAs($admin)->get(route('reports'))->assertOk()
            ->assertSee('No recorded sales available')->assertDontSee('Business Performance Insights')
            ->assertDontSee('Revenue Performance')->assertDontSee('Profitability Analysis')->assertDontSee('Quick Notes');
        $this->fixture('empty.html', $empty->getContent());
        $this->assertSame([], $empty->viewData('dailySnapshot'));
        $this->sale($this->product(), '0.00', '2026-07-04 10:00:00');
        $sparse = $this->get(route('reports'))->assertOk()->assertSee('Jul 4, 2026');
        $this->assertCount(1, $sparse->viewData('dailySnapshot'));
        $this->fixture('sparse.html', $sparse->getContent());
    }

    public function test_snapshot_preserves_builder_chart_archive_and_exports_light_dark_fixtures_without_writes(): void
    {
        $product = $this->product();
        for ($i = 0; $i < 12; $i++) {
            $amount = $i === 8 ? '5000.00' : ($i === 6 ? '900.00' : (string) (100 - $i));
            $this->sale($product, $amount, now()->subDays($i * 2)->setTime(9, 0)->toDateTimeString());
        }
        $this->sale($product, '0.25', '2026-10-24 10:00:00');
        $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        foreach (['light', 'dark'] as $theme) {
            $admin->update(['preferences' => ['theme' => $theme]]);
            $before = DB::table('sales')->orderBy('id')->get()->toJson();
            $response = $this->actingAs($admin)->get(route('reports'))->assertOk()
                ->assertSee('Daily Revenue Overview')->assertSee('Recent recorded daily sales totals.')
                ->assertSee('Highest Recorded Day')->assertDontSee('daily-snapshot-count')->assertDontSee('fa-trophy')
                ->assertSee('reportBuilderForm')->assertSee('report-timeframe')->assertSee('macroAnalyticsChart')
                ->assertSee('report-archive-results')->assertSee('Generate Report')
                ->assertDontSee('business-performance-insights-script')->assertDontSee('business-revenue-message');
            $this->assertCount(5, $response->viewData('dailySnapshot'));
            $this->assertSame($before, DB::table('sales')->orderBy('id')->get()->toJson());
            $this->fixture($theme.'.html', $response->getContent());
        }
    }

    private function product(): Product
    {
        return Product::create(['sku' => 'SNAPSHOT-'.str()->uuid(), 'product_name' => 'Daily snapshot fixture',
            'category' => 'Fixture', 'unit_price' => 100, 'in_stock' => 10, 'reorder_point' => 2, 'status' => 'Available']);
    }

    private function sale(Product $product, string $amount, string $date): Sale
    {
        return Sale::create(['product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => $amount,
            'created_at' => $date, 'updated_at' => $date]);
    }

    private function fixture(string $name, string $contents): void
    {
        $directory = getenv('KENS_DAILY_SNAPSHOT_FIXTURES');
        if (!$directory) return;
        $directory = \kb_group_directory($directory);
        $this->assertFileDoesNotExist($directory.'/'.$name);
        $stream = fopen($directory.'/'.$name, 'x');
        $this->assertNotFalse($stream);
        $this->assertSame(strlen($contents), fwrite($stream, $contents));
        fclose($stream);
    }
}
