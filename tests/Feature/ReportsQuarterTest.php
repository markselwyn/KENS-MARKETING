<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Report;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsQuarterTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_archive_uses_pagination_instead_of_a_vertical_scrollbar(): void
    {
        $admin = $this->admin();

        foreach (range(1, 11) as $number) {
            Report::create([
                'report_name' => "Pagination Report {$number}",
                'report_type' => 'sales_summary',
                'timeframe' => 'this_month',
                'format' => 'pdf',
                'prepared_by' => $admin->name,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('reports'))
            ->assertOk()
            ->assertViewHas('archives', fn ($archives) => $archives->perPage() === 10 && $archives->lastPage() === 2)
            ->assertSee('Page <span class="text-navy-900 font-bold">1</span> of <span class="text-navy-900 font-bold">2</span>', false)
            ->assertDontSee('overflow-y-auto locked-table-scroll', false)
            ->assertDontSee('height: 550px', false);
    }

    public function test_report_archive_searches_name_type_and_generated_date(): void
    {
        $admin = $this->admin();
        $matching = Report::create([
            'report_name' => 'August Executive Sales',
            'report_type' => 'sales_summary',
            'format' => 'pdf',
            'prepared_by' => $admin->name,
            'created_at' => '2026-08-12 10:00:00',
            'updated_at' => '2026-08-12 10:00:00',
        ]);
        Report::create([
            'report_name' => 'September Stock Review',
            'report_type' => 'inventory_audit',
            'format' => 'pdf',
            'prepared_by' => $admin->name,
            'created_at' => '2026-09-01 10:00:00',
            'updated_at' => '2026-09-01 10:00:00',
        ]);

        foreach (['August Executive', 'Sales Summary', 'Aug 12, 2026', '2026-08-12', 'August 2026'] as $search) {
            $this->actingAs($admin)
                ->get(route('reports', ['search' => $search]))
                ->assertOk()
                ->assertViewHas('archives', fn ($archives) => $archives->total() === 1 && $archives->first()->is($matching));
        }

        $this->actingAs($admin)
            ->get(route('reports'))
            ->assertOk()
            ->assertSee('Search name, type, or date...')
            ->assertSee('id="report-archive-results"', false)
            ->assertSee("resultsContainer.innerHTML = newResults.innerHTML", false)
            ->assertDontSee("tableContainer.innerHTML = doc.getElementById('report-archive-container').innerHTML", false);
    }

    public function test_only_reached_quarters_are_available_and_store_exact_boundaries(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-17 10:00:00'));
        $admin = $this->admin();
        $expected = [
            'q1' => ['2026-01-01', '2026-03-31'],
            'q2' => ['2026-04-01', '2026-06-30'],
            'q3' => ['2026-07-01', '2026-09-30'],
        ];

        $this->actingAs($admin)
            ->get(route('reports'))
            ->assertOk()
            ->assertSee('value="q1"', false)
            ->assertSee('value="q2"', false)
            ->assertSee('value="q3"', false)
            ->assertDontSee('value="q4"', false);

        foreach ($expected as $timeframe => [$start, $end]) {
            $this->actingAs($admin)->post(route('reports.generate'), [
                'report_type' => 'sales_summary',
                'timeframe' => $timeframe,
                'format' => 'pdf',
            ])->assertRedirect();

            $report = Report::where('timeframe', $timeframe)->firstOrFail();
            $this->assertSame($start, $report->period_start->format('Y-m-d'));
            $this->assertSame($end, $report->period_end->format('Y-m-d'));
        }

        $this->actingAs($admin)->post(route('reports.generate'), [
            'report_type' => 'sales_summary',
            'timeframe' => 'q4',
            'format' => 'pdf',
        ])->assertSessionHasErrors('timeframe');

        $this->assertDatabaseMissing('reports', ['timeframe' => 'q4']);

        Carbon::setTestNow();
    }

    public function test_each_report_type_uses_the_correct_quarter_data(): void
    {
        $admin = $this->admin();
        $product = $this->product('QTR-001', 'Quarter Product');
        $unusedProduct = $this->product('QTR-002', 'No Sales Product');

        Sale::create([
            'product_id' => $product->id,
            'customer_name' => 'Q1 Customer',
            'quantity_sold' => 2,
            'total_amount' => 100,
            'created_at' => Carbon::parse('2026-03-31 23:59:59'),
            'updated_at' => Carbon::parse('2026-03-31 23:59:59'),
        ]);
        Sale::create([
            'product_id' => $product->id,
            'customer_name' => 'Q2 Customer',
            'quantity_sold' => 3,
            'total_amount' => 200,
            'created_at' => Carbon::parse('2026-04-01 00:00:00'),
            'updated_at' => Carbon::parse('2026-04-01 00:00:00'),
        ]);

        $salesReport = $this->report('sales_summary', 'q1', '2026-01-01', '2026-03-31');
        $salesData = $this->actingAs($admin)->get(route('reports.view', $salesReport))->viewData('data');
        $this->assertCount(1, $salesData);
        $this->assertSame('Q1 Customer', $salesData->first()->customer_name);

        $profitReport = $this->report('profit_margin', 'q2', '2026-04-01', '2026-06-30');
        $profitData = $this->actingAs($admin)->get(route('reports.view', $profitReport))->viewData('data');
        $this->assertCount(1, $profitData);
        $this->assertSame('Q2 Customer', $profitData->first()->customer_name);

        $movementReport = $this->report('fast_slow', 'q1', '2026-01-01', '2026-03-31');
        $movementData = $this->actingAs($admin)->get(route('reports.view', $movementReport))->viewData('data');
        $this->assertEquals(2, $movementData->firstWhere('product_name', 'Quarter Product')->total_qty);
        $this->assertEquals(0, $movementData->firstWhere('product_name', 'No Sales Product')->total_qty);

        $inventoryReport = $this->report('inventory_audit', 'q1', '2026-01-01', '2026-03-31');
        $inventoryData = $this->actingAs($admin)->get(route('reports.view', $inventoryReport))->viewData('data');
        $this->assertTrue($inventoryData->contains($product));
        $this->assertTrue($inventoryData->contains($unusedProduct));
    }

    public function test_movement_report_uses_the_dss_non_moving_rule(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-17 10:00:00'));
        $admin = $this->admin();
        $nonMovingProduct = $this->product('MOVE-001', 'Non-Moving Product');
        $slowMovingProduct = $this->product('MOVE-002', 'Slow-Moving Product');
        $neverSoldProduct = $this->product('MOVE-003', 'Never-Sold Product');

        $neverSoldProduct->timestamps = false;
        $neverSoldProduct->created_at = Carbon::parse('2026-01-01 10:00:00');
        $neverSoldProduct->updated_at = Carbon::parse('2026-01-01 10:00:00');
        $neverSoldProduct->save();

        Sale::create([
            'product_id' => $nonMovingProduct->id,
            'customer_name' => 'Old Customer',
            'quantity_sold' => 1,
            'total_amount' => 50,
            'created_at' => Carbon::parse('2026-05-01 10:00:00'),
            'updated_at' => Carbon::parse('2026-05-01 10:00:00'),
        ]);
        Sale::create([
            'product_id' => $slowMovingProduct->id,
            'customer_name' => 'Recent Customer',
            'quantity_sold' => 1,
            'total_amount' => 50,
            'created_at' => Carbon::parse('2026-07-01 10:00:00'),
            'updated_at' => Carbon::parse('2026-07-01 10:00:00'),
        ]);

        $report = $this->report('fast_slow', 'this_month', '2026-08-01', '2026-08-31');
        $response = $this->actingAs($admin)->get(route('reports.view', $report));
        $movementData = $response->viewData('data');

        $this->assertSame('Non-Moving', $movementData->firstWhere('product_name', 'Non-Moving Product')->movement_status);
        $this->assertSame('Non-Moving', $movementData->firstWhere('product_name', 'Never-Sold Product')->movement_status);
        $this->assertSame('Slow Moving', $movementData->firstWhere('product_name', 'Slow-Moving Product')->movement_status);
        $response->assertSee('Non-Moving');

        $this->actingAs($admin)
            ->get(route('reports'))
            ->assertSee('Fast/Slow/Non-Moving Products (DSS)');

        $download = $this->actingAs($admin)->get(route('reports.download', $report));
        $this->assertStringContainsString('Non-Moving', $download->streamedContent());

        Carbon::setTestNow();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_approved' => true]);
    }

    private function product(string $sku, string $name): Product
    {
        return Product::create([
            'sku' => $sku,
            'product_name' => $name,
            'category' => 'Test',
            'unit_price' => 50,
            'in_stock' => 10,
            'reorder_point' => 2,
            'status' => 'Healthy',
        ]);
    }

    private function report(string $type, string $timeframe, string $start, string $end): Report
    {
        return Report::create([
            'report_name' => strtoupper($timeframe).' Test Report',
            'report_type' => $type,
            'timeframe' => $timeframe,
            'period_start' => Carbon::parse($start)->startOfDay(),
            'period_end' => Carbon::parse($end)->endOfDay(),
            'format' => 'pdf',
            'prepared_by' => 'Test Admin',
        ]);
    }
}
