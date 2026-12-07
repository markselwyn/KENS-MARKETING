<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Report;
use App\Models\Sale;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardXssSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Refuse all fixture writes unless the database and services are isolated.
        $this->assertTrue($this->app->environment('testing'));
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertNull(config('database.connections.sqlite.url'));
        $this->assertContains(config('activitylog.database_connection'), [null, 'sqlite']);
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));

        DB::purge('sqlite');
        $this->withoutVite();
        $this->travelTo(now()->setDate(2026, 10, 11)->setTime(12, 0));

        // Minimal in-memory tables; no migrations, seeders or production data.
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('staff');
            $table->boolean('is_approved')->default(false);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_seen')->nullable();
            $table->text('profile_photo_path')->nullable();
            $table->text('preferences')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('product_name');
            $table->string('category');
            $table->decimal('unit_price', 10, 2);
            $table->integer('in_stock');
            $table->integer('reorder_point');
            $table->string('status');
            $table->timestamp('promo_applied_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id');
            $table->string('customer_name')->nullable();
            $table->integer('quantity_sold');
            $table->decimal('total_amount', 10, 2);
            $table->timestamps();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->string('report_name');
            $table->string('report_type');
            $table->string('format');
            $table->string('prepared_by')->default('Test');
            $table->timestamps();
        });
    }

    #[DataProvider('stockPayloads')]
    public function test_restock_kpi_escapes_product_names_and_preserves_inventory_link(string $payload, int $stock): void
    {
        $user = $this->user();
        $product = $this->product(['product_name' => $payload, 'in_stock' => $stock]);
        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee(e($payload), false)->assertDontSee($payload, false)
            ->assertViewHas('criticalItem', fn ($item) => $item->is($product))
            ->assertViewHas('lowStockCount', 1);
        $xpath = $this->xpath($response->getContent());
        $this->assertSame($payload.' ('.$stock.' left)', $this->text($xpath->query('//*[@id="restock-priority"]')->item(0)));
        $this->assertSame(1, $xpath->query('//a[contains(@class,"dashboard-restock-link") and contains(@href,"/inventory?status=limited_stock")]')->length);
        $this->assertSame(4, $xpath->query('//*[@data-kpi]')->length);
        $this->assertNoInjectedElements($xpath);
        $response->assertDontSee('Smart Insights');
    }

    #[DataProvider('payloads')]
    public function test_category_legend_and_chart_escape_names_without_changing_revenue(string $payload): void
    {
        $product = $this->product(['category' => $payload]);
        $this->sale($product, 1250.50);
        $response = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()
            ->assertSee(e($payload), false)->assertDontSee($payload, false)
            ->assertViewHas('categoryVelocity', fn ($items) => (float) $items->first()->total_sales === 1250.50)
            ->assertSee('1,250.50')->assertSee('100.0%');
        $xpath = $this->xpath($response->getContent());
        $this->assertSame($payload, $xpath->query('//*[@data-category-name]')->item(0)->textContent);
        $this->assertSame(1, $xpath->query('//*[@id="dashboardCategoryChart"]')->length);
        $this->assertNoInjectedElements($xpath);
    }

    public static function payloads(): array
    {
        return [
            'image handler' => ['<img src="data:image/png;base64,broken" data-xss-probe onerror="window.__xssExecuted=true">'],
            'svg handler' => ['<svg data-xss-probe onload="window.__xssExecuted=true"></svg>'],
            'closing tag' => ['</strong><span data-xss-probe>probe</span>'],
            'punctuation and unicode' => ['Ken\'s "Special" & <Coffee> — café'],
        ];
    }

    public static function stockPayloads(): array
    {
        $cases = [];
        foreach (self::payloads() as $name => [$payload]) {
            $cases[$name.' out of stock'] = [$payload, 0];
            $cases[$name.' limited stock'] = [$payload, 2];
        }

        return $cases;
    }

    #[DataProvider('currentWeekDates')]
    public function test_weekly_trend_runs_monday_through_sunday_without_future_sales(string $today, string $monday, string $sunday, array $expectedSales, float $expectedTotal): void
    {
        $this->travelTo(\Carbon\Carbon::parse($today)->setTime(12, 0));
        $product = $this->product();
        $start = \Carbon\Carbon::parse($monday);
        $end = \Carbon\Carbon::parse($sunday);
        foreach ([
            [$start->copy()->subDay()->endOfDay(), 900],
            [$start->copy()->startOfDay(), 100],
            [$start->copy()->addDays(2)->setTime(14, 0), 200],
            [$end->copy()->endOfDay(), 300],
            [$end->copy()->addDay()->startOfDay(), 800],
        ] as [$date, $amount]) {
            $this->sale($product, $amount, ['created_at' => $date]);
        }

        $this->actingAs($this->user())->get(route('dashboard'))->assertOk()
            ->assertViewHas('labels7', ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'])
            ->assertViewHas('data7', fn ($values) => array_map('floatval', $values) === $expectedSales)
            ->assertViewHas('total7', fn ($value) => (float) $value === $expectedTotal)
            ->assertSee('<option value="7days" selected>This Week</option>', false);
    }

    public static function currentWeekDates(): array
    {
        return [
            'Monday' => ['2026-10-19', '2026-10-19', '2026-10-25', [100.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0], 100.0],
            'Wednesday' => ['2026-10-21', '2026-10-19', '2026-10-25', [100.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0], 100.0],
            'Sunday' => ['2026-10-25', '2026-10-19', '2026-10-25', [100.0, 0.0, 200.0, 0.0, 0.0, 0.0, 0.0], 300.0],
            'year boundary' => ['2027-01-01', '2026-12-28', '2027-01-03', [100.0, 0.0, 200.0, 0.0, 0.0, 0.0, 0.0], 300.0],
        ];
    }

    public function test_dashboard_calculations_stock_selection_and_chart_data_are_preserved(): void
    {
        $critical = $this->product(['in_stock' => 0, 'category' => 'Drinks']);
        $healthy = $this->product(['in_stock' => 20, 'category' => 'Drinks']);
        $limited = $this->product(['in_stock' => 1, 'category' => 'Pantry']);
        $this->sale($critical, 200);
        $this->sale($healthy, 100);
        $this->sale($limited, 100, ['created_at' => now()->subDays(40)]);

        $this->actingAs($this->user())->get(route('dashboard'))->assertOk()
            ->assertViewHas('grossRevenue', fn ($value) => (float) $value === 400.0)
            ->assertViewHas('estimatedGrossProfit', '92.31')
            ->assertViewHas('totalOrders', 3)
            ->assertViewHas('avgOrderValue', 400 / 3)
            ->assertViewHas('lowStockCount', 2)
            ->assertViewHas('priorityRestock', $critical->product_name.' (0 left)')
            ->assertViewHas('criticalItem', fn ($item) => $item->is($critical))
            ->assertViewHas('categoryVelocity', fn ($items) => $items->pluck('category')->all() === ['Drinks', 'Pantry'])
            ->assertViewHas('maxCategorySales', fn ($value) => (float) $value === 300.0)
            ->assertViewHas('insight2Percentage', 75.0)
            ->assertViewHas('insight2Amount', '300.00')
            ->assertViewHas('total7', fn ($value) => (float) $value === 300.0)
            ->assertViewHas('total30', fn ($value) => (float) $value === 300.0)
            ->assertViewHas('totalYear', fn ($value) => (float) $value === 400.0)
            ->assertViewHas('labels7', fn ($labels) => count($labels) === 7)
            ->assertViewHas('labels30', fn ($labels) => count($labels) === 4)
            ->assertViewHas('labelsYear', fn ($labels) => count($labels) === 12)
            ->assertViewHas('recentTransactions', fn ($items) => $items->count() === 3)
            ->assertSee('id="revenueChart"', false)
            ->assertSee('id="timeframe-selector"', false);
    }

    #[DataProvider('emptyStates')]
    public function test_empty_optimal_and_zero_revenue_states_remain_truthful(?int $stock): void
    {
        if ($stock !== null) {
            $product = $this->product(['in_stock' => $stock]);
            $this->sale($product, 0);
        }
        $response = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()
            ->assertSee('No category sales to display yet.')->assertDontSee('Smart Insights')
            ->assertViewHas('grossRevenue', fn ($value) => (float) $value === 0.0)
            ->assertViewHas('dashboardPeakDaily', [0, 0, 0, 0, 0, 0])
            ->assertViewHas('dashboardPeakWeekly', [0, 0, 0, 0, 0, 0, 0]);
        $response->assertViewHas('lowStockCount', $stock === 0 ? 1 : 0);
        if ($stock === null || $stock > 5) {
            $response->assertSee('All stock levels optimal');
        }
    }

    public static function emptyStates(): array
    {
        return ['empty inventory' => [null], 'healthy stock' => [20], 'zero revenue' => [0]];
    }

    public function test_global_search_keeps_untrusted_text_as_json_data(): void
    {
        $payload = self::payloads()['image handler'][0];
        $product = $this->product([
            'product_name' => 'XSSProbe1 '.$payload,
            'sku' => 'XSSProbe1 </p><svg data-xss-probe></svg>',
        ]);
        $this->sale($product, 100);
        $report = Report::create([
            'report_name' => 'XSSProbe1 '.self::payloads()['svg handler'][0],
            'report_type' => 'sales_summary',
            'format' => 'pdf',
        ]);

        $response = $this->actingAs($this->user())->getJson(route('global.search', ['query' => 'XSSProbe1']))
            ->assertOk()->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('products.0.product_name', $product->product_name)
            ->assertJsonPath('products.0.sku', $product->sku)
            ->assertJsonPath('sales.0.product.product_name', $product->product_name)
            ->assertJsonPath('reports.0.report_name', $report->report_name);

        $this->assertSame(['products', 'sales', 'reports'], array_keys($response->json()));
        $this->assertSame($payload, substr($response->json('products.0.product_name'), strlen('XSSProbe1 ')));
    }

    public function test_global_search_preserves_result_limits_and_supported_product_fields(): void
    {
        for ($index = 0; $index < 4; $index++) {
            $product = $this->product(['product_name' => 'LimitNeedle1 '.$index]);
            $this->sale($product, 100, ['id' => 10 + $index]);
            Report::create(['report_name' => 'LimitNeedle1 '.$index, 'report_type' => 'sales_summary', 'format' => 'pdf']);
        }

        $this->actingAs($this->user())->getJson(route('global.search', ['query' => 'LimitNeedle1']))
            ->assertOk()->assertJsonCount(3, 'products')->assertJsonCount(3, 'sales')->assertJsonCount(3, 'reports');

        $product = $this->product(['sku' => 'NeedleSKU', 'category' => 'NeedleCategory']);
        foreach (['NeedleSKU', 'NeedleCategory'] as $query) {
            $this->getJson(route('global.search', ['query' => $query]))
                ->assertOk()->assertJsonPath('products.0.id', $product->id);
        }

        $this->getJson(route('global.search', ['query' => 'x']))
            ->assertExactJson(['products' => [], 'sales' => [], 'reports' => []]);
    }

    public function test_global_search_finds_customers_and_product_sales_without_exposing_full_sale_records(): void
    {
        $product = $this->product(['product_name' => 'Breeze Arm Chair', 'sku' => 'BREEZE-31']);
        $sale = $this->sale($product, 3500, ['customer_name' => 'Maria Santos']);
        $this->actingAs($this->user());

        foreach (['Maria Santos', 'Breeze Arm Chair', 'BREEZE-31'] as $term) {
            $this->getJson(route('global.search', ['query' => $term]))
                ->assertOk()->assertJsonPath('sales.0.id', $sale->id)
                ->assertJsonPath('sales.0.product.product_name', 'Breeze Arm Chair')
                ->assertJsonMissingPath('sales.0.total_amount')
                ->assertJsonMissingPath('sales.0.customer_name');
        }
    }

    public function test_global_search_includes_stored_import_receipts_but_excludes_demo_sales(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('receipt_number')->nullable();
            $table->string('sale_source')->nullable();
            $table->string('import_product_name')->nullable();
        });
        Schema::create('sales_receipt_counters', function (Blueprint $table) {
            $table->string('name')->primary();
            $table->unsignedBigInteger('next_value');
        });
        $product = $this->product(['product_name' => 'Current Inventory Name']);
        $import = $this->sale($product, 120, [
            'receipt_number' => 'IMP-0655', 'sale_source' => 'historical_import',
            'import_product_name' => 'Original Chair Name',
        ]);
        $this->sale($product, 200, [
            'receipt_number' => 'IMP-0656', 'sale_source' => Sale::DEMO_SOURCE,
            'import_product_name' => 'Demo Only Name',
        ]);
        $this->actingAs($this->user());

        foreach (['IMP-0655', 'Original Chair Name'] as $term) {
            $this->getJson(route('global.search', ['query' => $term]))
                ->assertOk()->assertJsonPath('sales.0.id', $import->id)
                ->assertJsonPath('sales.0.receipt_number', 'IMP-0655');
        }
        $this->getJson(route('global.search', ['query' => 'Demo Only Name']))
            ->assertOk()->assertJsonCount(0, 'sales');
    }

    #[DataProvider('roles')]
    public function test_dashboard_and_shared_navigation_keep_existing_role_behavior(string $role): void
    {
        $response = $this->actingAs($this->user($role))->get(route('dashboard'))->assertOk()
            ->assertSee('Dashboard Overview')->assertSee('Inventory')->assertSee('Search products, transactions, or reports...');
        if ($role === 'admin') {
            $response->assertSee('Security Hub');
        } else {
            $response->assertDontSee('Security Hub');
        }
    }

    public static function roles(): array
    {
        return ['admin' => ['admin'], 'staff' => ['staff'], 'manager' => ['manager']];
    }

    public function test_guests_still_cannot_access_dashboard_or_search(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->getJson(route('global.search', ['query' => 'probe']))->assertUnauthorized();
    }

    public function test_isolated_browser_fixtures_contain_the_actual_blade_renderer(): void
    {
        $product = $this->product([
            'product_name' => 'XSSProbe1 '.self::payloads()['image handler'][0],
            'category' => 'XSSProbe1 '.self::payloads()['svg handler'][0],
            'sku' => 'XSSProbe1 </p><span data-xss-probe>SKU</span>',
            'in_stock' => 0,
        ]);
        $this->sale($product, 100);
        Report::create(['report_name' => 'XSSProbe1 '.self::payloads()['svg handler'][0], 'report_type' => 'sales_summary', 'format' => 'pdf']);

        foreach (['admin', 'staff', 'manager'] as $role) {
            $user = $this->user($role);
            $response = $this->actingAs($user)->get(route('dashboard'))->assertOk()
                ->assertSee('function renderResults(data, query)', false);
            $this->assertNoInjectedElements($this->xpath($response->getContent()));
            $this->exportBrowserFixture($role.'.html', $response->getContent());
        }

        $response = $this->getJson(route('global.search', ['query' => 'XSSProbe1']))->assertOk();
        $this->exportBrowserFixture('search.json', $response->getContent());

        $product->update(['in_stock' => 2]);
        $response = $this->get(route('dashboard'))->assertOk();
        $this->exportBrowserFixture('limited.html', $response->getContent());

        // All deletions below are confined to the guarded in-memory fixture.
        Sale::query()->delete();
        Product::query()->delete();
        Report::query()->delete();
        $response = $this->get(route('dashboard'))->assertOk();
        $this->exportBrowserFixture('empty.html', $response->getContent());
    }



    public function test_category_periods_aggregate_recorded_revenue_and_units_with_calendar_boundaries(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-21 12:00:00'));
        $product = $this->product(['category' => 'Furniture', 'unit_price' => 99999]);
        foreach ([
            '2026-08-31 12:00:00', '2026-09-21 23:59:59', '2026-09-22 00:00:00',
            '2026-09-30 23:59:59', '2026-10-01 00:00:00', '2026-10-18 23:59:59',
            '2026-10-19 00:00:00', '2026-10-21 00:00:00', '2026-10-21 23:59:59',
            '2026-10-25 23:59:59', '2026-10-26 00:00:00', '2026-11-01 00:00:00',
        ] as $index => $date) {
            $this->sale($product, ($index + 1) * 10, ['quantity_sold' => $index + 1, 'created_at' => $date]);
        }
        $response = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()
            ->assertViewHas('grossRevenue', fn ($value) => (float) $value === 780.0)
            ->assertViewHas('totalOrders', 12);
        $periods = $response->viewData('dashboardCategoryPeriods');
        $this->assertSame(['today', 'week', 'month', '30days', 'all'], array_keys($periods));
        foreach (['today' => [170.0, 17], 'week' => [340.0, 34], 'month' => [560.0, 56], '30days' => [420.0, 42], 'all' => [780.0, 78]] as $period => [$revenue, $units]) {
            $this->assertCount(1, $periods[$period]);
            $this->assertSame('Furniture', $periods[$period]->first()['label']);
            $this->assertSame($revenue, $periods[$period]->first()['revenue']);
            $this->assertSame($units, $periods[$period]->first()['units']);
        }
        $xpath = $this->xpath($response->getContent());
        $this->assertSame(['today', 'week', 'month', '30days', 'all'], array_map(
            fn ($node) => $node->getAttribute('value'),
            iterator_to_array($xpath->query('//*[@id="category-period-selector"]/option'))
        ));
        $this->assertSame(2, $xpath->query('//*[@data-category-metric]')->length);
        $response->assertDontSee('Custom Range');
    }

    public function test_category_units_can_rank_products_outside_the_revenue_top_four(): void
    {
        foreach (['A' => [1000, 1], 'B' => [900, 2], 'C' => [800, 3], 'D' => [700, 4], 'E' => [100, 90]] as $category => [$revenue, $units]) {
            $this->sale($this->product(['category' => $category]), $revenue, ['quantity_sold' => $units]);
        }
        $response = $this->actingAs($this->user())->get(route('dashboard'))->assertOk();
        $this->assertSame(['A', 'B', 'C', 'D'], $response->viewData('categoryVelocity')->pluck('category')->all());
        $rows = $response->viewData('dashboardCategoryPeriods')['all'];
        $this->assertCount(5, $rows);
        $this->assertSame('E', $rows->sortByDesc('units')->first()['label']);
        $this->assertSame(100, $rows->sum('units'));
        $this->assertSame(3500.0, $rows->sum('revenue'));
    }

    public function test_category_week_crosses_the_year_and_empty_periods_remain_empty(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-01 12:00:00'));
        $product = $this->product();
        foreach (['2026-12-27 23:59:59' => 900, '2026-12-28 00:00:00' => 100, '2027-01-03 23:59:59' => 200, '2027-01-04 00:00:00' => 800] as $date => $amount) {
            $this->sale($product, $amount, ['created_at' => $date]);
        }
        $periods = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()->viewData('dashboardCategoryPeriods');
        $this->assertSame(300.0, $periods['week']->sum('revenue'));
        $this->assertSame(2, $periods['week']->sum('units'));
        $this->assertCount(0, $periods['today']);
    }

    public function test_dashboard_sections_kpis_links_and_functional_periods_are_present(): void
    {
        $product = $this->product();
        $this->sale($product, 1234.50);
        $response = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['Recorded Revenue', 'Estimated Gross Profit', 'Total Orders', 'Items to Restock'])
            ->assertSee('Sales &amp; Estimated Gross Profit Trend', false)->assertSee('Peak Hour Tracker')
            ->assertSee('Sales by Category')->assertSee('Recent Transactions')
            ->assertDontSee('Smart Insights')->assertDontSee('Avg. Order Value');
        $xpath = $this->xpath($response->getContent());
        $this->assertSame(4, $xpath->query('//*[@data-kpi]')->length);
        $this->assertSame(3, $xpath->query('//*[@id="timeframe-selector"]/option')->length);
        $this->assertSame(['7days', '30days', 'year'], array_map(
            fn ($node) => $node->getAttribute('value'),
            iterator_to_array($xpath->query('//*[@id="timeframe-selector"]/option'))
        ));
        $this->assertSame('1', $xpath->query('//*[@data-kpi="orders"]')->item(0)->textContent);
        $this->assertSame(2, $xpath->query('//a[contains(@href,"/sales") and (contains(@class,"dashboard-view-all") or ancestor::table[contains(@class,"dashboard-table")])]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="dashboard-daily-peak" and @aria-pressed="true"]')->length);
        $response->assertSee('period.estimatedGrossProfit.map(', false)
            ->assertSee('total')->assertSee('PHP');
    }

    public function test_dashboard_peak_uses_existing_sales_revenue_buckets_and_calendar_week(): void
    {
        $product = $this->product();
        foreach ([8, 10, 12, 14, 16, 18] as $index => $hour) {
            $this->sale($product, ($index + 1) * 100, ['created_at' => now()->setTime($hour, 0)]);
        }
        $this->sale($product, 700, ['created_at' => now()->setTime(4, 0)]);
        $this->sale($product, 1000, ['created_at' => now()->subDay()]);
        $this->sale($product, 2000, ['created_at' => now()->subWeek()]);
        $this->actingAs($this->user())->get(route('dashboard'))->assertOk()
            ->assertViewHas('dashboardPeakDaily', fn ($values) => array_map('floatval', $values) === [100.0, 200.0, 300.0, 400.0, 500.0, 600.0])
            ->assertViewHas('dashboardPeakWeekly', fn ($values) => array_map('floatval', $values) === [0.0, 0.0, 0.0, 0.0, 0.0, 1000.0, 2800.0])
            ->assertSee('revenue by time bucket (PHP)')->assertDontSee('Number of orders per hour');
    }


    public function test_recent_transactions_show_only_the_latest_ten_rows(): void
    {
        $product = $this->product();
        $ids = [];
        for ($i = 0; $i < 11; $i++) {
            $ids[] = $this->sale($product, 100 + $i, ['created_at' => now()->subMinutes(11 - $i)])->id;
        }
        $response = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()
            ->assertViewHas('recentTransactions', fn ($items) => $items->pluck('id')->all() === array_reverse(array_slice($ids, 1)));
        $this->assertSame(10, $this->xpath($response->getContent())->query('//table[contains(@class,"dashboard-table")]/tbody/tr')->length);
    }

    #[DataProvider('compactCategoryAmounts')]
    public function test_category_total_abbreviation_preserves_the_exact_amount(float $amount, string $display): void
    {
        $product = $this->product();
        $this->sale($product, $amount);
        $response = $this->actingAs($this->user())->get(route('dashboard'))->assertOk();
        $node = $this->xpath($response->getContent())->query('//*[@data-category-total]')->item(0);
        $this->assertNotNull($node);
        $this->assertSame('PHP '.number_format($amount, 2), $node->getAttribute('title'));
        $this->assertSame(number_format($amount, 2, '.', ''), $node->getAttribute('data-category-total'));
        $this->assertStringEndsWith($display, $node->textContent);
        $response->assertViewHas('categoryVelocity', fn ($items) => abs((float) $items->first()->total_sales - $amount) < .00001);
    }

    public static function compactCategoryAmounts(): array
    {
        return ['unabbreviated' => [123.45, '123.45'], 'thousands' => [1540.25, '1.5K'], 'millions' => [2500000.35, '2.5M']];
    }

    public function test_export_populated_dashboard_preview_from_isolated_sales(): void
    {
        $products = [];
        foreach (['Furniture' => 'Display shelf', 'Appliances' => 'Office fan', 'Home essentials' => 'Foam cushion', 'Audio' => 'Portable radio'] as $category => $name) {
            $products[] = $this->product(['category' => $category, 'product_name' => $name, 'in_stock' => count($products) < 2 ? 2 : 30]);
        }
        $amounts = [12000, 18000, 35000, 48000, 24000, 15000];
        for ($day = 6; $day >= 0; $day--) {
            foreach ([8, 10, 12, 14, 16, 18] as $index => $hour) {
                $this->sale($products[($day + $index) % 4], $amounts[$index] * (1 + $day * .08), [
                    'quantity_sold' => 1 + $index % 3,
                    'customer_name' => 'Preview customer '.($day * 6 + $index + 1),
                    'created_at' => now()->subDays($day)->setTime($hour, 0),
                ]);
            }
        }
        $response = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()
            ->assertViewHas('totalOrders', 42)->assertViewHas('lowStockCount', 2)
            ->assertViewHas('recentTransactions', fn ($items) => $items->count() === 10);
        $this->exportBrowserFixture('overview.html', $response->getContent());
    }

    private function exportBrowserFixture(string $name, string $html): void
    {
        $directory = getenv('KENS_DASHBOARD_FIXTURE_DIR') ?: getenv('XSS_BROWSER_FIXTURE_DIR');
        if ($directory === false || $directory === '') {
            return;
        }

        $resolved = realpath($directory);
        $this->assertNotFalse($resolved);
        $this->assertStringStartsWith(realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR, $resolved.DIRECTORY_SEPARATOR);
        $this->assertSame(strlen($html), file_put_contents($resolved.DIRECTORY_SEPARATOR.$name, $html));
    }

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_approved' => true]);
    }

    private function product(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'sku' => 'TEST-'.str()->uuid(),
            'product_name' => 'Test Product',
            'category' => 'Test Category',
            'unit_price' => 100,
            'in_stock' => 0,
            'reorder_point' => 5,
            'status' => 'Available',
        ], $attributes));
    }

    private function sale(Product $product, float $amount, array $attributes = []): Sale
    {
        return Sale::create(array_merge([
            'product_id' => $product->id,
            'customer_name' => 'Test Customer',
            'quantity_sold' => 1,
            'total_amount' => $amount,
        ], $attributes));
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new DOMXPath($document);
    }

    private function assertNoInjectedElements(DOMXPath $xpath): void
    {
        $this->assertSame(0, $xpath->query('//*[@data-xss-probe or @onerror or @onload]')->length);
    }

    private function text(\DOMNode $node): string
    {
        return preg_replace('/\s+/u', ' ', trim($node->textContent));
    }
}
