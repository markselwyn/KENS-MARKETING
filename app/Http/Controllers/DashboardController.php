<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Sale; 
use App\Support\RecordedSales;
use App\Models\Product; 
use App\Models\Report; 
use Carbon\Carbon; 
use Illuminate\Support\Facades\DB; 
use App\Support\MarkupBasedEstimate;
use App\Support\SalesReceiptNumbers;

class DashboardController extends Controller
{
    public function index()
    {
        // ==========================================
        // 1. REVENUE & PROFIT MATH 
        // ==========================================
        $grossRevenue = Sale::sum('total_amount'); 
        $totalOrders = Sale::count();
        $avgOrderValue = $totalOrders > 0 ? ($grossRevenue / $totalOrders) : 0;
        
        // Approximate gross profit from the confirmed 30% markup on cost.
        // Negative transactions make the all-time estimate unavailable.
        $allTimeEstimate = Sale::where('total_amount', '<', 0)->exists()
            ? null
            : MarkupBasedEstimate::fromRevenue($grossRevenue);
        $estimatedGrossProfit = $allTimeEstimate['estimated_gross_profit'] ?? null;

        // ==========================================
        // 2. DSS INVENTORY LOGIC
        // ==========================================
        $lowStockCount = Product::whereColumn('in_stock', '<=', 'reorder_point')->count();
        $priorityItem = Product::whereColumn('in_stock', '<=', 'reorder_point')
                               ->orderBy('in_stock', 'asc')
                               ->first();
        
        if ($priorityItem) {
            $priorityRestock = "{$priorityItem->product_name} ({$priorityItem->in_stock} left)";
        } else {
            $priorityRestock = "All stock levels optimal";
        }

        // ==========================================
        // 3. RECENT TRANSACTIONS (Eager Loading applied)
        // ==========================================
        $recentTransactions = Sale::with('product')->latest()->take(10)->get();

        // ==========================================
        // 4. CHART LOGIC: 3 Dynamic Timeframes
        // ==========================================
        
        // --- A. This Week (Monday through Sunday)
        $labels7 = []; $data7 = []; $estimatedData7 = []; $total7 = 0;
        $trendSnapshotAt = Carbon::now();
        $trendWeekStart = $trendSnapshotAt->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        for ($i = 0; $i < 7; $i++) {
            $date = $trendWeekStart->copy()->addDays($i);
            $labels7[] = $date->format('D'); 
            $dateEnd = $date->copy()->endOfDay();
            if ($dateEnd->gt($trendSnapshotAt)) {
                $dateEnd = $trendSnapshotAt->copy();
            }
            $sum = $date->gt($trendSnapshotAt)
                ? 0
                : Sale::whereBetween('created_at', [$date->copy()->startOfDay(), $dateEnd])->sum('total_amount');
            $data7[] = $sum;
            $hasNegativeSales = !$date->gt($trendSnapshotAt) && Sale::whereBetween('created_at', [$date->copy()->startOfDay(), $dateEnd])
                ->where('total_amount', '<', 0)->exists();
            $estimate = $hasNegativeSales ? null : MarkupBasedEstimate::fromRevenue($sum);
            $estimatedData7[] = $estimate === null ? null : $estimate['estimated_gross_profit_cents'] / 100;
            $total7 += $sum;
        }

        // --- B. Last 30 Days (Grouped by 4 Weeks)
        $labels30 = []; $data30 = []; $estimatedData30 = []; $total30 = 0;
        for ($i = 3; $i >= 0; $i--) {
            $start = Carbon::today()->subDays(($i * 7) + 6)->startOfDay();
            $end = Carbon::today()->subDays($i * 7)->endOfDay();
            if ($end->gt($trendSnapshotAt)) {
                $end = $trendSnapshotAt->copy();
            }
            $labels30[] = 'Week ' . (4 - $i);
            $sum = $start->gt($trendSnapshotAt) ? 0 : Sale::whereBetween('created_at', [$start, $end])->sum('total_amount');
            $data30[] = $sum;
            $hasNegativeSales = !$start->gt($trendSnapshotAt) && Sale::whereBetween('created_at', [$start, $end])->where('total_amount', '<', 0)->exists();
            $estimate = $hasNegativeSales ? null : MarkupBasedEstimate::fromRevenue($sum);
            $estimatedData30[] = $estimate === null ? null : $estimate['estimated_gross_profit_cents'] / 100;
            $total30 += $sum;
        }

        // --- C. This Year (Jan - Dec)
        $labelsYear = []; $dataYear = []; $estimatedDataYear = []; $totalYear = 0;
        $currentYear = Carbon::now()->year;
        for ($i = 1; $i <= 12; $i++) {
            $labelsYear[] = Carbon::create()->month($i)->format('M');
            $monthStart = Carbon::create($currentYear, $i, 1)->startOfDay();
            $monthEnd = $monthStart->copy()->endOfMonth();
            if ($monthEnd->gt($trendSnapshotAt)) {
                $monthEnd = $trendSnapshotAt->copy();
            }
            $sum = $monthStart->gt($trendSnapshotAt)
                ? 0
                : Sale::whereBetween('created_at', [$monthStart, $monthEnd])->sum('total_amount');
            $dataYear[] = $sum;
            $hasNegativeSales = !$monthStart->gt($trendSnapshotAt) && Sale::whereBetween('created_at', [$monthStart, $monthEnd])
                ->where('total_amount', '<', 0)->exists();
            $estimate = $hasNegativeSales ? null : MarkupBasedEstimate::fromRevenue($sum);
            $estimatedDataYear[] = $estimate === null ? null : $estimate['estimated_gross_profit_cents'] / 100;
            $totalYear += $sum;
        }

        // ==========================================
        // 5. CATEGORY SALES VELOCITY
        // ==========================================
        $categoryVelocity = RecordedSales::business(DB::table('products')
            ->join('sales', 'products.id', '=', 'sales.product_id')
        )
            ->select('products.category', DB::raw('SUM(sales.total_amount) as total_sales'))
            ->groupBy('products.category')
            ->orderBy('total_sales', 'desc')
            ->take(4)
            ->get();
            
        $maxCategorySales = $categoryVelocity->max('total_sales') ?: 1;

        // Category controls are independent of the all-time KPIs and existing insights.
        $categoryToday = Carbon::today();
        $categoryRanges = [
            'today' => [$categoryToday->copy(), $categoryToday->copy()->endOfDay()],
            'week' => [$categoryToday->copy()->startOfWeek(Carbon::MONDAY), $categoryToday->copy()->endOfWeek(Carbon::SUNDAY)],
            'month' => [$categoryToday->copy()->startOfMonth(), $categoryToday->copy()->endOfMonth()],
            '30days' => [$categoryToday->copy()->subDays(29), $categoryToday->copy()->endOfDay()],
            'all' => null,
        ];
        $dashboardCategoryPeriods = [];
        foreach ($categoryRanges as $period => $range) {
            $query = RecordedSales::business(DB::table('products')
                ->join('sales', 'products.id', '=', 'sales.product_id'))
                ->select('products.category')
                ->selectRaw('SUM(sales.total_amount) as revenue, SUM(sales.quantity_sold) as units')
                ->groupBy('products.category')
                ->orderBy('category');
            if ($range !== null) {
                $query->whereBetween('sales.created_at', $range);
            }
            $dashboardCategoryPeriods[$period] = $query->get()->map(fn ($category) => [
                'label' => $category->category ?: 'Uncategorized',
                'revenue' => (float) $category->revenue,
                'units' => (int) $category->units,
            ])->values();
        }


        // ==========================================
        // 6. REAL DYNAMIC SMART INSIGHTS ENGINE (DSS)
        // ==========================================
        
        // --- Insight 1: Inventory Risk Assessment 
        $criticalItem = Product::whereColumn('in_stock', '<=', 'reorder_point')
            ->orderBy('in_stock', 'asc')
            ->first();

        if ($criticalItem) {
            $insight1Title = "Depletion Warning";
            if ($criticalItem->in_stock == 0) {
                $insight1Badge = "Out of Stock";
                $insight1Color = "red";
            } else {
                $insight1Badge = "Limited Stock";
                $insight1Color = "orange";
            }
            $insight1Btn = "Review Restock Priority";
            $insight1Link = url('/inventory?status=limited_stock');
        } else {
            $insight1Title = "Stock Levels Optimal";
            $insight1Btn = "View Inventory";
            $insight1Link = url('/inventory');
            $insight1Badge = "Available";
            $insight1Color = "green";
        }

        // --- Insight 2: Category Revenue Lead & Velocity
        $topCategory = $categoryVelocity->first();
        $insight2Percentage = 0;
        $insight2Amount = '0.00';

        if ($topCategory && $grossRevenue > 0) {
            $insight2Percentage = round(($topCategory->total_sales / $grossRevenue) * 100);
            $insight2Amount = number_format($topCategory->total_sales, 2);
            
            $insight2Title = "Top Selling Category";
            $insight2Btn = "View Sales";
            $insight2Link = url('/sales');
        } else {
            $insight2Title = "Top Selling Category";
            $insight2Btn = "Go to Sales Module";
            $insight2Link = url('/sales');
        }

        // Reuse the Sales module's existing revenue buckets for the dashboard.
        $dashboardPeakDaily = array_fill(0, 6, 0);
        foreach (Sale::whereDate('created_at', Carbon::today())->get() as $sale) {
            $hour = (int) $sale->created_at->format('H');
            if ($hour >= 7 && $hour < 9) $dashboardPeakDaily[0] += $sale->total_amount;
            elseif ($hour >= 9 && $hour < 11) $dashboardPeakDaily[1] += $sale->total_amount;
            elseif ($hour >= 11 && $hour < 13) $dashboardPeakDaily[2] += $sale->total_amount;
            elseif ($hour >= 13 && $hour < 15) $dashboardPeakDaily[3] += $sale->total_amount;
            elseif ($hour >= 15 && $hour < 17) $dashboardPeakDaily[4] += $sale->total_amount;
            elseif ($hour >= 17 && $hour <= 23) $dashboardPeakDaily[5] += $sale->total_amount;
        }
        $dashboardPeakWeekly = array_fill(0, 7, 0);
        $weekStart = Carbon::now()->startOfWeek()->startOfDay();
        $weekEnd = $weekStart->copy()->endOfWeek()->endOfDay();
        foreach (Sale::whereBetween('created_at', [$weekStart, $weekEnd])->get() as $sale) {
            $dashboardPeakWeekly[$sale->created_at->dayOfWeekIso - 1] += (float) $sale->total_amount;
        }

        // Send EVERYTHING to the blade
        return view('dashboard', compact(
            'grossRevenue', 'estimatedGrossProfit', 'avgOrderValue', 'lowStockCount',
            'priorityRestock', 'recentTransactions', 'totalOrders',
            'categoryVelocity', 'maxCategorySales', 'dashboardCategoryPeriods',
            'dashboardPeakDaily', 'dashboardPeakWeekly',
            'labels7', 'data7', 'estimatedData7', 'total7',
            'labels30', 'data30', 'estimatedData30', 'total30',
            'labelsYear', 'dataYear', 'estimatedDataYear', 'totalYear',
            'criticalItem', 'insight1Title', 'insight1Btn', 'insight1Link', 'insight1Badge', 'insight1Color',
            'topCategory', 'insight2Percentage', 'insight2Amount', 'insight2Title', 'insight2Btn', 'insight2Link'
        ));
    }

