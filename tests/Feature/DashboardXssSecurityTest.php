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
    public function test_stock_insights_escape_product_names_and_preserve_formatting(string $payload, int $stock): void
    {
        $user = $this->user();
        $product = $this->product(['product_name' => $payload, 'in_stock' => $stock]);

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee(e($payload), false)
            ->assertDontSee($payload, false)
            ->assertViewHas('criticalItem', fn ($item) => $item->is($product));

        $xpath = $this->xpath($response->getContent());
        $insight = $xpath->query('//p[contains(@class, "leading-relaxed")]')->item(0);
        $strong = $xpath->query('.//strong', $insight);
        $this->assertSame($payload, $strong->item(0)->textContent);
        $this->assertSame($stock === 0 ? 'Out of Stock' : 'Limited Stock', $strong->item(1)->textContent);
        $this->assertNoInjectedElements($xpath);

        if ($stock === 0) {
            $this->assertSame($payload.' is currently Out of Stock. Restocking required.', $this->text($insight));
            $response->assertSee('text-red-400', false)->assertSee('bg-red-500 text-white', false);
        } else {
            $this->assertSame($payload.' has Limited Stock (2 remaining). Projected to stock out soon based on reorder point (5).', $this->text($insight));
            $response->assertSee('text-orange-400', false)->assertSee('bg-orange-500 text-white', false);
        }

        $response->assertViewHas('insight1Link', url('/inventory?status=limited_stock'))
            ->assertViewHas('insight1Btn', 'Review Restock Priority');
    }

    #[DataProvider('payloads')]
    public function test_category_insight_escapes_names_without_changing_revenue_text(string $payload): void
    {
        $product = $this->product(['category' => $payload]);
        $this->sale($product, 1250.50);

        $response = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()
            ->assertSee(e($payload), false)->assertDontSee($payload, false)
            ->assertViewHas('insight2Percentage', 100.0)
            ->assertViewHas('insight2Amount', '1,250.50')
            ->assertViewHas('insight2Link', url('/sales'));

        $xpath = $this->xpath($response->getContent());
        $insight = $xpath->query('//p[contains(@class, "leading-relaxed")]')->item(1);
        $this->assertSame($payload, $xpath->query('.//strong', $insight)->item(0)->textContent);
        $this->assertSame($payload.' category accounts for 100% of total gross revenue (₱1,250.50). Prioritize marketing and display space for this category.', $this->text($insight));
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
            ->assertViewHas('netProfit', 120.0)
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
    public function test_empty_optimal_and_zero_revenue_states_keep_existing_messages(?int $stock): void
    {
        if ($stock !== null) {
            $product = $this->product(['in_stock' => $stock]);
            $this->sale($product, 0);
        }

        $response = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()
            ->assertSee('Insufficient sales history to compute category trends. Record additional transactions in the Sales Module.')
            ->assertViewHas('insight2Btn', 'Go to Sales Module');

        if ($stock === null || $stock > 5) {
            $response->assertViewHas('insight1Title', 'Stock Levels Optimal')
                ->assertViewHas('insight1Badge', 'Available')
                ->assertViewHas('insight1Color', 'green')
                ->assertViewHas('insight1Link', url('/inventory'))
                ->assertSee('All products are currently <strong>Available</strong>', false);
        } else {
            $response->assertViewHas('insight1Badge', 'Out of Stock');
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

    #[DataProvider('roles')]
    public function test_dashboard_and_shared_navigation_keep_existing_role_behavior(string $role): void
    {
        $response = $this->actingAs($this->user($role))->get(route('dashboard'))->assertOk()
            ->assertSee('Dashboard Overview')->assertSee('Inventory')->assertSee('Search system globally...');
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

    private function exportBrowserFixture(string $name, string $html): void
    {
        $directory = getenv('XSS_BROWSER_FIXTURE_DIR');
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
