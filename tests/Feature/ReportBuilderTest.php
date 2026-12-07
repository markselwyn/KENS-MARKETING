<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Report;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportBuilderTest extends TestCase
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
        $this->travelTo(now()->setDate(2026, 10, 24)->setTime(12, 0));
    }

    public function test_builder_renders_supported_options_and_preview_without_generating_a_report(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $product = Product::create(['sku' => 'PREVIEW-001', 'product_name' => 'Preview fixture product',
            'category' => 'Test', 'unit_price' => 100, 'in_stock' => 10, 'reorder_point' => 2, 'status' => 'Healthy']);
        foreach (range(0, 4) as $daysAgo) {
            Sale::create(['product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => 100,
                'created_at' => now()->subDays($daysAgo), 'updated_at' => now()->subDays($daysAgo)]);
        }

        foreach (['light', 'dark'] as $theme) {
            $admin->update(['preferences' => ['theme' => $theme]]);
            $response = $this->actingAs($admin)->get(route('reports'))->assertOk()
                ->assertSee('Report Preview')->assertSee('report-builder-preview-script')
                ->assertSee('Create a customized report with the data you need.')
                ->assertSee('Recent periods')->assertSee('Calendar quarters')
                ->assertSee('Quarter 4 (Oct - Dec, 2026)')->assertDontSee('value="custom"', false)
                ->assertSee('name="_token"', false)->assertSee(route('reports.generate'))
                ->assertSee('PDF Document')->assertSee('Excel Spreadsheet')->assertSee('Generate Report');
            $this->assertDatabaseCount('reports', 0);

            // Optional real Blade fixtures for the offline browser check.
            if ($directory = getenv('KENS_REPORT_BUILDER_FIXTURES')) {
                $resolved = realpath($directory);
                $root = realpath(storage_path('framework/testing'));
                $this->assertNotFalse($resolved);
                $this->assertStringStartsWith($root.DIRECTORY_SEPARATOR, $resolved);
                $this->assertFileDoesNotExist($resolved.'/builder-'.$theme.'.html');
                file_put_contents($resolved.'/builder-'.$theme.'.html', $response->getContent());
            }
        }
    }

    public function test_all_report_types_still_generate_pdf_and_excel_with_existing_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $product = Product::create(['sku' => 'BUILDER-001', 'product_name' => 'Builder fixture product',
            'category' => 'Test', 'unit_price' => 100, 'in_stock' => 10, 'reorder_point' => 2, 'status' => 'Healthy']);
        $sale = Sale::create(['product_id' => $product->id, 'quantity_sold' => 2,
            'total_amount' => 200, 'created_at' => now(), 'updated_at' => now()]);
        $originalSale = $sale->fresh()->getAttributes();
        $originalProduct = $product->fresh()->getAttributes();

        foreach (['sales_summary', 'inventory_audit', 'fast_slow', 'profit_margin'] as $type) {
            foreach (['pdf', 'excel'] as $format) {
                $this->actingAs($admin)->from(route('reports'))->post(route('reports.generate'), [
                    'report_type' => $type, 'timeframe' => 'this_month', 'format' => $format,
                ])->assertRedirect(route('reports'))->assertSessionHasNoErrors()->assertSessionHas('success');
                $report = Report::latest('id')->firstOrFail();
                $this->assertSame($type, $report->report_type);
                $this->assertSame($format, $report->format);
                $this->assertSame('2026-10-01', $report->period_start->toDateString());
                $this->assertSame('2026-10-31', $report->period_end->toDateString());
                if ($format === 'pdf') {
                    $pdfView = $this->get(route('reports.view', $report))->assertOk()
                        ->assertSee('Builder fixture product')->assertSee('html2pdf().set(opt)', false);
                    if ($type === 'profit_margin') {
                        $pdfView->assertSee('Estimated Gross Profit')->assertSee('153.85')->assertSee('46.15')
                            ->assertSee('Discounted sales may make them too high')
                            ->assertDontSee('Est. Cost (70%)')->assertDontSee('Net Profit (30%)');
                    }
                } else {
                    $download = $this->get(route('reports.download', $report))->assertOk();
                    $this->assertStringContainsString('Builder fixture product', $download->streamedContent());
                    $this->assertStringContainsString('text/csv', $download->headers->get('Content-Type'));
                    if ($type === 'profit_margin') {
                        $this->assertStringContainsString('200.00', $download->streamedContent());
                        $this->assertStringContainsString('Estimated COGS (100/130)', $download->streamedContent());
                        $this->assertStringContainsString('Estimated Gross Profit (30/130)', $download->streamedContent());
                        $this->assertStringContainsString('153.85', $download->streamedContent());
                        $this->assertStringContainsString('46.15', $download->streamedContent());
                        $this->assertStringContainsString('discounted sales may make this estimate too high', $download->streamedContent());
                        $this->assertStringNotContainsString('Net Profit 30%', $download->streamedContent());
                    }
                }
            }
        }

        $this->assertDatabaseCount('reports', 8);
        $this->assertEquals($originalSale, $sale->fresh()->getAttributes());
        $this->assertEquals($originalProduct, $product->fresh()->getAttributes());
    }

    public function test_unsupported_custom_range_is_still_rejected_and_selections_survive_validation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_approved' => true]));
        $this->from(route('reports'))->post(route('reports.generate'), [
            'report_type' => 'inventory_audit', 'timeframe' => 'custom', 'format' => 'excel',
        ])->assertRedirect(route('reports'))->assertSessionHasErrors('timeframe');
        $this->assertDatabaseCount('reports', 0);
        $response = $this->get(route('reports'))->assertOk()
            ->assertSee('value="excel" class="w-4 h-4 text-navy-700 focus:ring-navy-700 border-gray-300" checked', false);
        $this->assertMatchesRegularExpression('/<option\b[^>]*value="inventory_audit"[^>]*\bselected\b/', $response->getContent());
    }
}
