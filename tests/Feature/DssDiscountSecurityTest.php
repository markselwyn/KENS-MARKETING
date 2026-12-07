<?php

namespace Tests\Feature;

use App\Imports\ProductsImport;
use App\Models\Product;
use App\Models\User;
use App\Support\DssDiscount;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class DssDiscountSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Existing security-test guards: fail before any fixture or migration writes.
        $this->assertTrue($this->app->environment('testing'));
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertNull(config('database.connections.sqlite.url'));
        $this->assertContains(config('activitylog.database_connection'), [null, 'sqlite']);
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));
        // Even an accidental non-SQLite connection must fail before connecting.
        foreach (config('database.connections') as $name => $connection) {
            if ($name !== 'sqlite') {
                config(["database.connections.{$name}.driver" => 'forbidden-in-dss-security-tests']);
            }
        }
        DB::purge('sqlite');
        $this->withoutVite();
        $this->travelTo(now()->setDate(2026, 10, 22)->setTime(12, 0));

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role');
            $table->boolean('is_approved')->default(false);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_seen')->nullable();
            $table->text('preferences')->nullable();
            $table->text('profile_photo_path')->nullable();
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
        // Exercise the actual new migration exclusively against guarded :memory: SQLite.
        $this->revisionMigration()->up();
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id');
            $table->string('customer_name')->nullable();
            $table->integer('quantity_sold');
            $table->decimal('total_amount', 10, 2);
            $table->timestamps();
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->nullableMorphs('subject');
            $table->nullableMorphs('causer');
            $table->json('properties')->nullable();
            $table->string('event')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Product::flushEventListeners();
        Activity::flushEventListeners();
        parent::tearDown();
    }

    #[DataProvider('unauthorizedUsers')]
    public function test_unauthorized_requests_change_neither_prices_nor_audits(?string $role, bool $approved, bool $revoked): void
    {
        $product = $this->product();
        if ($role !== null) {
            $this->actingAs($this->user(['role' => $role, 'is_approved' => $approved, 'revoked_at' => $revoked ? now() : null]));
        }
        $before = $product->fresh()->getAttributes();
        $response = $this->postJson(route('dss.apply-discount'), ['product_id' => $product->id, 'new_price' => 0]);
        $response->assertStatus($role === null ? 401 : 403);
        $this->assertSame($before, $product->fresh()->getAttributes());
        $this->assertDatabaseCount('activity_log', 0);
    }

    public static function unauthorizedUsers(): array
    {
        return [
            'guest' => [null, false, false], 'staff' => ['staff', true, false],
            'pending staff' => ['staff', false, false], 'revoked staff' => ['staff', false, true],
            'other role' => ['manager', true, false], 'pending admin' => ['admin', false, false],
            'revoked admin' => ['admin', true, true],
        ];
    }

    #[DataProvider('invalidDiscounts')]
    public function test_invalid_percentages_are_rejected_without_writes(mixed $percent): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        $data['discount_percent'] = $percent;
        $before = $product->fresh()->getAttributes();
        $this->actingAs($admin)->postJson(route('dss.apply-discount'), $data)
            ->assertUnprocessable()->assertJsonValidationErrors('discount_percent');
        $this->assertUnchanged($product, $before);
    }

    public static function invalidDiscounts(): array
    {
        return array_map(fn ($value) => [$value], [-5, 0, 1, 6, 49, 51, 100, 999, 5.5, 'abc', null, [10]]);
    }

    #[DataProvider('allowedDiscounts')]
    public function test_approved_discount_uses_centavos_and_records_one_audit(int $percent): void
    {
        $product = $this->product(['unit_price' => '123.45']);
        $admin = $this->user();
        $expected = intdiv(12345 * (100 - $percent) + 50, 100);
        $this->actingAs($admin)->from(route('dss-insights'))->post(route('dss.apply-discount'), $this->payload($product, $admin, $percent))
            ->assertRedirect(route('dss-insights'))->assertSessionHas('success');
        $this->assertSame($expected, DssDiscount::centavos((string) $product->fresh()->unit_price));
        $this->assertSame(1, (int) $product->fresh()->price_revision);
        $this->assertSame(now()->toDateTimeString(), $product->fresh()->promo_applied_at);
        $audit = Activity::sole();
        $this->assertTrue($audit->causer->is($admin));
        $this->assertTrue($audit->subject->is($product));
        $this->assertSame('discount_applied', $audit->properties['action']);
        $this->assertSame(12345, $audit->properties['details']['old_price_centavos']);
        $this->assertSame($expected, $audit->properties['details']['new_price_centavos']);
        $this->assertSame($percent, $audit->properties['details']['discount_percent']);
        $this->assertSame(1, $audit->properties['details']['new_revision']);
        $this->assertSame(now()->addDays(14)->toIso8601String(), $audit->properties['details']['monitor_until']);
    }

    public static function allowedDiscounts(): array
    {
        return array_map(fn ($value) => [$value], range(5, 50, 5));
    }

    public function test_client_prices_and_missing_confirmation_are_rejected(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        $before = $product->fresh()->getAttributes();
        foreach ([-1, 0, '0.001', 90, 100000, null] as $price) {
            $this->actingAs($admin)->postJson(route('dss.apply-discount'), [...$data, 'new_price' => $price])
                ->assertUnprocessable()->assertJsonValidationErrors('new_price');
            $this->assertUnchanged($product, $before);
        }
        unset($data['confirmed']);
        $this->postJson(route('dss.apply-discount'), $data)->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->assertUnchanged($product, $before);
    }

    public function test_missing_tampered_expired_future_and_wrong_identity_snapshots_are_rejected(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        $snapshot = json_decode(base64_decode(explode('.', $data['snapshot'])[0]), true);
        $before = $product->fresh()->getAttributes();
        $otherAdmin = $this->user();
        $otherProduct = $this->product();
        $invalidTokens = ['', 'broken', $data['snapshot'].'x',
            DssDiscount::snapshot($product, $otherAdmin), DssDiscount::snapshot($otherProduct, $admin),
            $this->signed([...$snapshot, 'expires_at' => now()->getTimestamp(), 'issued_at' => now()->getTimestamp() - 900]),
            $this->signed([...$snapshot, 'issued_at' => now()->getTimestamp() + 1, 'expires_at' => now()->getTimestamp() + 901]),
            $this->signed([...$snapshot, 'expires_at' => now()->getTimestamp() + 901]),
            $this->signed([...$snapshot, 'centavos' => 0]), $this->signed([...$snapshot, 'centavos' => -1]),
            $this->signed([...$snapshot, 'revision' => -1]), $this->signed([...$snapshot, 'revision' => '0']),
            $this->signed([...$snapshot, 'purpose' => 'different-action']),
        ];
        foreach ($invalidTokens as $token) {
            $this->actingAs($admin)->postJson(route('dss.apply-discount'), [...$data, 'snapshot' => $token])
                ->assertUnprocessable()->assertJsonValidationErrors('snapshot');
            $this->assertUnchanged($product, $before);
        }
        // Alter a signed field while preserving the original signature.
        $tampered = explode('.', $data['snapshot']);
        $tampered[0] = base64_encode(json_encode([...$snapshot, 'centavos' => 1]));
        $this->postJson(route('dss.apply-discount'), [...$data, 'snapshot' => implode('.', $tampered)])
            ->assertUnprocessable();
        $this->assertUnchanged($product, $before);
        $this->travel(15)->minutes();
        $this->postJson(route('dss.apply-discount'), $data)->assertUnprocessable();
        $this->assertUnchanged($product, $before);
    }

    public function test_signed_price_and_revision_must_match_current_database_values(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        $snapshot = json_decode(base64_decode(explode('.', $data['snapshot'])[0]), true);
        $before = $product->fresh()->getAttributes();
        foreach ([['centavos' => 20000], ['revision' => 1]] as $change) {
            $this->actingAs($admin)->postJson(route('dss.apply-discount'), [...$data, 'snapshot' => $this->signed([...$snapshot, ...$change])])
                ->assertConflict();
            $this->assertUnchanged($product, $before);
        }
    }

    public function test_replayed_or_competing_previews_cannot_apply_twice(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $first = $this->payload($product, $admin);
        $second = $this->payload($product, $admin, 20);
        $this->actingAs($admin)->postJson(route('dss.apply-discount'), $first)->assertOk();
        $before = $product->fresh()->getAttributes();
        foreach ([$first, $second] as $data) {
            $this->postJson(route('dss.apply-discount'), $data)->assertConflict();
            $this->assertUnchanged($product, $before, 1);
        }
    }

    public function test_atomic_check_rejects_a_price_changed_after_the_controller_read(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        $changed = false;
        Product::retrieved(function ($retrieved) use ($product, &$changed) {
            if (! $changed && $retrieved->id === $product->id) {
                $changed = true;
                DB::table('products')->where('id', $product->id)->update(['unit_price' => '200.00']);
            }
        });
        $this->actingAs($admin)->postJson(route('dss.apply-discount'), $data)->assertConflict();
        $this->assertEquals(200, $product->fresh()->unit_price);
        $this->assertSame(1, (int) $product->fresh()->price_revision);
        $this->assertDatabaseCount('activity_log', 0);
    }

    public function test_raw_bulk_upserts_and_same_second_price_reversions_advance_revisions(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        DB::table('products')->where('id', $product->id)->update(['unit_price' => 200]);
        $this->assertSame(1, (int) $product->fresh()->price_revision);
        Product::whereKey($product->id)->update(['unit_price' => 300]);
        $this->assertSame(2, (int) $product->fresh()->price_revision);
        DB::table('products')->updateOrInsert(['sku' => $product->sku], ['unit_price' => 100]);
        $this->assertSame(3, (int) $product->fresh()->price_revision);
        $before = $product->fresh()->getAttributes();
        $this->actingAs($admin)->postJson(route('dss.apply-discount'), $data)->assertConflict();
        $this->assertUnchanged($product, $before);
        DB::table('products')->where('id', $product->id)->update(['in_stock' => 12]);
        DB::table('products')->where('id', $product->id)->update(['unit_price' => '100.00']);
        $this->assertSame(3, (int) $product->fresh()->price_revision);
    }

    public function test_inventory_and_actual_excel_import_path_invalidate_previews(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        $this->actingAs($admin)->post(route('inventory.update'), [
            'id' => $product->id, 'sku' => $product->sku, 'product_name' => $product->product_name,
            'category' => $product->category, 'unit_price' => 150, 'in_stock' => 10, 'reorder_point' => 5,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, (int) $product->fresh()->price_revision);
        $before = $product->fresh()->getAttributes();
        $this->postJson(route('dss.apply-discount'), $data)->assertConflict();
        $this->assertUnchanged($product, $before, 1);
        $newPreview = $this->payload($product, $admin);
        $import = new ProductsImport;
        $import->sheets()[0]->collection(collect([collect([
            'description' => 'Imported product', 'brand' => 'Test', 'product_inventory_code' => $product->sku,
            'unit_price' => '175.25', 'quantity_in_stock' => 20,
        ])]));
        $this->assertSame(1, $import->updated);
        $this->assertSame(2, (int) $product->fresh()->price_revision);
        $this->assertEquals(175.25, $product->fresh()->unit_price);
        $before = $product->fresh()->getAttributes();
        $this->postJson(route('dss.apply-discount'), $newPreview)->assertConflict();
        $this->assertUnchanged($product, $before, 1);
    }

    public function test_multirow_bulk_upsert_tracks_each_price_without_model_events(): void
    {
        $first = $this->product();
        $second = $this->product();
        DB::table('products')->whereIn('id', [$first->id, $second->id])->update(['unit_price' => 200]);
        foreach ([$first, $second] as $product) {
            $this->assertSame(1, (int) $product->fresh()->price_revision);
        }
        DB::table('products')->upsert([
            [...$first->fresh()->getAttributes(), 'unit_price' => 250],
            [...$second->fresh()->getAttributes(), 'unit_price' => 300],
        ], ['sku'], ['unit_price']);
        foreach ([$first, $second] as $product) {
            $this->assertSame(2, (int) $product->fresh()->price_revision);
        }
    }

    public function test_stock_only_changes_do_not_invalidate_a_legitimate_discount(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        DB::table('products')->where('id', $product->id)->update(['in_stock' => 20]);
        $this->actingAs($admin)->postJson(route('dss.apply-discount'), $data)->assertOk();
        $this->assertSame(20, $product->fresh()->in_stock);
        $this->assertEquals(90, $product->fresh()->unit_price);
        $this->assertSame(1, (int) $product->fresh()->price_revision);
        $this->assertDatabaseCount('activity_log', 1);
    }

    public function test_rounding_and_existing_invalid_prices_cannot_create_free_or_negative_sales(): void
    {
        $admin = $this->user();
        foreach (['0', '-1', '0.01'] as $price) {
            $product = $this->product(['unit_price' => $price]);
            $before = $product->fresh()->getAttributes();
            $data = $this->payload($product, $admin, 50);
            $this->actingAs($admin)->postJson(route('dss.apply-discount'), $data)->assertUnprocessable();
            $this->assertUnchanged($product, $before);
        }
        $product = $this->product(['unit_price' => '0.03']);
        $this->postJson(route('dss.apply-discount'), $this->payload($product, $admin, 50))->assertOk();
        $this->assertSame(2, DssDiscount::centavos((string) $product->fresh()->unit_price));
    }

    #[DataProvider('auditFailures')]
    public function test_audit_failure_rolls_back_price_revision_and_promo_and_token_can_be_retried(string $event): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        $before = $product->fresh()->getAttributes();
        Activity::{$event}(static fn () => throw new \RuntimeException('Deliberate audit failure'));
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->postJson(route('dss.apply-discount'), $data);
            $this->fail('Audit failure must abort the transaction.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Deliberate audit failure', $error->getMessage());
        }
        $this->assertUnchanged($product, $before);
        Activity::flushEventListeners();
        $this->postJson(route('dss.apply-discount'), $data)->assertOk();
        $this->assertDatabaseCount('activity_log', 1);
    }

    public static function auditFailures(): array
    {
        return [['creating'], ['created']];
    }

    public function test_missing_revision_trigger_fails_closed_and_rolls_back(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        $before = $product->fresh()->getAttributes();
        DB::unprepared('DROP TRIGGER products_price_revision_update');
        $this->actingAs($admin)->postJson(route('dss.apply-discount'), $data)->assertStatus(503);
        $this->assertUnchanged($product, $before);
    }

    public function test_disabled_or_separate_connection_auditing_fails_closed(): void
    {
        // Exercise the controller's audit rejection without the unrelated last-seen write
        // trying to use the deliberately forbidden audit configuration first.
        $this->withoutMiddleware(\App\Http\Middleware\TrackUserActivity::class);
        $originalAuditConnection = config('activitylog.database_connection');
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        $before = $product->fresh()->getAttributes();
        activity()->disableLogging();
        $this->actingAs($admin)->postJson(route('dss.apply-discount'), $data)->assertStatus(503);
        $this->assertUnchanged($product, $before);
        activity()->enableLogging();
        config(['activitylog.database_connection' => 'forbidden-audit-connection']);
        try {
            $this->postJson(route('dss.apply-discount'), $data)->assertStatus(503);
        } finally {
            config(['activitylog.database_connection' => $originalAuditConnection]);
        }
        $this->assertUnchanged($product, $before);
    }

    public function test_sales_use_the_authorized_price_and_preserve_stock_and_historical_sales(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $this->actingAs($admin)->post(route('sales.store'), ['product_id' => $product->id, 'quantity_sold' => 1])->assertSessionHasNoErrors();
        $this->post(route('dss.apply-discount'), $this->payload($product, $admin))->assertSessionHasNoErrors();
        $this->post(route('sales.store'), ['product_id' => $product->id, 'quantity_sold' => 2, 'total_amount' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales', ['product_id' => $product->id, 'quantity_sold' => 1, 'total_amount' => 100]);
        $this->assertDatabaseHas('sales', ['product_id' => $product->id, 'quantity_sold' => 2, 'total_amount' => 180]);
        $this->assertSame(7, $product->fresh()->in_stock);
        $this->assertSame(1, (int) $product->fresh()->price_revision);
    }

    public function test_rendered_admin_and_staff_previews_do_not_write_and_export_isolated_browser_fixtures(): void
    {
        $product = $this->product();
        $before = $product->fresh()->getAttributes();
        foreach (['admin', 'staff'] as $role) {
            $user = $this->user(['role' => $role]);
            $response = $this->actingAs($user)->get(route('dss-insights', ['simulate_id' => $product->id]))->assertOk()
                ->assertSee('What-If Simulator')->assertDontSee('name="new_price"', false);
            $response->assertSee('Apply Discount to System')->assertSee('id="applyDiscountButton" disabled', false);
            $this->assertLessThan(strpos($response->getContent(), 'id="applyDiscountButton"'), strpos($response->getContent(), 'dss-simulator-outcome'));
            if ($role === 'admin') {
                $response->assertSee('id="confirmApplyDiscount"', false)
                    ->assertViewHas('simulatorProducts', fn ($items) => filled($items->first()->discount_snapshot));
            } else {
                $response->assertDontSee('id="confirmApplyDiscount"', false)
                    ->assertViewHas('simulatorProducts', fn ($items) => blank($items->first()->discount_snapshot));
            }
            $this->assertUnchanged($product, $before);
            $this->exportFixture($role, $response->getContent());
        }
    }

    public function test_restock_card_and_list_share_the_same_top_up_and_leave_inventory_unchanged(): void
    {
        $product = $this->product(['in_stock' => 3, 'reorder_point' => 5, 'status' => 'Limited Stock']);
        $before = $product->getAttributes();

        $response = $this->actingAs($this->user(['role' => 'staff']))->get(route('dss-insights'))->assertOk()
            ->assertViewHas('analysisAvailable', true)
            ->assertSee('Suggested top-up: 7 units to reach a target stock of 10 units.')
            ->assertSee('Suggested Top-Up Qty')
            ->assertSee('Target: 10 total')
            ->assertDontSee('Generate a restock order for');

        $this->assertSame(
            ['target_stock' => 10, 'top_up' => 7, 'status' => 'ready'],
            $response->viewData('restockSuggestions')[$product->id],
        );
        $this->assertSame($before, $product->fresh()->getAttributes());
        $this->assertDatabaseCount('activity_log', 0);
    }

    public function test_restock_boundaries_invalid_values_and_stock_ceiling_do_not_suggest_unsafe_orders(): void
    {
        $zero = $this->product(['in_stock' => 0, 'reorder_point' => 0, 'status' => 'Out of Stock']);
        $threshold = $this->product(['in_stock' => 5, 'reorder_point' => 5, 'status' => 'Limited Stock']);
        $nearMaximum = $this->product(['in_stock' => 999999, 'reorder_point' => 999999, 'status' => 'Limited Stock']);
        $atMaximum = $this->product(['in_stock' => 1000000, 'reorder_point' => 1000000, 'status' => 'Limited Stock']);
        $negativeStock = $this->product(['in_stock' => -1, 'reorder_point' => 5, 'status' => 'Limited Stock']);
        $invalidThreshold = $this->product(['in_stock' => 1, 'reorder_point' => 1000001, 'status' => 'Limited Stock']);
        $before = DB::table('products')->orderBy('id')->get()->toJson();

        $response = $this->actingAs($this->user(['role' => 'staff']))->get(route('dss-insights'))->assertOk()
            ->assertViewHas('analysisAvailable', true)
            ->assertSee('needs review before a restock can be suggested.')
            ->assertSee('Stock data needs review before a safe top-up can be suggested.')
            ->assertSee('At maximum stock; review reorder point');
        $suggestions = $response->viewData('restockSuggestions');

        $this->assertSame(['target_stock' => 10, 'top_up' => 10, 'status' => 'ready'], $suggestions[$zero->id]);
        $this->assertSame(['target_stock' => 10, 'top_up' => 5, 'status' => 'ready'], $suggestions[$threshold->id]);
        $this->assertSame(['target_stock' => 1000000, 'top_up' => 1, 'status' => 'ready'], $suggestions[$nearMaximum->id]);
        $this->assertSame(['target_stock' => 1000000, 'top_up' => 0, 'status' => 'no_order'], $suggestions[$atMaximum->id]);
        $this->assertSame(['target_stock' => null, 'top_up' => null, 'status' => 'invalid'], $suggestions[$negativeStock->id]);
        $this->assertSame(['target_stock' => null, 'top_up' => null, 'status' => 'invalid'], $suggestions[$invalidThreshold->id]);
        $this->assertSame($before, DB::table('products')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('activity_log', 0);
    }

    public function test_successful_empty_analysis_is_distinct_from_a_failed_inventory_query(): void
    {
        $user = $this->user(['role' => 'staff']);
        $this->actingAs($user)->get(route('dss-insights'))->assertOk()
            ->assertViewHas('analysisAvailable', true)
            ->assertSee('No restocks required.')
            ->assertSee('No products available to simulate.')
            ->assertDontSee('Inventory analysis is temporarily unavailable.');

        DB::table('sales')->insert([
            'product_id' => 999,
            'quantity_sold' => 1,
            'total_amount' => 100,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);
        Schema::drop('products'); // The configured connection is guarded SQLite :memory:.

        $this->get(route('dss-insights'))->assertOk()
            ->assertViewHas('analysisAvailable', false)
            ->assertViewHas('revenueForecast', fn ($result) => $result['status'] === 'ready')
            ->assertSee('Inventory analysis is temporarily unavailable.')
            ->assertSee('Product selection is temporarily unavailable.')
            ->assertDontSee('Capital allocation is healthy.')
            ->assertDontSee('No restocks required.')
            ->assertDontSee('SQLSTATE');
    }

    public function test_special_characters_are_escaped_as_data_and_keep_the_discount_snapshot(): void
    {
        $sku = "SKU'\"&<>\\A";
        $name = "O'Brien \"Amp & <tag>\" \\B\nSecond line";
        $product = $this->product(['sku' => $sku, 'product_name' => $name]);
        $admin = $this->user();
        $before = $product->getAttributes();

        $response = $this->actingAs($admin)->get(route('dss-insights'))->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('data-label="'.e($sku.' - '.$name).'"', $html);
        $this->assertStringContainsString("document.getElementById('simOptionsList').addEventListener('click'", $html);
        $this->assertStringNotContainsString('onclick="selectSimProduct(', $html);
        $this->assertStringNotContainsString('addslashes(', $html);
        $this->assertNotEmpty($response->viewData('simulatorProducts')->first()->discount_snapshot);
        $this->assertSame($before, $product->fresh()->getAttributes());
        $this->assertDatabaseCount('activity_log', 0);
        $this->exportFixture('special', $html);
    }

    public function test_simulator_uses_only_recorded_product_units_in_the_manila_30_day_window(): void
    {
        $product = $this->product(['unit_price' => '1300.00', 'in_stock' => 5]);
        $admin = $this->user();
        $start = now('Asia/Manila')->subDays(29)->startOfDay();
        $rows = [
            [$start->copy()->subSecond(), 50],
            [$start->copy(), 2],
            [$start->copy()->addHour(), 1],
            [now('Asia/Manila')->subDay(), 3],
            [now('Asia/Manila'), 4],
            [now('Asia/Manila')->addSecond(), 50],
        ];
        foreach ($rows as [$date, $quantity]) {
            DB::table('sales')->insert([
                'product_id' => $product->id, 'quantity_sold' => $quantity,
                'total_amount' => $quantity * 1300, 'created_at' => $date, 'updated_at' => $date,
            ]);
        }

        $response = $this->actingAs($admin)->get(route('dss-insights'))->assertOk()
            ->assertSee('data-baseline-status="recorded"', false)
            ->assertSee('data-baseline-units="10"', false)
            ->assertSee('data-baseline-days="3"', false)
            ->assertSee('data-stock="5"', false)
            ->assertSee('Illustrative Sales Revenue')
            ->assertSee('Assumed Demand Change')
            ->assertSee('Pricing Scenario (30 Days)')
            ->assertSee('Supplier cost and the original regular price are unverified.')
            ->assertDontSee('Est. Net Revenue');
        $this->assertSame(
            ['status' => 'recorded', 'units' => 10, 'recorded_days' => 3],
            $response->viewData('salesBaselines')[$product->id],
        );
        $this->assertSame(1300.0, (float) $product->fresh()->unit_price);
        $this->assertDatabaseCount('activity_log', 0);
        $this->exportFixture('scenario', $response->getContent());
    }

    public function test_simulator_distinguishes_sparse_absent_and_questionable_sales(): void
    {
        $sparse = $this->product();
        $none = $this->product();
        $invalid = $this->product();
        foreach ([[$sparse, 2, '200.00'], [$invalid, -1, '-100.00']] as [$product, $quantity, $amount]) {
            DB::table('sales')->insert([
                'product_id' => $product->id, 'quantity_sold' => $quantity,
                'total_amount' => $amount, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
            ]);
        }

        $response = $this->actingAs($this->user())->get(route('dss-insights'))->assertOk();
        $baselines = $response->viewData('salesBaselines');
        $this->assertSame(['status' => 'sparse', 'units' => 2, 'recorded_days' => 1], $baselines[$sparse->id]);
        $this->assertSame(['status' => 'none', 'units' => null, 'recorded_days' => null], $baselines[$none->id]);
        $this->assertSame(['status' => 'invalid', 'units' => null, 'recorded_days' => null], $baselines[$invalid->id]);
        $this->assertDatabaseCount('activity_log', 0);
        $this->exportFixture('sparse', $response->getContent());
    }

    #[DataProvider('unavailableSafeguards')]
    public function test_incomplete_safeguards_never_issue_an_applicable_preview_or_change_prices(string $missing): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        if ($missing === 'column') {
            $this->revisionMigration()->down();
        } elseif ($missing === 'trigger') {
            DB::unprepared('DROP TRIGGER products_price_revision_update');
        } elseif ($missing === 'invalid trigger') {
            DB::unprepared('DROP TRIGGER products_price_revision_update');
            DB::unprepared('CREATE TRIGGER products_price_revision_update AFTER UPDATE OF unit_price ON products BEGIN SELECT 1; END');
        } else {
            activity()->disableLogging();
        }
        $before = $product->fresh()->getAttributes();
        $this->assertFalse(DssDiscount::applicationReady());
        $response = $this->actingAs($admin)->get(route('dss-insights'))->assertOk()
            ->assertSee('id="applyDiscountButton" disabled', false)
            ->assertViewHas('simulatorProducts', fn ($items) => blank($items->first()->discount_snapshot));
        $this->postJson(route('dss.apply-discount'), $data)->assertStatus(503)->assertJsonStructure(['message']);
        $this->assertUnchanged($product, $before);
        if ($missing === 'trigger') $this->exportFixture('unavailable', $response->getContent());
    }

    public static function unavailableSafeguards(): array
    {
        return [['column'], ['trigger'], ['invalid trigger'], ['auditing']];
    }

    public function test_unapproved_admin_can_simulate_but_has_no_applicable_snapshot(): void
    {
        $product = $this->product();
        $before = $product->getAttributes();
        $response = $this->actingAs($this->user(['is_approved' => false]))->get(route('dss-insights'))->assertOk()
            ->assertSee('id="applyDiscountButton" disabled', false)->assertSee('Only active, authorized admins can apply discounts.')
            ->assertDontSee('id="confirmApplyDiscount"', false)
            ->assertViewHas('simulatorProducts', fn ($items) => blank($items->first()->discount_snapshot));
        $this->assertUnchanged($product, $before);
        $this->exportFixture('unapproved', $response->getContent());
    }

    public function test_trigger_removed_after_readiness_check_still_rolls_back_the_price_change(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        $before = $product->getAttributes();
        $removed = false;
        Product::retrieved(function ($retrieved) use ($product, &$removed) {
            if (! $removed && $retrieved->id === $product->id) {
                $removed = true;
                DB::unprepared('DROP TRIGGER products_price_revision_update');
            }
        });
        $this->actingAs($admin)->postJson(route('dss.apply-discount'), $data)->assertStatus(503);
        $this->assertTrue($removed);
        $this->assertUnchanged($product, $before);
    }

    public function test_confirmed_json_application_returns_feedback_without_a_redirect_and_replay_returns_error(): void
    {
        $product = $this->product();
        $admin = $this->user();
        $data = $this->payload($product, $admin);
        $this->actingAs($admin)->postJson(route('dss.apply-discount'), $data)->assertOk()
            ->assertJsonPath('product_id', $product->id)->assertJsonPath('new_price_centavos', 9000)
            ->assertJsonPath('message', fn ($message) => str_contains($message, "'{$product->product_name}' updated from ₱100.00 to ₱90.00"));
        $before = $product->fresh()->getAttributes();
        $this->postJson(route('dss.apply-discount'), $data)->assertConflict()
            ->assertJsonPath('message', 'This product price has changed. Reload DSS Insights and simulate again.');
        $this->assertUnchanged($product, $before, 1);
    }

    private function exportFixture(string $name, string $html): void
    {
        $directory = getenv('DSS_BROWSER_FIXTURE_DIR');
        if (! $directory) return;
        $resolved = realpath($directory);
        $this->assertNotFalse($resolved);
        $this->assertStringStartsWith(realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR, $resolved.DIRECTORY_SEPARATOR);
        file_put_contents($resolved.DIRECTORY_SEPARATOR.$name.'.html', $html);
    }

    public function test_revision_migration_down_and_up_are_reversible_on_sqlite(): void
    {
        $this->revisionMigration()->down();
        $this->assertFalse(Schema::hasColumn('products', 'price_revision'));
        $this->revisionMigration()->up();
        $product = $this->product();
        $product->update(['unit_price' => 200]);
        $this->assertSame(1, (int) $product->fresh()->price_revision);
    }

    public function test_mysql_readiness_recognizes_the_installed_trigger_using_metadata_fixtures_only(): void
    {
        // Exercise MySQL metadata interpretation without opening a MySQL connection.
        // The schema/fixtures above remain confined to guarded SQLite :memory:.
        Schema::shouldReceive('hasColumn')->with('products', 'price_revision')->andReturn(true);
        Schema::shouldReceive('hasTable')->with('activity_log')->andReturn(true);
        $connection = \Mockery::mock(\Illuminate\Database\Connection::class);
        $connection->shouldReceive('getDriverName')->andReturn('mysql');
        $connection->shouldReceive('getDatabaseName')->andReturn('metadata_fixture');
        DB::shouldReceive('connection')->andReturn($connection);
        $tables = \Mockery::mock(\Illuminate\Database\Query\Builder::class);
        $tables->shouldReceive('where->whereIn->where->count')->andReturn(2);
        DB::shouldReceive('table')->with('information_schema.TABLES')->andReturn($tables);
        $triggers = \Mockery::mock(\Illuminate\Database\Query\Builder::class);
        $triggers->shouldReceive('where->where->where->where->where->value')->andReturn(
            // Actual ACTION_STATEMENT format returned by the installed MariaDB trigger.
            "BEGIN\n IF NOT (NEW.unit_price <=> OLD.unit_price) THEN\n SET NEW.price_revision = OLD.price_revision + 1;\n ELSE\n SET NEW.price_revision = OLD.price_revision;\n END IF;\nEND",
            'BEGIN SELECT 1; END',
            null,
        );
        DB::shouldReceive('table')->with('information_schema.TRIGGERS')->andReturn($triggers);

        $this->assertTrue(DssDiscount::applicationReady());
        $this->assertFalse(DssDiscount::applicationReady());
        $this->assertFalse(DssDiscount::applicationReady());
    }

    private function product(array $attributes = []): Product
    {
        return Product::create([...[
            'sku' => 'DSS-'.str()->uuid(), 'product_name' => 'Review product', 'category' => 'Test',
            'unit_price' => '100.00', 'in_stock' => 10, 'reorder_point' => 5, 'status' => 'Available',
        ], ...$attributes])->refresh();
    }

    private function user(array $attributes = []): User
    {
        return User::factory()->create([...['role' => 'admin', 'is_approved' => true, 'revoked_at' => null], ...$attributes]);
    }

    private function payload(Product $product, User $admin, int $percent = 10): array
    {
        return ['product_id' => $product->id, 'discount_percent' => $percent,
            'snapshot' => DssDiscount::snapshot($product->fresh(), $admin), 'confirmed' => '1'];
    }

    private function signed(array $data): string
    {
        $payload = base64_encode(json_encode($data));
        return $payload.'.'.hash_hmac('sha256', $payload, app('encrypter')->getKey());
    }

    private function assertUnchanged(Product $product, array $before, int $auditCount = 0): void
    {
        $this->assertSame($before, $product->fresh()->getAttributes());
        $this->assertDatabaseCount('activity_log', $auditCount);
    }

    private function revisionMigration(): object
    {
        return require database_path('migrations/2026_10_22_000000_add_price_revision_to_products_table.php');
    }
}
