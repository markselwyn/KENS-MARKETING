<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use App\Support\SystemAudit;
use App\Support\DssDiscount;
use App\Support\RevenueForecast;
use App\Support\RecordedSales;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DssInsightsController extends Controller
{
    private const MAX_STOCK = 1_000_000;

    public function index(Request $request)
    {
        $revenueForecast = app(RevenueForecast::class)->fromSales();

        try {
            $analysisAvailable = true;
            // ==========================================
            // 1. DSS ALGORITHM: FAST-SELLING PRODUCTS (UNCHANGED)
            // ==========================================
            $allFastMovers = RecordedSales::business(DB::table('products')
                ->join('sales', 'products.id', '=', 'sales.product_id'))
                ->where('sales.created_at', '>=', now()->subDays(30))
                ->select('products.product_name', 'products.in_stock', DB::raw('SUM(sales.quantity_sold) as total_sold'))
                ->groupBy('products.id', 'products.product_name', 'products.in_stock')
                ->orderBy('total_sold', 'desc')
                ->get(); // FETCH THE ENTIRE LIST

            // Extract just the #1 item for the main card display
            $fastMover = $allFastMovers->first();

            // ==========================================
            // 2. DSS ALGORITHM: SLOW-MOVING & NON-MOVING
            // ==========================================
            // Thresholds (change these if needed)
            $slowAfterDays = 30;  // no sale for 30+ days -> slow-moving
            $nonMovingDays = 90;  // no sale for MORE than 90 days (3 months) -> non-moving

            // Step A: last sale date per product (all time)
            $lastSoldDates = RecordedSales::business(DB::table('sales'))
                ->select('product_id', DB::raw('MAX(created_at) as last_sold_at'))
                ->groupBy('product_id')
                ->pluck('last_sold_at', 'product_id');

            // Step B: units sold per product in the last 90 days
            $sold90Days = RecordedSales::business(DB::table('sales'))
                ->where('created_at', '>=', now()->subDays($nonMovingDays))
                ->select('product_id', DB::raw('SUM(quantity_sold) as qty'))
                ->groupBy('product_id')
                ->pluck('qty', 'product_id');

            // Step C: every in-stock product (keeps your 14-day promo grace period),
            // then attach the computed fields to each one
            $candidates = Product::where('in_stock', '>', 0)
                ->where(function ($query) {
                    // 14-DAY GRACE PERIOD FILTER (after a markdown is applied)
                    $query->whereNull('promo_applied_at')
                          ->orWhere('promo_applied_at', '<', now()->subDays(14));
                })
                ->get()
                ->map(function ($product) use ($lastSoldDates, $sold90Days) {
                    $lastSold = $lastSoldDates[$product->id] ?? null;

                    // Days without a sale. If it never sold, count from when the product was added.
                    $since = $lastSold ?: $product->created_at;

                    $product->last_sold_at = $lastSold;
                    $product->days_idle    = $since ? (int) abs(now()->diffInDays($since)) : 0;
                    $product->sold_90d     = (int) ($sold90Days[$product->id] ?? 0);
                    $product->capital_tied = $product->in_stock * $product->unit_price;

                    return $product;
                });

            // NON-MOVING: no sales for more than 3 months
            $allNonMovingProducts = $candidates
                ->filter(fn ($p) => $p->days_idle > $nonMovingDays)
                ->sortByDesc('capital_tied')
                ->values();

            // SLOW-MOVING: no sale for 30 to 90 days (recent sellers are excluded)
            $allStagnantProducts = $candidates
                ->filter(fn ($p) => $p->days_idle >= $slowAfterDays
                    && $p->days_idle <= $nonMovingDays)
                ->sortByDesc('capital_tied')
                ->values();

            // Card display items (#1 by capital tied up)
            $stagnantProduct  = $allStagnantProducts->first();   // slow-moving card
            $nonMovingProduct = $allNonMovingProducts->first();  // NEW non-moving card

            // Totals for the cards
            $slowMovingCapital = $allStagnantProducts->sum('capital_tied');
            $nonMovingCapital  = $allNonMovingProducts->sum('capital_tied');

            // ==========================================
            // 3. DSS ALGORITHM: CRITICAL RESTOCK (UNCHANGED)
            // ==========================================
            $allCriticalRestocks = Product::whereColumn('in_stock', '<=', 'reorder_point')
                ->orderBy('in_stock', 'asc')
                ->get(); // FETCH THE ENTIRE LIST

            $restockSuggestions = $allCriticalRestocks->mapWithKeys(fn (Product $product) => [
                $product->id => $this->restockSuggestion($product),
            ])->all();

            // Extract just the #1 item for the main card display
            $criticalRestock = $allCriticalRestocks->first();

            // ==========================================
            // 4. DSS ENGINE: "WHAT-IF" SIMULATOR DATA (UNCHANGED)
            // ==========================================
            $simulatorProducts = Product::where('status', '!=', 'Out of Stock')
                ->orderBy('product_name', 'asc')
                ->get();

            // Recorded product units are an observed scenario starting point, not
            // evidence that unrecorded dates had zero sales or that demand will rise.
            $salesWindowEnd = now('Asia/Manila');
            $salesWindowStart = $salesWindowEnd->copy()->subDays(29)->startOfDay();
            $salesObservations = Sale::query()
                ->whereIn('product_id', $simulatorProducts->pluck('id')->all())
                ->whereBetween('created_at', [$salesWindowStart, $salesWindowEnd])
                ->selectRaw('product_id, SUM(quantity_sold) AS units, COUNT(DISTINCT DATE(created_at)) AS recorded_days, MIN(quantity_sold) AS minimum_quantity, MIN(total_amount) AS minimum_amount')
                ->groupBy('product_id')
                ->get()
                ->keyBy('product_id');
            $salesBaselines = [];
            foreach ($simulatorProducts as $product) {
                $observation = $salesObservations->get($product->id);
                $units = $observation ? filter_var($observation->units, FILTER_VALIDATE_INT) : null;
                $days = $observation ? filter_var($observation->recorded_days, FILTER_VALIDATE_INT) : null;
                $valid = $observation && is_int($units) && $units > 0
                    && is_int($days) && $days >= 1 && $days <= 30
                    && is_numeric($observation->minimum_quantity) && (int) $observation->minimum_quantity > 0
                    && is_numeric($observation->minimum_amount) && (float) $observation->minimum_amount > 0;
                $salesBaselines[$product->id] = [
                    'status' => ! $observation ? 'none' : (! $valid ? 'invalid' : ($days < 3 ? 'sparse' : 'recorded')),
                    'units' => $valid ? $units : null,
                    'recorded_days' => $valid ? $days : null,
                ];
            }

            if (Gate::allows('apply-dss-discount') && DssDiscount::applicationReady()) {
                $simulatorProducts->each(function ($product) {
                    $product->discount_snapshot = DssDiscount::snapshot($product, request()->user());
                });
            }

            return view('dss-insights', compact(
                'fastMover', 'allFastMovers',
                'stagnantProduct', 'allStagnantProducts', 'slowMovingCapital',
                'nonMovingProduct', 'allNonMovingProducts', 'nonMovingCapital',
                'criticalRestock', 'allCriticalRestocks',
                'simulatorProducts', 'salesBaselines', 'revenueForecast', 'analysisAvailable', 'restockSuggestions'
            ));

        } catch (\Throwable $e) {
            // ==========================================
            // Analysis failed: empty fallback collections are not healthy results.
            // ==========================================
            report($e);
            $analysisAvailable = false;
            $fastMover = null;
            $allFastMovers = collect();

            $stagnantProduct = null;
            $allStagnantProducts = collect();
            $slowMovingCapital = 0;

            $nonMovingProduct = null;
            $allNonMovingProducts = collect();
            $nonMovingCapital = 0;

            $criticalRestock = null;
            $allCriticalRestocks = collect();
            $restockSuggestions = [];

            $simulatorProducts = collect();
            $salesBaselines = [];

            return view('dss-insights', compact(
                'fastMover', 'allFastMovers',
                'stagnantProduct', 'allStagnantProducts', 'slowMovingCapital',
                'nonMovingProduct', 'allNonMovingProducts', 'nonMovingCapital',
                'criticalRestock', 'allCriticalRestocks',
                'simulatorProducts', 'salesBaselines', 'revenueForecast', 'analysisAvailable', 'restockSuggestions'
            ));
        }
    }

    /** Suggest units to add, rather than treating the target stock as an order quantity. */
    private function restockSuggestion(Product $product): array
    {
        $stock = filter_var($product->in_stock, FILTER_VALIDATE_INT);
        $reorderPoint = filter_var($product->reorder_point, FILTER_VALIDATE_INT);
        if (!is_int($stock) || !is_int($reorderPoint) || $stock < 0 || $stock > self::MAX_STOCK
            || $reorderPoint < 0 || $reorderPoint > self::MAX_STOCK) {
            return ['target_stock' => null, 'top_up' => null, 'status' => 'invalid'];
        }

        $target = min(self::MAX_STOCK, max(10, $reorderPoint * 2));
        $topUp = max(0, $target - $stock);

        return [
            'target_stock' => $target,
            'top_up' => $topUp,
            'status' => $topUp > 0 ? 'ready' : 'no_order',
        ];
    }

    // ==========================================
    // 5. EXPLICIT, AUTHORIZED APPLICATION OF A SIMULATED DISCOUNT
    // ==========================================
    public function applyDiscount(Request $request)
    {
        Gate::authorize('apply-dss-discount');
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'discount_percent' => ['required', 'integer', Rule::in(range(5, 50, 5))],
            'snapshot' => ['required', 'string', 'max:2048'],
            'confirmed' => ['required', 'accepted'],
            'new_price' => ['missing'],
        ]);

        $snapshot = DssDiscount::verify($data['snapshot'], (int) $data['product_id'], $request->user());
        abort_unless(DssDiscount::applicationReady(), 503, 'Discount application is unavailable until pricing safeguards and auditing are ready. You can still simulate discounts.');
        $percent = (int) $data['discount_percent'];
        $oldCentavos = $snapshot['centavos'];
        // Round half up to one centavo using integer arithmetic only.
        $newCentavos = intdiv($oldCentavos * (100 - $percent) + 50, 100);
        if ($newCentavos <= 0 || $newCentavos >= $oldCentavos) {
            throw ValidationException::withMessages([
                'discount_percent' => 'The discount must produce a positive selling price below the current price.',
            ]);
        }
        $oldPrice = DssDiscount::decimal($oldCentavos);
        $newPrice = DssDiscount::decimal($newCentavos);
        $product = Product::findOrFail($data['product_id']);
        $connection = $product->getConnection();
        $activityClass = config('activitylog.activity_model');
        $auditModel = new $activityClass;
        // A separate audit connection cannot participate in this transaction.
        abort_unless($auditModel->getConnectionName() === null
            ? $connection->getName() === config('database.default')
            : $auditModel->getConnectionName() === $connection->getName(), 503, 'Discount auditing must use the product database connection.');

        $connection->transaction(function () use ($product, $snapshot, $percent, $oldPrice, $newPrice, $oldCentavos, $newCentavos) {
            $appliedAt = now();
            // One compare-and-update statement closes the check/write race. The DB
            // trigger increments the revision, so replay and ABA price changes fail.
            $updated = Product::whereKey($product->getKey())
                ->where('price_revision', $snapshot['revision'])
                ->where('unit_price', $oldPrice)
                ->update([
                    'unit_price' => $newPrice,
                    'promo_applied_at' => $appliedAt,
                    'updated_at' => $appliedAt,
                ]);
            abort_unless($updated === 1, 409, 'This product price has changed. Reload DSS Insights and simulate again.');
            $product->refresh();
            abort_unless((int) $product->price_revision === $snapshot['revision'] + 1,
                503, 'Price revision tracking is unavailable. No price change was saved.');

            $audit = SystemAudit::record(
                'DSS Insights',
                'discount_applied',
                "Applied a {$percent}% markdown to {$product->product_name} ({$product->sku}): PHP {$oldPrice} -> PHP {$newPrice}.",
                $product,
                [
                    'sku' => $product->sku,
                    'discount_percent' => $percent,
                    'old_price' => (float) $oldPrice,
                    'new_price' => (float) $product->unit_price,
                    'old_price_centavos' => $oldCentavos,
                    'new_price_centavos' => $newCentavos,
                    'old_revision' => $snapshot['revision'],
                    'new_revision' => (int) $product->price_revision,
                    'monitor_until' => $appliedAt->copy()->addDays(14)->toIso8601String(),
                ]
            );
            abort_unless($audit?->exists, 503, 'The discount could not be audited. No price change was saved.');
        });

        $message = "Price for '{$product->product_name}' updated from ₱{$oldPrice} to ₱{$newPrice} ({$percent}% Markdown applied). System will monitor performance for 14 days.";
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'product_id' => $product->getKey(), 'new_price_centavos' => $newCentavos]);
        }

        return redirect()->back()->with('success', $message);
    }
}
