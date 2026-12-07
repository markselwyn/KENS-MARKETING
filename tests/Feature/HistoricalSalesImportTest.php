<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Report;
use App\Models\Sale;
use App\Models\User;
use App\Support\DailySalesSnapshot;
use App\Support\RevenueForecast;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class HistoricalSalesImportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_approved' => true]);
    }

    private function product(): Product
    {
        return Product::create([
            'sku' => 'HIST-001', 'product_name' => '43" Smart TV', 'category' => 'Electronics',
            'unit_price' => 25000, 'in_stock' => 12, 'reorder_point' => 5, 'status' => 'Healthy',
        ]);
    }

    private function csv(string $rows, string $header = 'Receipt No,Date,Product,Qty,Total Amount (PHP)'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('historical.csv', $header."\n".$rows);
    }

    private function previewAndConfirm(UploadedFile $file): void
    {
        $this->post(route('sales.import.preview'), ['data_origin' => 'historical_import', 'sales_file' => $file])->assertRedirect(route('sales.index'));
        $pending = session('pending_sales_import');
        $this->assertNotNull($pending);
        $this->post(route('sales.import.confirm'), ['preview_token' => $pending['token']])
            ->assertRedirect(route('sales.index'));
    }

    public function test_csv_preview_and_import_preserve_amount_date_receipt_and_entire_inventory(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $before = $product->fresh()->only(['in_stock', 'unit_price', 'reorder_point', 'status']);
        $restocks = DB::table('restocks')->count();
        $file = $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50');

        $this->post(route('sales.import.preview'), ['data_origin' => 'historical_import', 'sales_file' => $file])->assertRedirect(route('sales.index'));
        $this->assertSame(0, Sale::count(), 'Preview must not save sales.');
        $this->get(route('sales.index'))->assertOk()->assertSee('IMP-0001')->assertSee('36,000.50');
        $pending = session('pending_sales_import');
        $this->post(route('sales.import.confirm'), ['preview_token' => $pending['token']])
            ->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $this->assertSame('IMP-0001', $sale->receipt_number);
        $this->assertSame('2026-01-12', $sale->created_at->toDateString());
        $this->assertSame('historical_import', $sale->sale_source);
        $this->assertSame('43" Smart TV', $sale->import_product_name);
        $this->assertSame(2, $sale->quantity_sold);
        $this->assertEqualsWithDelta(36000.50, (float) $sale->total_amount, 0.001);
        $this->assertSame($product->id, $sale->product_id);
        $this->assertSame($before, $product->fresh()->only(array_keys($before)));
        $this->assertSame($restocks, DB::table('restocks')->count());
        $this->assertSame(1, DB::table('activity_log')->where('description', 'like', 'historical_import sales import:%')->count());
        $this->get(route('sales.index', ['search' => 'IMP-0001']))->assertOk()->assertSee('#IMP-0001');
    }

    public function test_repeated_product_sales_with_distinct_receipts_and_dates_import_separately(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $before = $product->fresh()->only(['in_stock', 'unit_price', 'reorder_point', 'status']);
        $rows = 'IMP-0001,2026-06-01,"43"" Smart TV",1,25000.00' . "\n"
            .'IMP-0002,2026-06-02,"43"" Smart TV",2,50000.00' . "\n"
            .'IMP-0003,2026-06-05,"43"" Smart TV",1,24000.00';

        $this->previewAndConfirm($this->csv($rows));

        $sales = Sale::orderBy('receipt_number')->get();
        $this->assertSame(['IMP-0001', 'IMP-0002', 'IMP-0003'], $sales->pluck('receipt_number')->all());
        $this->assertSame(['2026-06-01', '2026-06-02', '2026-06-05'], $sales->map(fn ($sale) => $sale->created_at->toDateString())->all());
        $this->assertSame([1, 2, 1], $sales->pluck('quantity_sold')->all());
        $this->assertEqualsWithDelta(99000, (float) $sales->sum('total_amount'), 0.001);
        $this->assertSame([$product->id, $product->id, $product->id], $sales->pluck('product_id')->all());
        $this->assertSame($before, $product->fresh()->only(array_keys($before)));
        $this->assertSame(0, DB::table('restocks')->count());

        $this->previewAndConfirm($this->csv($rows));
        $this->assertSame(3, Sale::count(), 'Re-import must use receipt identity, not product name.');
        $this->assertSame($before, $product->fresh()->only(array_keys($before)));
    }

    public function test_distinct_inventory_products_with_same_normalized_name_are_not_guessed(): void
    {
        $this->actingAs($this->admin());
        $first = $this->product();
        $second = Product::create([
            'sku' => 'HIST-002', 'product_name' => '  43"   SMART TV  ', 'category' => 'Electronics',
            'unit_price' => 26000, 'in_stock' => 9, 'reorder_point' => 5, 'status' => 'Healthy',
        ]);
        $before = Product::orderBy('id')->get(['id', 'in_stock', 'unit_price'])->toJson();

        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import',
            'sales_file' => $this->csv('IMP-0001,2026-06-01,"43"" Smart TV",1,25000.00'),
        ])->assertRedirect(route('sales.index'));

        $this->assertNotSame($first->id, $second->id);
        $pending = session('pending_sales_import');
        $this->assertFalse($pending['resolved']);
        $this->get(route('sales.index'))->assertOk()->assertSee('Apply Product Matches')
            ->assertSee('ID '.$first->id)->assertSee('ID '.$second->id)
            ->assertDontSee('<div id="sales-import-confirm-dialog"', false);
        $this->post(route('sales.import.confirm'), ['preview_token' => $pending['token']])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(0, Sale::count());
        $this->assertSame($before, Product::orderBy('id')->get(['id', 'in_stock', 'unit_price'])->toJson());
        $this->assertSame(0, DB::table('restocks')->count());
    }

    public function test_admin_resolves_each_ambiguous_receipt_and_import_preserves_transactions_and_inventory(): void
    {
        $this->actingAs($this->admin());
        $first = $this->product();
        $second = Product::create([
            'sku' => 'HIST-002', 'product_name' => '43" SMART TV', 'category' => 'Electronics',
            'unit_price' => 26000, 'in_stock' => 9, 'reorder_point' => 5, 'status' => 'Healthy',
        ]);
        $unique = Product::create([
            'sku' => 'HIST-003', 'product_name' => 'Radio', 'category' => 'Electronics',
            'unit_price' => 1000, 'in_stock' => 4, 'reorder_point' => 2, 'status' => 'Healthy',
        ]);
        $inventory = Product::orderBy('id')->get(['id', 'in_stock', 'unit_price', 'reorder_point'])->toJson();
        $rows = 'IMP-0655,2026-06-01,"43"" Smart TV",1,25000.00'."\n"
            .'IMP-0656,2026-06-02,"43"" Smart TV",2,49000.00'."\n"
            .'IMP-0657,2026-06-05,Radio,1,1000.00';
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import', 'sales_file' => $this->csv($rows),
        ])->assertRedirect(route('sales.index'));
        $pending = session('pending_sales_import');
        $this->assertFalse($pending['resolved']);
        $this->get(route('sales.index'))->assertOk()->assertSee('Excel row 2')
            ->assertSee('Excel row 3')->assertSee('HIST-001')->assertSee('HIST-002')
            ->assertSee('Current price')->assertDontSee('<div id="sales-import-confirm-dialog"', false);
        $this->assertSame(0, Sale::count());

        $this->post(route('sales.import.resolve'), [
            'preview_token' => $pending['token'], 'choices' => [2 => $first->id, 3 => $second->id],
        ])->assertRedirect(route('sales.index'));
        $resolved = session('pending_sales_import');
        $this->assertTrue($resolved['resolved']);
        $this->assertNotSame($pending['token'], $resolved['token']);
        $this->post(route('sales.import.confirm'), ['preview_token' => $pending['token']])
            ->assertSessionHasErrors('sales_file');
        $this->get(route('sales.index'))->assertOk()->assertSee('Final Confirm Import');
        $this->post(route('sales.import.confirm'), ['preview_token' => $resolved['token']])
            ->assertRedirect(route('sales.index'));

        $sales = Sale::orderBy('receipt_number')->get();
        $this->assertSame(['IMP-0655', 'IMP-0656', 'IMP-0657'], $sales->pluck('receipt_number')->all());
        $this->assertSame([$first->id, $second->id, $unique->id], $sales->pluck('product_id')->all());
        $this->assertSame(['2026-06-01', '2026-06-02', '2026-06-05'], $sales->map(fn ($sale) => $sale->created_at->toDateString())->all());
        $this->assertSame([1, 2, 1], $sales->pluck('quantity_sold')->all());
        $this->assertEqualsWithDelta(75000, (float) $sales->sum('total_amount'), 0.001);
        $this->assertSame($inventory, Product::orderBy('id')->get(['id', 'in_stock', 'unit_price', 'reorder_point'])->toJson());
        $this->assertSame(0, DB::table('restocks')->count());
    }

    public function test_invalid_or_missing_ambiguous_choices_cannot_confirm_or_change_stock(): void
    {
        $this->actingAs($this->admin());
        $first = $this->product();
        Product::create([
            'sku' => 'HIST-002', 'product_name' => '43" SMART TV', 'category' => 'Electronics',
            'unit_price' => 26000, 'in_stock' => 9, 'reorder_point' => 5, 'status' => 'Healthy',
        ]);
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import',
            'sales_file' => $this->csv('IMP-0655,2026-06-01,"43"" Smart TV",1,25000.00'),
        ])->assertRedirect(route('sales.index'));
        $token = session('pending_sales_import')['token'];
        foreach ([[2 => 999999], [2 => $first->id, 99 => $first->id]] as $choices) {
            $this->post(route('sales.import.resolve'), ['preview_token' => $token, 'choices' => $choices])
                ->assertSessionHasErrors('sales_file');
            $this->assertSame($token, session('pending_sales_import')['token']);
        }
        $this->post(route('sales.import.resolve'), ['preview_token' => $token, 'choices' => []])
            ->assertSessionHasErrors();
        $this->post(route('sales.import.confirm'), ['preview_token' => $token])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(0, Sale::count());
        $this->assertSame(12, $first->fresh()->in_stock);
    }

    public function test_selected_product_is_revalidated_and_receipt_reimport_skips_without_reselecting(): void
    {
        $this->actingAs($this->admin());
        $first = $this->product();
        $second = Product::create([
            'sku' => 'HIST-002', 'product_name' => '43" SMART TV', 'category' => 'Electronics',
            'unit_price' => 26000, 'in_stock' => 9, 'reorder_point' => 5, 'status' => 'Healthy',
        ]);
        $row = 'IMP-0655,2026-06-01,"43"" Smart TV",1,25000.00';
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import', 'sales_file' => $this->csv($row),
        ])->assertRedirect(route('sales.index'));
        $token = session('pending_sales_import')['token'];
        $this->post(route('sales.import.resolve'), [
            'preview_token' => $token, 'choices' => [2 => $first->id],
        ])->assertRedirect(route('sales.index'));
        $resolvedToken = session('pending_sales_import')['token'];
        $first->update(['product_name' => 'Former product']);
        $this->post(route('sales.import.confirm'), ['preview_token' => $resolvedToken])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(0, Sale::count());
        $this->assertSame(12, $first->fresh()->in_stock);
        $this->assertSame(9, $second->fresh()->in_stock);

        $first->update(['product_name' => '43" Smart TV']);
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import', 'sales_file' => $this->csv($row),
        ])->assertRedirect(route('sales.index'));
        $this->post(route('sales.import.resolve'), [
            'preview_token' => session('pending_sales_import')['token'], 'choices' => [2 => $first->id],
        ])->assertRedirect(route('sales.index'));
        $this->post(route('sales.import.confirm'), [
            'preview_token' => session('pending_sales_import')['token'],
        ])->assertRedirect(route('sales.index'));
        $this->assertSame(1, Sale::count());
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import', 'sales_file' => $this->csv($row),
        ])->assertRedirect(route('sales.index'));
        $this->assertTrue(session('pending_sales_import')['resolved']);
        $this->assertSame(1, Sale::count());
        $this->post(route('sales.import.confirm'), [
            'preview_token' => session('pending_sales_import')['token'],
        ])->assertRedirect(route('sales.index'));
        $this->assertSame(1, Sale::count());
    }

    public function test_possible_regular_sale_overlap_is_flagged_and_requires_explicit_review(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        Sale::create([
            'receipt_number' => 'RC-00001', 'sale_source' => 'regular',
            'product_id' => $product->id, 'quantity_sold' => 2, 'total_amount' => 36000.50,
            'created_at' => '2026-06-01 10:00:00',
        ]);
        $row = 'IMP-0655,2026-06-01,"43"" Smart TV",2,36000.50';
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import', 'sales_file' => $this->csv($row),
        ])->assertRedirect(route('sales.index'));
        $this->get(route('sales.index'))->assertOk()->assertSee('possible regular-sale overlap')
            ->assertSee('RC-00001')->assertSee('reviewed_overlaps');
        $this->post(route('sales.import.confirm'), [
            'preview_token' => session('pending_sales_import')['token'],
        ])->assertSessionHasErrors('sales_file');
        $this->assertSame(1, Sale::count());
        $this->assertSame(12, $product->fresh()->in_stock);

        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import', 'sales_file' => $this->csv($row),
        ])->assertRedirect(route('sales.index'));
        $this->post(route('sales.import.confirm'), [
            'preview_token' => session('pending_sales_import')['token'], 'reviewed_overlaps' => '1',
        ])->assertRedirect(route('sales.index'));
        $this->assertSame(2, Sale::count(), 'A reviewed overlap may be an independent sale.');
        $this->assertSame('IMP-0655', Sale::where('sale_source', 'historical_import')->firstOrFail()->receipt_number);
        $this->assertSame(12, $product->fresh()->in_stock);
    }

    public function test_new_regular_overlap_after_preview_makes_the_preview_stale(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import',
            'sales_file' => $this->csv('IMP-0655,2026-06-01,"43"" Smart TV",2,36000.50'),
        ])->assertRedirect(route('sales.index'));
        $token = session('pending_sales_import')['token'];
        Sale::create([
            'receipt_number' => 'RC-00001', 'sale_source' => 'regular',
            'product_id' => $product->id, 'quantity_sold' => 2, 'total_amount' => 36000.50,
            'created_at' => '2026-06-01 10:00:00',
        ]);
        $this->get(route('sales.index'))->assertOk()->assertSee('This preview is no longer current.');
        $this->post(route('sales.import.confirm'), [
            'preview_token' => $token, 'reviewed_overlaps' => '1',
        ])->assertSessionHasErrors('sales_file');
        $this->assertSame(['RC-00001'], Sale::pluck('receipt_number')->all());
    }

    public function test_conflict_after_product_resolution_rolls_back_the_entire_import(): void
    {
        $this->actingAs($this->admin());
        $first = $this->product();
        $second = Product::create([
            'sku' => 'HIST-002', 'product_name' => '43" SMART TV', 'category' => 'Electronics',
            'unit_price' => 26000, 'in_stock' => 9, 'reorder_point' => 5, 'status' => 'Healthy',
        ]);
        $rows = 'IMP-0655,2026-06-01,"43"" Smart TV",1,25000.00'."\n"
            .'IMP-0656,2026-06-02,"43"" Smart TV",1,25000.00';
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import', 'sales_file' => $this->csv($rows),
        ])->assertRedirect(route('sales.index'));
        $this->post(route('sales.import.resolve'), [
            'preview_token' => session('pending_sales_import')['token'],
            'choices' => [2 => $first->id, 3 => $second->id],
        ])->assertRedirect(route('sales.index'));
        $token = session('pending_sales_import')['token'];
        Sale::create([
            'receipt_number' => 'IMP-0656', 'sale_source' => 'historical_import',
            'import_product_name' => '43" Smart TV', 'product_id' => $second->id,
            'quantity_sold' => 1, 'total_amount' => 9999,
            'created_at' => '2026-06-02 00:00:00',
        ]);
        $this->post(route('sales.import.confirm'), ['preview_token' => $token])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(1, Sale::count());
        $this->assertNull(Sale::where('receipt_number', 'IMP-0655')->first());
        $this->assertSame(12, $first->fresh()->in_stock);
        $this->assertSame(9, $second->fresh()->in_stock);
    }

    public function test_demo_import_is_persistent_separate_and_does_not_change_inventory_or_business_totals(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $product = $this->product();
        $before = $product->fresh()->only(['in_stock', 'unit_price', 'reorder_point', 'status']);
        $file = $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50');
        $this->post(route('sales.import.preview'), [
            'data_origin' => Sale::DEMO_SOURCE, 'sales_file' => $file,
        ])->assertRedirect(route('sales.index'));
        $this->get(route('sales.index'))->assertSee('SIMULATED DEMO DATA');
        $pending = session('pending_sales_import');
        $this->post(route('sales.import.confirm'), ['preview_token' => $pending['token']])
            ->assertRedirect(route('sales.index'));

        $row = DB::table('sales')->where('receipt_number', 'IMP-0001')->first();
        $this->assertSame(Sale::DEMO_SOURCE, $row->sale_source);
        $this->assertSame('2026-01-12 00:00:00', $row->created_at);
        $this->assertSame(2, $row->quantity_sold);
        $this->assertEqualsWithDelta(36000.50, (float) $row->total_amount, 0.001);
        $this->assertSame($before, $product->fresh()->only(array_keys($before)));
        $this->assertSame(0, DB::table('restocks')->count());
        $this->assertSame(0, Sale::count());
        $this->assertSame(1, Sale::demoQuery()->count());
        $this->assertSame([], (new DailySalesSnapshot)->build(
            CarbonImmutable::parse('2026-01-13 12:00:00', 'Asia/Manila')));
        $this->assertSame('empty', (new RevenueForecast)->fromSales(
            CarbonImmutable::parse('2026-01-13 12:00:00', 'Asia/Manila'))['status']);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('36,000.50');
        $report = Report::create([
            'report_name' => 'Business sales only', 'report_type' => 'sales_summary',
            'timeframe' => 'q1', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31',
            'format' => 'csv', 'prepared_by' => $admin->name,
        ]);
        $this->assertStringNotContainsString('IMP-0001',
            $this->get(route('reports.download', $report->id))->assertOk()->streamedContent());
        $this->get(route('dss-insights'))->assertOk()->assertDontSee('36,000.50');
        $this->get(route('sales.index'))->assertOk()->assertDontSee('#IMP-0001');
        $this->get(route('sales.index', ['sales_context' => 'demo']))
            ->assertOk()->assertSee('SIMULATED DEMO DATA ONLY')->assertSee('#IMP-0001');
        $this->assertSame($before, $product->fresh()->only(array_keys($before)));
    }

    public function test_demo_reimport_skips_identical_receipt_and_rejects_origin_conflict(): void
    {
        $this->actingAs($this->admin());
        $this->product();
        $row = 'IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50';
        foreach ([1, 2] as $_) {
            $this->post(route('sales.import.preview'), [
                'data_origin' => Sale::DEMO_SOURCE, 'sales_file' => $this->csv($row),
            ])->assertRedirect(route('sales.index'));
            $pending = session('pending_sales_import');
            $this->post(route('sales.import.confirm'), ['preview_token' => $pending['token']])
                ->assertRedirect(route('sales.index'));
        }
        $this->assertSame(1, DB::table('sales')->count());
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import', 'sales_file' => $this->csv($row),
        ])->assertSessionHasErrors('sales_file');
        $this->assertSame(1, DB::table('sales')->count());
    }

    public function test_demo_receipt_does_not_advance_regular_rc_numbering(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $this->post(route('sales.import.preview'), [
            'data_origin' => Sale::DEMO_SOURCE,
            'sales_file' => $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'),
        ])->assertRedirect(route('sales.index'));
        $pending = session('pending_sales_import');
        $this->post(route('sales.import.confirm'), ['preview_token' => $pending['token']])
            ->assertRedirect(route('sales.index'));
        $this->post(route('sales.store'), ['product_id' => $product->id, 'quantity_sold' => 1])
            ->assertRedirect();

        $this->assertSame('RC-00001', Sale::firstOrFail()->receipt_number);
        $this->assertSame('IMP-0001', Sale::demoQuery()->firstOrFail()->receipt_number);
        $this->assertSame(11, $product->fresh()->in_stock);
    }

    public function test_receipt_migration_refuses_to_drop_demo_receipt_history(): void
    {
        $product = $this->product();
        DB::table('sales')->insert([
            'product_id' => $product->id, 'receipt_number' => 'IMP-0001',
            'sale_source' => Sale::DEMO_SOURCE, 'quantity_sold' => 1,
            'total_amount' => 100, 'created_at' => '2026-01-12 00:00:00',
        ]);
        $migration = require database_path('migrations/2026_10_26_000001_add_historical_sales_receipts.php');
        try {
            $migration->down();
            $this->fail('Receipt storage was removed while an imported receipt existed.');
        } catch (\RuntimeException) {
            $this->assertTrue(Schema::hasColumn('sales', 'receipt_number'));
            $this->assertSame('IMP-0001', DB::table('sales')->value('receipt_number'));
        }
    }

    public function test_import_requires_explicit_origin_and_demo_context_is_admin_only(): void
    {
        $this->product();
        $this->actingAs($this->admin())->post(route('sales.import.preview'), [
            'sales_file' => $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'),
        ])->assertSessionHasErrors('data_origin');
        $staff = User::factory()->create(['role' => 'staff', 'is_approved' => true]);
        $this->actingAs($staff)->get(route('sales.index', ['sales_context' => 'demo']))->assertForbidden();
        $this->assertSame(0, DB::table('sales')->count());
    }

    public function test_identical_reimport_is_skipped_and_conflicting_receipt_is_rejected(): void
    {
        $this->actingAs($this->admin());
        $this->product();
        $same = 'IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50';
        $this->previewAndConfirm($this->csv($same));
        $this->previewAndConfirm($this->csv($same));
        $this->assertSame(1, Sale::count());

        $this->post(route('sales.import.preview'), ['data_origin' => 'historical_import', 'sales_file' => $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36001.50')])
            ->assertRedirect()->assertSessionHasErrors('sales_file');
        $this->assertSame(1, Sale::count());
        $this->assertEqualsWithDelta(36000.50, (float) Sale::first()->total_amount, 0.001);
    }

    public function test_regular_sale_numbering_does_not_advance_for_imported_rows(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        Sale::create(['receipt_number' => 'RC-00001', 'product_id' => $product->id,
            'quantity_sold' => 1, 'total_amount' => 25000, 'created_at' => '2026-01-01 10:00:00']);
        DB::table('sales_receipt_counters')->where('name', 'regular')->update(['next_value' => 2]);

        $this->previewAndConfirm($this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'));
        $this->post(route('sales.store'), ['product_id' => $product->id, 'quantity_sold' => 1])
            ->assertRedirect();
        $this->assertSame('RC-00002', Sale::where('sale_source', 'regular')->latest('id')->first()->receipt_number);
        $this->assertSame(11, $product->fresh()->in_stock, 'Only the regular sale deducts stock.');
        $this->assertSame(3, Sale::count());
    }

    public function test_invalid_file_and_unmatched_product_do_not_create_sales(): void
    {
        $this->actingAs($this->admin());
        $this->product();
        $this->post(route('sales.import.preview'), ['data_origin' => 'historical_import', 'sales_file' => $this->csv('IMP-0001,2026-01-12,Unknown,2,100')])
            ->assertSessionHasErrors('sales_file');
        $this->post(route('sales.import.preview'), ['data_origin' => 'historical_import', 'sales_file' => $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,100', 'Wrong,Date,Product,Qty,Total')])
            ->assertSessionHasErrors('sales_file');
        $this->post(route('sales.import.preview'), ['data_origin' => 'historical_import', 'sales_file' => UploadedFile::fake()->createWithContent('bad.xlsx', 'not a workbook')])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(0, Sale::count());
    }

    public function test_invalid_dates_amounts_quantities_and_duplicate_file_receipts_are_rejected(): void
    {
        $this->actingAs($this->admin());
        $this->product();
        foreach ([
            'IMP-0001,2026-02-30,"43"" Smart TV",2,100.00',
            'IMP-0001,2026-01-12,"43"" Smart TV",0,100.00',
            'IMP-0001,2026-01-12,"43"" Smart TV",2,100.001',
            'IMP-0001,2026-01-12,"43"" Smart TV",2,100.00'."\n".
                'IMP-0001,2026-01-13,"43"" Smart TV",2,100.00',
        ] as $rows) {
            $this->post(route('sales.import.preview'), ['data_origin' => 'historical_import', 'sales_file' => $this->csv($rows)])
                ->assertSessionHasErrors('sales_file');
        }
        $this->assertSame(0, Sale::count());
    }

    public function test_conflict_appearing_after_preview_prevents_the_whole_batch(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $this->post(route('sales.import.preview'), ['data_origin' => 'historical_import', 'sales_file' => $this->csv(
            'IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'."\n".
            'IMP-0002,2026-01-13,"43"" Smart TV",1,18000.00'
        )])->assertRedirect(route('sales.index'));
        $token = session('pending_sales_import')['token'];
        Sale::create(['receipt_number' => 'IMP-0002', 'sale_source' => 'historical_import',
            'import_product_name' => '43" Smart TV', 'product_id' => $product->id,
            'quantity_sold' => 1, 'total_amount' => 19000,
            'created_at' => '2026-01-13 00:00:00']);

        $this->post(route('sales.import.confirm'), ['preview_token' => $token])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(1, Sale::count());
        $this->assertNull(Sale::where('receipt_number', 'IMP-0001')->first());
        $this->assertSame(12, $product->fresh()->in_stock);
    }

    public function test_import_stops_if_a_sales_insert_trigger_could_change_inventory(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $this->post(route('sales.import.preview'), ['data_origin' => 'historical_import', 'sales_file' => $this->csv(
            'IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'
        )])->assertRedirect(route('sales.index'));
        $token = session('pending_sales_import')['token'];
        DB::unprepared('CREATE TRIGGER sales_inventory_test AFTER INSERT ON sales BEGIN UPDATE products SET in_stock = in_stock - 1; END');

        $this->post(route('sales.import.confirm'), ['preview_token' => $token])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(0, Sale::count());
        $this->assertSame(12, $product->fresh()->in_stock);
    }

    public function test_imported_revenue_appears_in_dashboard_and_dated_report_export(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $this->product();
        $this->previewAndConfirm($this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'));
        $this->get(route('dashboard'))->assertOk()->assertSee('36,000.50')->assertSee('IMP-0001');
        $this->assertSame('36000.50', (new DailySalesSnapshot)->build(
            CarbonImmutable::parse('2026-01-13 12:00:00', 'Asia/Manila'))[0]['amount']);

        $report = Report::create([
            'report_name' => 'January Historical Sales', 'report_type' => 'sales_summary',
            'timeframe' => 'q1', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31',
            'format' => 'excel', 'prepared_by' => $admin->name,
        ]);
        $download = $this->get(route('reports.download', $report->id))->assertOk();
        $this->assertStringContainsString('IMP-0001,2026-01-12', $download->streamedContent());
        $this->assertStringContainsString('36000.5', $download->streamedContent());
    }

    public function test_xlsx_excel_date_cell_imports_original_calendar_date(): void
    {
        $this->actingAs($this->admin());
        $this->product();
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->fromArray(['Receipt No', 'Date', 'Product', 'Qty', 'Total Amount (PHP)'], null, 'A1');
        $sheet->fromArray(['IMP-0014', 46053, '43" Smart TV', 2, 36000.50], null, 'A2');
        $sheet->getStyle('B2')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $path = tempnam(sys_get_temp_dir(), 'kens-import-');
        try {
            (new Xlsx($book))->save($path);
            $this->previewAndConfirm(new UploadedFile($path, 'history.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true));
            $this->assertSame('2026-01-31', Sale::firstOrFail()->created_at->toDateString());
        } finally {
            $book->disconnectWorksheets();
            @unlink($path);
        }
    }

    public function test_import_requires_approved_admin_and_valid_preview_token(): void
    {
        $this->product();
        $staff = User::factory()->create(['role' => 'staff', 'is_approved' => true]);
        $this->actingAs($staff)->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import', 'sales_file' => $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'),
        ])->assertForbidden();
        $this->post(route('sales.import.confirm'), ['preview_token' => 'invalid'])->assertForbidden();
        $this->post(route('sales.import.resolve'), [
            'preview_token' => 'invalid', 'choices' => [2 => 1],
        ])->assertForbidden();

        $this->actingAs($this->admin())->post(route('sales.import.confirm'), ['preview_token' => 'invalid'])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(0, Sale::count());
    }

    public function test_cancel_discards_preview_without_saving_sales(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import',
            'sales_file' => $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'),
        ])->assertRedirect(route('sales.index'));
        $token = session('pending_sales_import')['token'];

        $this->post(route('sales.import.reset'), ['intent' => 'cancel'])
            ->assertRedirect(route('sales.index'));
        $this->assertNull(session('pending_sales_import'));
        $this->get(route('sales.index'))->assertOk()->assertDontSee('<div id="sales-import-confirm-dialog"', false);
        $this->post(route('sales.import.confirm'), ['preview_token' => $token])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(0, Sale::count());
        $this->assertSame(12, $product->fresh()->in_stock);
    }

    public function test_change_file_invalidates_old_token_and_requires_a_new_preview(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import',
            'sales_file' => $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'),
        ])->assertRedirect(route('sales.index'));
        $oldToken = session('pending_sales_import')['token'];

        $this->post(route('sales.import.reset'), ['intent' => 'change'])
            ->assertRedirect(route('sales.index'))->assertSessionHas('sales_import_open', true);
        $this->assertNull(session('pending_sales_import'));
        $this->post(route('sales.import.confirm'), ['preview_token' => $oldToken])
            ->assertSessionHasErrors('sales_file');

        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import',
            'sales_file' => $this->csv('IMP-0002,2026-01-13,"43"" Smart TV",1,18000.00'),
        ])->assertRedirect(route('sales.index'));
        $newToken = session('pending_sales_import')['token'];
        $this->assertNotSame($oldToken, $newToken);
        $this->post(route('sales.import.confirm'), ['preview_token' => $oldToken])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame($newToken, session('pending_sales_import')['token']);
        $this->post(route('sales.import.confirm'), ['preview_token' => $newToken])
            ->assertRedirect(route('sales.index'));
        $this->assertSame(['IMP-0002'], Sale::pluck('receipt_number')->all());
        $this->assertSame(12, $product->fresh()->in_stock);
    }

    public function test_invalid_replacement_file_cannot_leave_a_previous_preview_usable(): void
    {
        $this->actingAs($this->admin());
        $this->product();
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import',
            'sales_file' => $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'),
        ])->assertRedirect(route('sales.index'));
        $token = session('pending_sales_import')['token'];

        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import',
            'sales_file' => UploadedFile::fake()->createWithContent('replacement.csv', 'Wrong,columns'),
        ])->assertSessionHasErrors('sales_file');
        $this->assertNull(session('pending_sales_import'));
        $this->post(route('sales.import.confirm'), ['preview_token' => $token])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(0, Sale::count());
    }

    public function test_confirmation_dialog_displays_exact_file_count_and_amount_and_rejects_stale_preview(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $file = UploadedFile::fake()->createWithContent('February sales.csv',
            "Receipt No,Date,Product,Qty,Total Amount (PHP)\n".
            'IMP-0001,2026-02-01,"43"" Smart TV",1,100.10'."\n".
            'IMP-0002,2026-02-02,"43"" Smart TV",1,200.05');
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import', 'sales_file' => $file,
        ])->assertRedirect(route('sales.index'));
        $pending = session('pending_sales_import');
        $this->assertSame(['new_count' => 2, 'amount_cents' => 30015, 'formatted_amount' => '300.15'], $pending['summary']);
        $this->get(route('sales.index'))->assertOk()
            ->assertSee('February sales.csv')->assertSee('300.15')
            ->assertSee('<div id="sales-import-confirm-dialog"', false)->assertSee('Final Confirm Import')
            ->assertSee('Change File')->assertSee('Cancel');

        Sale::create([
            'receipt_number' => 'IMP-0002', 'sale_source' => 'historical_import',
            'import_product_name' => '43" Smart TV', 'product_id' => $product->id,
            'quantity_sold' => 1, 'total_amount' => '200.05',
            'created_at' => '2026-02-02 00:00:00',
        ]);
        $this->get(route('sales.index'))->assertOk()
            ->assertSee('This preview is no longer current.')
            ->assertDontSee('<div id="sales-import-confirm-dialog"', false);
        $this->post(route('sales.import.confirm'), ['preview_token' => $pending['token']])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(1, Sale::count());
        $this->assertSame(12, $product->fresh()->in_stock);
    }

    public function test_repeated_confirmation_uses_preview_only_once(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import',
            'sales_file' => $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'),
        ])->assertRedirect(route('sales.index'));
        $token = session('pending_sales_import')['token'];

        $this->post(route('sales.import.confirm'), ['preview_token' => $token])
            ->assertRedirect(route('sales.index'));
        $this->post(route('sales.import.confirm'), ['preview_token' => $token])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(1, Sale::count());
        $this->assertSame(1, DB::table('activity_log')->where('description', 'like', 'historical_import sales import:%')->count());
        $this->assertSame(12, $product->fresh()->in_stock);
    }

    public function test_changed_product_match_rejects_preview_even_when_count_and_amount_match(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $this->post(route('sales.import.preview'), [
            'data_origin' => 'historical_import',
            'sales_file' => $this->csv('IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'),
        ])->assertRedirect(route('sales.index'));
        $token = session('pending_sales_import')['token'];
        $product->update(['product_name' => 'Former product name']);
        Product::create([
            'sku' => 'HIST-002', 'product_name' => '43" Smart TV', 'category' => 'Electronics',
            'unit_price' => 25000, 'in_stock' => 8, 'reorder_point' => 5, 'status' => 'Healthy',
        ]);

        $this->get(route('sales.index'))->assertOk()->assertSee('This preview is no longer current.');
        $this->post(route('sales.import.confirm'), ['preview_token' => $token])
            ->assertSessionHasErrors('sales_file');
        $this->assertSame(0, Sale::count());
        $this->assertSame(12, $product->fresh()->in_stock);
    }

    public function test_sales_page_remains_available_before_receipt_migration(): void
    {
        $this->actingAs($this->admin());
        Schema::drop('sales_receipt_counters');
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropUnique(['receipt_number']);
            $table->dropColumn(['receipt_number', 'sale_source', 'import_product_name']);
        });

        $this->get(route('sales.index'))->assertOk()->assertSee('Import Sales')
            ->assertSee('Database update required before importing');
        $this->post(route('sales.import.preview'), ['data_origin' => 'historical_import', 'sales_file' => $this->csv(
            'IMP-0001,2026-01-12,"43"" Smart TV",2,36000.50'
        )])->assertStatus(503);
    }

    public function test_receipt_migration_backfills_legacy_rc_references_without_repricing_sales(): void
    {
        $product = $this->product();
        $migration = require database_path('migrations/2026_10_26_000001_add_historical_sales_receipts.php');
        $migration->down();
        $legacy = Sale::create([
            'product_id' => $product->id, 'quantity_sold' => 2, 'total_amount' => '1282.50',
            'created_at' => '2026-07-04 09:15:00', 'updated_at' => '2026-07-04 09:15:00',
        ]);
        $migration->up();

        $restored = Sale::findOrFail($legacy->id);
        $this->assertSame('RC-'.str_pad((string) $legacy->id, 5, '0', STR_PAD_LEFT), $restored->receipt_number);
        $this->assertSame('2026-07-04 09:15:00', $restored->created_at->format('Y-m-d H:i:s'));
        $this->assertEqualsWithDelta(1282.50, (float) $restored->total_amount, 0.001);
        $this->assertSame(2, $restored->quantity_sold);
        $this->assertSame($legacy->id + 1, (int) DB::table('sales_receipt_counters')->value('next_value'));
        $this->assertSame(12, $product->fresh()->in_stock);
    }
}