    /**
     * GLOBAL LIVE SEARCH ENGINE (AJAX)
     */
    public function globalSearch(Request $request)
    {
        $query = trim((string) $request->input('query', ''));
        
        if (mb_strlen($query) < 2) {
            return response()->json(['products' => [], 'sales' => [], 'reports' => []]);
        }
        $query = mb_substr($query, 0, 100);

        $products = Product::where('product_name', 'LIKE', "%{$query}%")
            ->orWhere('sku', 'LIKE', "%{$query}%")
            ->orWhere('category', 'LIKE', "%{$query}%")
            ->take(3)->get(['id', 'product_name', 'sku', 'in_stock']);

        $cleanId = preg_match('/^(?:#?RC-?)?0*(\d+)$/i', $query, $receiptParts) ? (int) $receiptParts[1] : null;
        $receiptsReady = SalesReceiptNumbers::ready();
        $sales = Sale::with('product:id,product_name')
            ->where(function ($lookup) use ($query, $cleanId, $receiptsReady) {
                $lookup->where('customer_name', 'LIKE', "%{$query}%")
                    ->orWhereHas('product', fn ($product) => $product
                        ->where('product_name', 'LIKE', "%{$query}%")
                        ->orWhere('sku', 'LIKE', "%{$query}%"));
                if ($receiptsReady) {
                    $lookup->orWhere('receipt_number', 'LIKE', "%{$query}%")
                        ->orWhere('import_product_name', 'LIKE', "%{$query}%");
                }
                if ($cleanId !== null) {
                    $lookup->orWhere('id', $cleanId);
                }
            })
            ->orderByDesc('created_at')->orderByDesc('id')->take(3)
            ->get($receiptsReady
                ? ['id', 'receipt_number', 'product_id', 'import_product_name', 'quantity_sold']
                : ['id', 'product_id', 'quantity_sold']);

        $reports = Report::where('report_name', 'LIKE', "%{$query}%")
            ->orWhere('report_type', 'LIKE', "%{$query}%")
            ->take(3)->get(['id', 'report_name', 'format', 'created_at']);

        return response()->json([
            'products' => $products,
            'sales' => $sales,
            'reports' => $reports
        ]);
    }
}
