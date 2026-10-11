<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use App\Support\SystemAudit;

class DssInsightsController extends Controller
{
    public function index()
    {
        try {
            // ==========================================
            // 1. DSS ALGORITHM: FAST-SELLING PRODUCTS (UNCHANGED)
            // ==========================================
            $allFastMovers = DB::table('products')
                ->join('sales', 'products.id', '=', 'sales.product_id')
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
            $lastSoldDates = DB::table('sales')
                ->select('product_id', DB::raw('MAX(created_at) as last_sold_at'))
                ->groupBy('product_id')
                ->pluck('last_sold_at', 'product_id');

            // Step B: units sold per product in the last 90 days
            $sold90Days = DB::table('sales')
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

            // Extract just the #1 item for the main card display
            $criticalRestock = $allCriticalRestocks->first();

            // ==========================================
            // 4. DSS ENGINE: "WHAT-IF" SIMULATOR DATA (UNCHANGED)
            // ==========================================
            $simulatorProducts = Product::where('status', '!=', 'Out of Stock')
                ->orderBy('product_name', 'asc')
                ->get();

            return view('dss-insights', compact(
                'fastMover', 'allFastMovers',
                'stagnantProduct', 'allStagnantProducts', 'slowMovingCapital',
                'nonMovingProduct', 'allNonMovingProducts', 'nonMovingCapital',
                'criticalRestock', 'allCriticalRestocks',
                'simulatorProducts'
            ));

        } catch (\Exception $e) {
            // ==========================================
            // SYSTEM FAILSAFE
            // ==========================================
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

            $simulatorProducts = collect();

            return view('dss-insights', compact(
                'fastMover', 'allFastMovers',
                'stagnantProduct', 'allStagnantProducts', 'slowMovingCapital',
                'nonMovingProduct', 'allNonMovingProducts', 'nonMovingCapital',
                'criticalRestock', 'allCriticalRestocks',
                'simulatorProducts'
            ));
        }
    }

    // ==========================================
    // 5. APPLY WHAT-IF SIMULATOR DISCOUNT TO DB (UNCHANGED)
    // ==========================================
    public function applyDiscount(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'new_price' => 'required|numeric|min:0',
            'discount_percent' => 'required|integer'
        ]);

        $product = Product::findOrFail($request->product_id);
        $oldPrice = $product->unit_price;

        // Permanent database update + Start the 14-day Grace Period
        // Using explicit property assignment to bypass mass assignment constraints
        $product->unit_price = $request->new_price;
        $product->promo_applied_at = now();
        $product->save();

        SystemAudit::record(
            'DSS Insights',
            'discount_applied',
            "Applied a {$request->discount_percent}% markdown to {$product->product_name} ({$product->sku}): PHP "
                . number_format((float) $oldPrice, 2) . ' -> PHP ' . number_format((float) $product->unit_price, 2) . '.',
            $product,
            [
                'sku' => $product->sku,
                'discount_percent' => (int) $request->discount_percent,
                'old_price' => (float) $oldPrice,
                'new_price' => (float) $product->unit_price,
                'monitor_until' => now()->addDays(14)->toIso8601String(),
            ]
        );

        return redirect()->back()->with('success', "Price for '{$product->product_name}' updated from ₱" . number_format($oldPrice, 2) . " to ₱" . number_format($request->new_price, 2) . " ({$request->discount_percent}% Markdown applied). System will monitor performance for 14 days.");
    }
}