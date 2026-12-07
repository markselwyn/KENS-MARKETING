<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Sale;
use App\Models\Report;
use App\Models\Product; 
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Support\SystemAudit;
use App\Support\BusinessPerformanceInsights;
use App\Support\MarkupBasedEstimate;
use App\Support\RecordedSales;

class ReportsController extends Controller
{
    public function index(Request $request)
    {
        if ($request->has('insights_timeframe')) {
            $validated = $request->validate([
                'insights_timeframe' => ['required', 'string', Rule::in(BusinessPerformanceInsights::timeframes())],
            ]);
            return response()->json((new BusinessPerformanceInsights)->build($validated['insights_timeframe']))
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }
        $dailySnapshot = (new \App\Support\DailySalesSnapshot)->build();
        $trendBuilder = new \App\Support\ReportsRevenueTrend;
        $trendAsOf = \Carbon\CarbonImmutable::now('Asia/Manila');
        $revenueTrendPeriods = [];
        foreach (\App\Support\ReportsRevenueTrend::PRESENTATION_PERIODS as $period => $label) {
            $revenueTrendPeriods[$period] = $trendBuilder->buildForPeriod($period, $trendAsOf);
        }
        $revenueTrend = $revenueTrendPeriods['jan_jun_2026'];

        // Unified archive search by name, type, generated date, or month.
        $archiveQuery = Report::query();

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $normalizedType = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $search));
            $normalizedType = trim($normalizedType, '_');
            $typeAlias = match ($normalizedType) {
                'fast_slow', 'fast_slow_moving', 'non_moving', 'non_moving_products',
                'fast_slow_non_moving', 'fast_slow_non_moving_products' => 'fast_slow',
                default => $normalizedType,
            };
            $searchDates = $this->archiveSearchDates($search);
            $searchMonth = $this->archiveSearchMonth($search);

            $archiveQuery->where(function ($query) use ($search, $typeAlias, $searchDates, $searchMonth) {
                $query->where('report_name', 'like', "%{$search}%")
                    ->orWhere('report_type', 'like', "%{$search}%")
                    ->orWhere('report_type', 'like', "%{$typeAlias}%");

                foreach ($searchDates as $searchDate) {
                    $query->orWhereDate('created_at', $searchDate);
                }

                if ($searchMonth !== null) {
                    $query->orWhere(function ($monthQuery) use ($searchMonth) {
                        $monthQuery->whereMonth('created_at', $searchMonth['month']);

                        if ($searchMonth['year'] !== null) {
                            $monthQuery->whereYear('created_at', $searchMonth['year']);
                        }
                    });
                }
            });
        }

        $archives = $archiveQuery
            ->orderBy('created_at', 'desc')
            ->paginate(10)
            ->withQueryString();
        
        return view('reports', compact('revenueTrend', 'revenueTrendPeriods', 'archives', 'dailySnapshot'));
    }

    private function archiveSearchDates(string $search): array
    {
        $formats = ['Y-m-d', 'm/d/Y', 'd/m/Y', 'm-d-Y', 'd-m-Y', 'M d, Y', 'F d, Y', 'M d', 'F d'];
        $dates = [];

        foreach ($formats as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $search);

                if ($date !== false && strcasecmp($date->format($format), $search) === 0) {
                    if (!str_contains($format, 'Y')) {
                        $date->year(now()->year);
                    }

                    $dates[] = $date->toDateString();
                }
            } catch (\Throwable) {
                // Continue checking supported formats.
            }
        }

        return array_values(array_unique($dates));
    }

    /** @return array{month: int, year: int|null}|null */
    private function archiveSearchMonth(string $search): ?array
    {
        if (!preg_match('/^([a-z]+)(?:\s+(\d{4}))?$/i', $search, $matches)) {
            return null;
        }

        foreach (['M', 'F'] as $format) {
            try {
                $month = Carbon::createFromFormat('!'.$format, $matches[1]);

                if ($month !== false && strcasecmp($month->format($format), $matches[1]) === 0) {
                    return ['month' => $month->month, 'year' => isset($matches[2]) ? (int) $matches[2] : null];
                }
            } catch (\Throwable) {
                // Try the other month-name format.
            }
        }

        return null;
    }

    public function generate(Request $request)
    {
        $availableQuarters = array_map(
            fn (int $quarter) => "q{$quarter}",
            range(1, Carbon::now()->quarter)
        );

        $request->validate([
            'report_type' => 'required|in:sales_summary,inventory_audit,fast_slow,profit_margin',
            'timeframe' => ['required', Rule::in(array_merge(['today', 'this_week', 'this_month', 'last_month'], $availableQuarters))],
            'format' => 'required|in:pdf,excel',
        ]);

        $typeNames = [
            'sales_summary' => 'Sales & Revenue Summary',
            'inventory_audit' => 'Inventory & Stock Audit',
            'fast_slow' => 'Fast/Slow/Non-Moving Products',
            'profit_margin' => 'Estimated Gross Profit Analysis (30% markup assumption)'
        ];

        $period = $this->resolveTimeframe($request->timeframe, Carbon::now());
        $reportName = $period['label'] . ' - ' . $typeNames[$request->report_type];

        $report = Report::create([
            'report_name' => $reportName,
            'report_type' => $request->report_type,
            'timeframe' => $request->timeframe,
            'period_start' => $period['start'],
            'period_end' => $period['end'],
            'format' => $request->format,
            'prepared_by' => auth()->check() ? auth()->user()->name : 'Admin (System)',
        ]);

        SystemAudit::record(
            'Reports',
            'report_generated',
            "Generated {$request->format} report '{$reportName}' covering "
                . $period['start']->format('M d, Y') . ' to ' . $period['end']->format('M d, Y') . '.',
            $report,
            [
                'report_type' => $request->report_type,
                'timeframe' => $request->timeframe,
                'format' => $request->format,
                'period_start' => $period['start']->toDateString(),
                'period_end' => $period['end']->toDateString(),
            ]
        );

        return back()->with('success', "Success! Your " . strtoupper($request->format) . " report is ready. Click the Open PDF or Download icon in the archive below to access it.");
    }

    /**
     * THE UPGRADED "BRAIN": Now flawlessly detects all Timeframes
     */
    private function getAccurateReportData($report)
    {
        if ($report->period_start && $report->period_end) {
            $start = Carbon::parse($report->period_start)->startOfDay();
            $end = Carbon::parse($report->period_end)->endOfDay();
        } else {
            // Backward-compatible fallback for reports created before periods were stored.
            $name = strtolower($report->report_name);
            $legacyTimeframe = match (true) {
                str_contains($name, 'today') => 'today',
                str_contains($name, 'this week') => 'this_week',
                str_contains($name, 'last month') => 'last_month',
                str_contains($name, 'quarter 1'), str_contains($name, 'q1') => 'q1',
                str_contains($name, 'quarter 2'), str_contains($name, 'q2') => 'q2',
                str_contains($name, 'quarter 3'), str_contains($name, 'q3') => 'q3',
                str_contains($name, 'quarter 4'), str_contains($name, 'q4') => 'q4',
                default => 'this_month',
            };
            $referenceDate = Carbon::parse($report->created_at ?? now());
            $period = $this->resolveTimeframe($report->timeframe ?: $legacyTimeframe, $referenceDate);
            $start = $period['start'];
            $end = $period['end'];
        }

        $type = $report->report_type;

        // 2. INVENTORY REPORT
        if ($type == 'inventory_audit') {
            $data = Product::orderBy('product_name', 'asc')->get();
            return ['type' => 'inventory_audit', 'data' => $data];
        }

        // 3. FAST/SLOW/NON-MOVING REPORT
        if ($type == 'fast_slow') {
            $lastSales = RecordedSales::business(DB::table('sales'))
                ->select('product_id', DB::raw('MAX(created_at) as last_sold_at'))
                ->groupBy('product_id');

            $data = DB::table('products')
                ->leftJoin('sales', function($join) use ($start, $end) {
                    $join->on('products.id', '=', 'sales.product_id')
                         ->whereBetween('sales.created_at', [$start, $end]);
                    RecordedSales::business($join);
                })
                ->leftJoinSub($lastSales, 'last_sales', function ($join) {
                    $join->on('products.id', '=', 'last_sales.product_id');
                })
                ->select(
                    'products.product_name',
                    'products.in_stock',
                    'products.created_at as product_created_at',
                    'products.promo_applied_at',
                    'last_sales.last_sold_at',
                    DB::raw('COALESCE(SUM(sales.quantity_sold), 0) as total_qty'),
                    DB::raw('COALESCE(SUM(sales.total_amount), 0) as total_revenue')
                )
                ->groupBy(
                    'products.id',
                    'products.product_name',
                    'products.in_stock',
                    'products.created_at',
                    'products.promo_applied_at',
                    'last_sales.last_sold_at'
                )
                ->orderBy('total_qty', 'desc')
                ->get()
                ->values()
                ->each(function ($item, $index) {
                    $inactiveSince = $item->last_sold_at ?: $item->product_created_at;
                    $item->days_idle = $inactiveSince
                        ? (int) abs(now()->diffInDays(Carbon::parse($inactiveSince)))
                        : 0;

                    $promoGracePeriodPassed = !$item->promo_applied_at
                        || Carbon::parse($item->promo_applied_at)->lt(now()->subDays(14));

                    // Keep this identical to DSS Insights: an in-stock product is
                    // non-moving after more than 90 days without a sale. Products
                    // that never sold are measured from the date they were added.
                    if ($item->in_stock > 0 && $promoGracePeriodPassed && $item->days_idle > 90) {
                        $item->movement_status = 'Non-Moving';
                    } elseif ($index < 3 && $item->total_qty > 0) {
                        $item->movement_status = 'Fast Moving';
                    } elseif ($item->total_qty == 0) {
                        $item->movement_status = 'Slow Moving';
                    } else {
                        $item->movement_status = 'Average';
                    }
                });
            return ['type' => 'fast_slow', 'data' => $data];
        }

        // 4. SALES & PROFIT MARGIN REPORTS
        $data = Sale::with('product')
            ->whereBetween('created_at', [$start, $end])
            ->orderBy('created_at', 'desc')
            ->get();

        if ($type === 'profit_margin') {
            $data->each(function (Sale $sale): void {
                $estimate = MarkupBasedEstimate::fromRevenue($sale->total_amount);
                $sale->setAttribute('estimated_cogs_display', $estimate['estimated_cogs'] ?? null);
                $sale->setAttribute('estimated_gross_profit_display', $estimate['estimated_gross_profit'] ?? null);
            });
        }
            
        return ['type' => $type, 'data' => $data];
    }

    private function estimateProfitReportTotal($sales): ?array
    {
        $revenueCents = 0;
        foreach ($sales as $sale) {
            $estimate = MarkupBasedEstimate::fromRevenue($sale->total_amount);
            if ($estimate === null || $revenueCents > PHP_INT_MAX - $estimate['revenue_cents']) {
                return null;
            }
            $revenueCents += $estimate['revenue_cents'];
        }

        return MarkupBasedEstimate::fromRevenueCents($revenueCents);
    }

    /**
     * Resolve a named timeframe to exact inclusive calendar boundaries.
     */
    private function resolveTimeframe(string $timeframe, Carbon $referenceDate): array
    {
        $year = $referenceDate->year;

        return match ($timeframe) {
            'today' => [
                'label' => $referenceDate->format('F j, Y'),
                'start' => $referenceDate->copy()->startOfDay(),
                'end' => $referenceDate->copy()->endOfDay(),
            ],
            'this_week' => [
                'label' => 'This Week',
                'start' => $referenceDate->copy()->startOfWeek()->startOfDay(),
                'end' => $referenceDate->copy()->endOfWeek()->endOfDay(),
            ],
            'last_month' => [
                'label' => $referenceDate->copy()->subMonth()->format('F Y'),
                'start' => $referenceDate->copy()->subMonth()->startOfMonth(),
                'end' => $referenceDate->copy()->subMonth()->endOfMonth(),
            ],
            'q1' => $this->quarterPeriod(1, $year),
            'q2' => $this->quarterPeriod(2, $year),
            'q3' => $this->quarterPeriod(3, $year),
            'q4' => $this->quarterPeriod(4, $year),
            default => [
                'label' => $referenceDate->format('F Y'),
                'start' => $referenceDate->copy()->startOfMonth(),
                'end' => $referenceDate->copy()->endOfMonth(),
            ],
        };
    }

    private function quarterPeriod(int $quarter, int $year): array
    {
        $startMonth = (($quarter - 1) * 3) + 1;
        $start = Carbon::create($year, $startMonth, 1)->startOfDay();
        $end = $start->copy()->addMonths(2)->endOfMonth()->endOfDay();

        return [
            'label' => "Quarter {$quarter} ({$start->format('M')} - {$end->format('M')} {$year})",
            'start' => $start,
            'end' => $end,
        ];
    }

    public function viewArchive($id)
    {
        $report = Report::findOrFail($id);
        $reportData = $this->getAccurateReportData($report);

        SystemAudit::record(
            'Reports',
            'report_viewed',
            "Opened archived {$report->format} report '{$report->report_name}'.",
            $report,
            ['report_type' => $report->report_type, 'timeframe' => $report->timeframe]
        );

        return view('report-print', [
            'report' => $report, 
            'type' => $reportData['type'],
            'data' => $reportData['data'],
            'financialEstimate' => $reportData['type'] === 'profit_margin'
                ? $this->estimateProfitReportTotal($reportData['data'])
                : null,
        ]);
    }

    public function downloadArchive($id)
    {
        $report = Report::findOrFail($id);
        $reportData = $this->getAccurateReportData($report);

        SystemAudit::record(
            'Reports',
            'report_downloaded',
            "Downloaded archived report '{$report->report_name}' as CSV.",
            $report,
            ['report_type' => $report->report_type, 'timeframe' => $report->timeframe, 'download_format' => 'csv']
        );
        
        $type = $reportData['type'];
        $data = $reportData['data'];

        $fileName = str_replace(' ', '_', $report->report_name) . "_" . time() . ".csv";
        
        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=\"$fileName\"",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $callback = function() use($type, $data) {
            $file = fopen('php://output', 'w');
            
            if ($type == 'inventory_audit') {
                fputcsv($file, ['SKU', 'Product Name', 'Category', 'Unit Price', 'In Stock']);
                foreach ($data as $item) {
                    fputcsv($file, [$item->sku, $item->product_name, $item->category, $item->unit_price, $item->in_stock]);
                }
            } elseif ($type == 'fast_slow') {
                fputcsv($file, ['Rank', 'Product Name', 'Total Qty Sold', 'Recorded Sales Revenue (PHP)', 'DSS Status']);
                $rank = 1;
                foreach ($data as $item) {
                    fputcsv($file, ["#".$rank, $item->product_name, $item->total_qty, $item->total_revenue, $item->movement_status]);
                    $rank++;
                }
            } elseif ($type == 'profit_margin') {
                fputcsv($file, [
                    'Date', 'Product', 'Recorded Sales Revenue (PHP)', 'Estimated COGS (100/130)',
                    'Estimated Gross Profit (30/130)', 'Estimate Note',
                ]);
                foreach ($data as $sale) {
                    $estimate = MarkupBasedEstimate::fromRevenue($sale->total_amount);
                    fputcsv($file, [
                        $sale->created_at->format('Y-m-d'),
                        $sale->import_product_name ?: ($sale->product?->product_name ?? 'N/A'),
                        number_format((float) $sale->total_amount, 2, '.', ''),
                        $estimate['estimated_cogs'] ?? 'Unavailable (negative or invalid amount)',
                        $estimate['estimated_gross_profit'] ?? 'Unavailable (negative or invalid amount)',
                        '30% markup on supplier cost; discounted sales may make this estimate too high.',
                    ]);
                }
            } else {
                fputcsv($file, ['Receipt No', 'Date', 'Product', 'Qty', 'Total Amount (PHP)']);
                foreach ($data as $sale) {
                    fputcsv($file, [$sale->receipt_reference, $sale->created_at->format('Y-m-d'), $sale->import_product_name ?: ($sale->product?->product_name ?? 'N/A'), $sale->quantity_sold, $sale->total_amount]);
                }
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Archive Action - Delete Report
     */
    public function destroy($id)
    {
        $report = Report::findOrFail($id);

        SystemAudit::record(
            'Reports',
            'report_deleted',
            "Deleted archived {$report->format} report '{$report->report_name}'.",
            $report,
            [
                'report_type' => $report->report_type,
                'timeframe' => $report->timeframe,
                'format' => $report->format,
                'prepared_by' => $report->prepared_by,
            ]
        );

        $report->delete();

        return back()->with('success', 'Report successfully deleted from the archive.');
    }
}
