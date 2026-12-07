@extends('layouts.app')

@section('title', 'DSS Insights - Ken\'s Marketing')
@section('header_title', 'System Intelligence & Strategy')

@section('content')
<div class="dss-overview">

    <!-- MINIMALIST TOAST NOTIFICATIONS -->
    @if(session('success'))
        <div id="toast-success" class="fixed top-24 right-6 z-50 flex items-center w-full max-w-sm p-4 bg-white border border-gray-100 rounded-2xl shadow-xl animate-fade-in" role="alert">
            <div class="inline-flex items-center justify-center shrink-0 w-8 h-8 text-green-600 bg-green-50 rounded-lg">
                <i class="fa-solid fa-check"></i>
            </div>
            <div class="ml-3 text-sm font-medium text-gray-700 pr-4">{{ session('success') }}</div>
            <button type="button" onclick="document.getElementById('toast-success').remove()" class="ml-auto -mx-1.5 -my-1.5 bg-white text-gray-400 hover:text-gray-900 rounded-lg p-1.5 hover:bg-gray-50 inline-flex items-center justify-center h-8 w-8 transition-colors">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="dss-heading animate-fade-in">
        <div>
            <h1>System Intelligence &amp; Strategy</h1>
            <p>Predictive analytics and algorithm-driven business strategies.</p>
        </div>

    </div>

    <!-- KPI ALGORITHM CARDS (4 CARDS) -->
    <div class="dss-insights-grid animate-fade-in">

        <!-- FAST-SELLING PRODUCT CARD -->
        <div class="dss-insight dss-insight-green bg-white rounded-2xl p-5 shadow-sm border border-gray-100 flex flex-col justify-between relative">
            <div>
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-9 h-9 shrink-0 rounded-lg bg-green-100 text-green-600 flex items-center justify-center text-base">
                        <i class="fa-solid fa-bolt"></i>
                    </div>
                    <h3 class="font-bold text-gray-800 text-sm leading-tight">Fast-Selling Product</h3>
                </div>
                <p class="text-xs text-gray-600 mb-4 leading-relaxed">
                    @if(!$analysisAvailable)
                        Inventory analysis is temporarily unavailable. Please try again later.
                    @elseif($fastMover)
                        Data shows the <strong>{{ $fastMover->product_name }}</strong> is moving at a high velocity ({{ $fastMover->total_sold }} units sold recently). It is currently your top-performing item.
                    @else
                        Insufficient sales data to calculate high-velocity items. Please record more transactions.
                    @endif
                </p>
            </div>
            @if($fastMover)
                <div>
                    <div class="dss-recommendation bg-green-50 border-l-4 border-green-500 p-3 rounded-r text-xs mb-3">
                        <span class="font-bold text-green-800"><i class="fa-regular fa-lightbulb mr-1"></i> Recommendation:</span>
                        <span class="text-green-700"> Increase minimum safety stock to prevent lost sales. Current stock is {{ $fastMover->in_stock }} units.</span>
                    </div>
                    <button onclick="openDssModal('fastMoverModal')" class="text-xs text-green-700 font-semibold hover:text-green-800 flex items-center gap-1 transition-colors group">
                        View full list <i class="fa-solid fa-arrow-right transform group-hover:translate-x-1 transition-transform"></i>
                    </button>
                </div>
            @endif
        </div>

        <!-- SLOW-MOVING PRODUCT CARD (no sales / slow sales, up to 3 months) -->
        <div class="dss-insight dss-insight-orange bg-white rounded-2xl p-5 shadow-sm border border-gray-100 flex flex-col justify-between relative">
            <div>
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-9 h-9 shrink-0 rounded-lg bg-orange-100 text-orange-600 flex items-center justify-center text-base">
                        <i class="fa-solid fa-hourglass-half"></i>
                    </div>
                    <h3 class="font-bold text-gray-800 text-sm leading-tight">Slow-Moving Product</h3>
                </div>
                <p class="text-xs text-gray-600 mb-4 leading-relaxed">
                    @if(!$analysisAvailable)
                        Inventory analysis is temporarily unavailable. Please try again later.
                    @elseif($stagnantProduct)
                        <strong>{{ $allStagnantProducts->count() }}</strong> product(s) are selling slowly, tying up
                        <strong>₱{{ number_format($slowMovingCapital, 2) }}</strong>.
                        Top item: <strong>{{ $stagnantProduct->product_name }}</strong>
                        ({{ $stagnantProduct->days_idle }} days without a sale, {{ $stagnantProduct->sold_90d }} unit(s) sold in the last 3 months).
                    @else
                        Capital allocation is healthy. No slow-moving items detected (30 to 90 days).
                    @endif
                </p>
            </div>
            <div>
                <div class="dss-recommendation bg-orange-50 border-l-4 border-orange-500 p-3 rounded-r text-xs mb-3">
                    <span class="font-bold text-orange-800"><i class="fa-regular fa-lightbulb mr-1"></i> Recommendation:</span>
                    @if(!$analysisAvailable)
                        <span class="text-orange-700"> Recommendations are unavailable until inventory analysis succeeds.</span>
                    @elseif($stagnantProduct)
                        <span class="text-orange-700"> Apply a markdown promo to stimulate sales before it becomes non-moving.</span>
                    @else
                        <span class="text-orange-700"> Keep monitoring. Items with no sales for 30 to 90 days will appear here.</span>
                    @endif
                </div>
                <button onclick="openDssModal('stagnantModal')" class="text-xs text-orange-700 font-semibold hover:text-orange-800 flex items-center gap-1 transition-colors group">
                    View all slow-moving items <i class="fa-solid fa-arrow-right transform group-hover:translate-x-1 transition-transform"></i>
                </button>
            </div>
        </div>

        <!-- NON-MOVING PRODUCT CARD (no sales for more than 3 months) -->
        <div class="dss-insight dss-insight-purple bg-white rounded-2xl p-5 shadow-sm border border-gray-100 flex flex-col justify-between relative">
            <div>
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-9 h-9 shrink-0 rounded-lg bg-purple-100 text-purple-600 flex items-center justify-center text-base">
                        <i class="fa-solid fa-box-archive"></i>
                    </div>
                    <h3 class="font-bold text-gray-800 text-sm leading-tight">Non-Moving Product</h3>
                </div>
                <p class="text-xs text-gray-600 mb-4 leading-relaxed">
                    @if(!$analysisAvailable)
                        Inventory analysis is temporarily unavailable. Please try again later.
                    @elseif($nonMovingProduct)
                        <strong>{{ $allNonMovingProducts->count() }}</strong> product(s) have had <strong>no sales for over 3 months</strong>, tying up
                        <strong>₱{{ number_format($nonMovingCapital, 2) }}</strong>.
                        Top item: <strong>{{ $nonMovingProduct->product_name }}</strong>
                        ({{ $nonMovingProduct->days_idle }} days without a sale).
                    @else
                        No non-moving items detected. Every product in stock has sold within the last 3 months.
                    @endif
                </p>
            </div>
            <div>
                <div class="dss-recommendation bg-purple-50 border-l-4 border-purple-500 p-3 rounded-r text-xs mb-3">
                    <span class="font-bold text-purple-800"><i class="fa-regular fa-lightbulb mr-1"></i> Recommendation:</span>
                    @if(!$analysisAvailable)
                        <span class="text-purple-700"> Recommendations are unavailable until inventory analysis succeeds.</span>
                    @elseif($nonMovingProduct)
                        <span class="text-purple-700"> Run a clearance sale, bundle it with a fast-seller, or stop reordering this item.</span>
                    @else
                        <span class="text-purple-700"> Keep monitoring. Items with no sales for over 3 months will appear here.</span>
                    @endif
                </div>
                <button onclick="openDssModal('nonMovingModal')" class="text-xs text-purple-700 font-semibold hover:text-purple-800 flex items-center gap-1 transition-colors group">
                    View non-moving items <i class="fa-solid fa-arrow-right transform group-hover:translate-x-1 transition-transform"></i>
                </button>
            </div>
        </div>

        <!-- RESTOCK ACTION REQUIRED CARD -->
        <div class="dss-insight dss-insight-red bg-white rounded-2xl p-5 shadow-sm border border-gray-100 flex flex-col justify-between relative">
            <div>
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-9 h-9 shrink-0 rounded-lg bg-red-100 text-red-600 flex items-center justify-center text-base">
                        <i class="fa-solid fa-cart-arrow-down"></i>
                    </div>
                    <h3 class="font-bold text-gray-800 text-sm leading-tight">Restock Action Required</h3>
                </div>
                <p class="text-xs text-gray-600 mb-4 leading-relaxed">
                    @php($restockSuggestion = $criticalRestock ? ($restockSuggestions[$criticalRestock->id] ?? null) : null)
                    @if(!$analysisAvailable)
                        Inventory analysis is temporarily unavailable. Please try again later.
                    @elseif($criticalRestock)
                        @if(($restockSuggestion['status'] ?? null) === 'invalid')
                            Stock data for <strong>{{ $criticalRestock->product_name }}</strong> needs review before a restock can be suggested.
                        @elseif(($restockSuggestion['status'] ?? null) === 'no_order')
                            <strong>{{ $criticalRestock->product_name }}</strong> is already at the maximum stock limit; review its reorder point.
                        @elseif($criticalRestock->in_stock <= 0)
                            The <strong>{{ $criticalRestock->product_name }}</strong> is out of stock ({{ $criticalRestock->in_stock }} units left).
                        @else
                            The <strong>{{ $criticalRestock->product_name }}</strong> is low on stock ({{ $criticalRestock->in_stock }} units left).
                        @endif
                    @else
                        All products are currently above their minimum reorder points. No urgent action required.
                    @endif
                </p>
            </div>
            @if($criticalRestock)
                <div>
                    <div class="dss-recommendation bg-red-50 border-l-4 border-red-500 p-3 rounded-r text-xs mb-3">
                        <span class="font-bold text-red-800"><i class="fa-regular fa-lightbulb mr-1"></i> Recommendation:</span>
                        @if(($restockSuggestion['status'] ?? null) === 'ready')
                            <span class="text-red-700"> Suggested top-up: {{ number_format($restockSuggestion['top_up']) }} units to reach a target stock of {{ number_format($restockSuggestion['target_stock']) }} units. Review before ordering.</span>
                        @elseif(($restockSuggestion['status'] ?? null) === 'no_order')
                            <span class="text-red-700"> No positive top-up is available within the 1,000,000-unit stock limit. Review this reorder point.</span>
                        @else
                            <span class="text-red-700"> Stock data needs review before a safe top-up can be suggested.</span>
                        @endif
                    </div>
                    <button onclick="openDssModal('restockModal')" class="text-xs text-red-700 font-semibold hover:text-red-800 flex items-center gap-1 transition-colors group">
                        View restock list <i class="fa-solid fa-arrow-right transform group-hover:translate-x-1 transition-transform"></i>
                    </button>
                </div>
            @endif
        </div>

    </div>

    <!-- BOTTOM GRID: CHART & SIMULATOR -->
    <div class="dss-main-grid animate-fade-in delay-100">
        
        <!-- DEMAND FORECAST CHART -->
        <div class="dss-forecast bg-white rounded-2xl p-6 shadow-sm border border-gray-100 flex flex-col">
            <div class="dss-panel-heading flex justify-between items-start mb-2">
                <div>
                    <h2 class="text-lg font-semibold text-gray-800 flex items-center gap-2">
                        <i class="fa-solid fa-chart-line text-blue-500"></i> Revenue Forecast
                    </h2>
                    <p id="forecastBrief" class="dss-forecast-brief" aria-live="polite"></p>
                </div>
                
                <select aria-label="Forecast period" id="forecastTimeframe" onchange="updateForecastChart()" class="bg-gray-50 border border-gray-200 text-gray-700 text-xs font-medium rounded-lg focus:ring-navy-700 focus:border-navy-700 block p-2 cursor-pointer outline-none hover:bg-gray-100 transition-colors shadow-sm">
                    <option value="7days">Next 7 Days</option>
                    <option value="30days" selected>Next 30 Days</option>
                    <option value="quarter">Next Quarter</option>
                </select>
            </div>

            <p id="forecastSummary" class="sr-only" aria-live="polite"></p>
            <div id="forecastStatus" class="dss-forecast-empty" role="status" aria-live="polite" {{ $revenueForecast['status'] === 'ready' ? 'hidden' : '' }}>
                <span class="dss-forecast-empty-icon" aria-hidden="true"><i class="fa-solid fa-chart-column"></i></span>
                <h3 id="forecastEmptyTitle">{{ $revenueForecast['status'] === 'empty' ? 'No sales records available yet.' : 'Revenue forecast unavailable' }}</h3>
                <p id="forecastEmptyMessage">{{ $revenueForecast['status'] === 'ready' ? '' : $revenueForecast['periods']['30days']['explanation'] }}</p>
            </div>
            <div id="forecastChartPanel" class="dss-chart relative w-full" {{ $revenueForecast['status'] === 'ready' ? '' : 'hidden' }}>
                <canvas id="forecastChart" role="img" aria-label="Recorded and estimated revenue in Philippine pesos." aria-describedby="forecastBrief forecastLimitations forecastLimitedHistory"></canvas>
            </div>
            <dl id="forecastRevenueSummary" class="dss-revenue-summary" aria-label="Revenue forecast summary" {{ $revenueForecast['status'] === 'ready' ? '' : 'hidden' }}>
                <div>
                    <dt><i class="fa-regular fa-calendar" aria-hidden="true"></i> Recorded revenue</dt>
                    <dd id="forecastActualTotal">Unavailable</dd>
                </div>
                <div>
                    <dt><i class="fa-solid fa-chart-simple" aria-hidden="true"></i> Calendar-day average</dt>
                    <dd id="forecastDailyAverage">Unavailable</dd>
                </div>
                <div>
                    <dt><i class="fa-solid fa-chart-line" aria-hidden="true"></i> <span id="forecastEstimatedLabelText">Estimated revenue</span></dt>
                    <dd id="forecastEstimatedTotal">Unavailable</dd>
                    <small id="forecastSelectedRange"></small>
                </div>
            </dl>
            @if (count($revenueForecast['history']['dates']))
                <details id="recordedHistory" class="dss-recorded-history" hidden>
                    <summary>View Sales History <span>{{ count($revenueForecast['history']['dates']) }} recorded dates</span></summary>
                    <p class="dss-forecast-note">Original recorded daily totals through the forecast snapshot. Missing dates do not imply zero sales. All large sales and repeated transactions remain included.</p>
                    <p id="historyOutlierNote" class="dss-forecast-outlier" hidden></p>
                    <div class="dss-history-chart"><canvas id="recordedHistoryChart" role="img" aria-label="Recorded daily revenue observations, displayed as separate bars."></canvas></div>
                    <p id="recordedHistoryStatus" class="dss-forecast-note" hidden>History chart unavailable. Recorded totals are listed below.</p>
                    <details id="recordedHistoryTable">
                        <summary>View recorded daily totals</summary>
                        <div class="dss-history-table">
                            <table><caption>Recorded revenue (PHP)</caption><thead><tr><th scope="col">Sale date (Asia/Manila)</th><th scope="col">Revenue</th></tr></thead><tbody>
                                @foreach ($revenueForecast['history']['dates'] as $index => $date)
                                    <tr><td>{{ $date }}</td><td>₱{{ number_format($revenueForecast['history']['amounts'][$index], 2) }}</td></tr>
                                @endforeach
                            </tbody></table>
                        </div>
                    </details>
                </details>
            @endif
            <details id="forecastDetails" class="dss-forecast-details" hidden>
                <summary>Forecast Details</summary>
                <p id="forecastDetailsWarning" class="dss-forecast-note" hidden>Provisional estimate. Missing sales records may affect accuracy.</p>
            <div id="forecastDateContext" class="dss-forecast-date-context" hidden>
                <span id="forecastRecordedDates" class="sr-only"></span>
                <span id="forecastAsOf"></span>
            </div>
            <p id="forecastLimitedHistory" class="dss-forecast-note" hidden>Forecast is based on limited sales history.</p>
            <p id="forecastHistoryNote" class="dss-forecast-note" hidden></p>
            <div id="forecastScaleControls" class="dss-forecast-scale" hidden>
                <label for="forecastChartScale">Chart scale</label>
                <select id="forecastChartScale" onchange="updateForecastChart()" disabled>
                    <option value="linear" selected>Linear</option>
                    <option value="auto">Auto</option>
                    <option value="compressed">Compressed</option>
                </select>
                <small id="forecastScaleNote" class="sr-only">Compressed scale keeps the original amounts.</small>
            </div>
            <p id="forecastChartHelp" class="dss-forecast-chart-help sr-only" hidden>Recorded interval totals, not a running total. Missing recorded dates remain unknown.</p>
            <p id="forecastOutlierNote" class="dss-forecast-outlier" hidden></p>
                <dl class="dss-forecast-context">
                    <div><dt>Sales period</dt><dd id="forecastActualPeriod"></dd></div>
                    <div><dt>Recorded days</dt><dd id="forecastActualCoverage"></dd></div>
                    <div class="sr-only"><dt>Daily average basis</dt><dd id="forecastAverageBasis"></dd></div>
                </dl>

                <div id="forecastMethod" class="dss-forecast-method" {{ $revenueForecast['status'] === 'ready' ? '' : 'hidden' }}>
                    <p id="forecastInsightText">A provisional baseline uses recorded revenue divided by completed calendar days.</p>
                </div>
                <p id="forecastLimitations">{{ $revenueForecast['limitations'] }}</p>
            </details>
        </div>

        <!-- THE "WHAT-IF" SIMULATOR -->
        <div class="dss-simulator bg-navy-900 rounded-2xl shadow-sm border border-navy-700 overflow-hidden flex flex-col">
            <div class="dss-simulator-heading p-5 border-b border-navy-700 bg-navy-800">
                <svg class="dss-simulator-wave" viewBox="0 0 300 110" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                    <path d="M0 110C100 105 125 8 220 32S270 90 320 5V40C270 118 245 48 205 51S100 116 0 130Z" fill="currentColor" opacity=".22"/>
                    <path d="M0 120C95 110 148 28 213 42S277 72 320 18" fill="none" stroke="currentColor" stroke-width="14" opacity=".22"/>
                    @for($wave = 0; $wave < 12; $wave++)
                        <path d="M0 {{ 102 + $wave * 2 }} C100 {{ 97 + $wave * 2 }} 142 {{ 6 + $wave * 3 }} 220 {{ 25 + $wave * 2 }} S275 {{ 73 + $wave * 2 }} 320 {{ 4 + $wave * 2 }}" fill="none" stroke="currentColor" stroke-width=".65" opacity=".55"/>
                    @endfor
                </svg>
                <h2 class="text-lg font-semibold text-white flex items-center gap-2">
                    <svg class="dss-simulator-title-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 5h4m5 0h9M3 12h10m5 0h3M3 19h3m5 0h10"/><circle cx="9.5" cy="5" r="2.5"/><circle cx="15.5" cy="12" r="2.5"/><circle cx="8.5" cy="19" r="2.5"/></svg>
                    What-If Simulator
                </h2>
                <p class="text-xs text-blue-200 mt-1">Test pricing strategies before implementing them.</p>
            </div>
            
            <div class="dss-simulator-body p-6 flex-1 flex flex-col justify-between text-white">
                <div class="dss-simulator-controls">
                    
                    <!-- SEARCHABLE DROPDOWN -->
                    <div class="relative" id="customDropdownContainer">
                        <div class="dss-simulator-product-heading">
                            <label id="simProductLabel" class="block text-xs font-medium text-gray-300 mb-2">Search Target Product</label>
                            <p id="simCurrentPriceLabel" class="text-[10px] text-gray-400 hidden">Current Price: &#8369;0.00</p>
                        </div>
                        
                        <input type="hidden" id="selectedProductPrice" value="0">
                        <input type="hidden" id="selectedProductId" value="">
                        
                        <!-- Dropdown Button -->
                        <button type="button" onclick="toggleSimDropdown()" aria-labelledby="simProductLabel simDropdownText" class="w-full px-3 py-2.5 bg-navy-800 border border-navy-600 text-sm text-left rounded-lg focus:outline-none focus:ring-2 focus:ring-yellow-400 flex justify-between items-center transition-all">
                            <span id="simDropdownText" class="truncate text-gray-400">Select an item to simulate...</span>
                            <svg class="dss-product-chevron ml-2 shrink-0" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </button>

                        <!-- Dropdown Panel -->
                        <div id="simDropdownMenu" class="hidden absolute z-[100] w-full mt-1 bg-navy-900 border border-navy-600 rounded-lg shadow-2xl overflow-hidden drop-shadow-2xl">
                            <div class="p-2 border-b border-navy-700 bg-navy-900">
                                <div class="relative">
                                    <i class="fa-solid fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400 text-xs"></i>
                                    <input type="text" aria-label="Search simulator products by SKU or name" id="simSearchInput" onkeyup="filterSimOptions()" placeholder="Type SKU or Name..." class="w-full pl-8 pr-3 py-2 bg-navy-800 border border-navy-600 text-sm text-white rounded focus:outline-none focus:border-yellow-400 focus:ring-1 focus:ring-yellow-400 placeholder-gray-500">
                                </div>
                            </div>
                            
                            <ul id="simOptionsList" class="max-h-60 overflow-y-auto custom-scrollbar bg-navy-900">
                                @forelse($simulatorProducts as $product)
                                    <li data-id="{{ $product->id }}" data-price="{{ $product->unit_price }}" data-stock="{{ $product->in_stock }}" data-baseline-status="{{ $salesBaselines[$product->id]['status'] ?? 'none' }}" data-baseline-units="{{ $salesBaselines[$product->id]['units'] ?? '' }}" data-baseline-days="{{ $salesBaselines[$product->id]['recorded_days'] ?? '' }}" data-label="{{ $product->sku }} - {{ $product->product_name }}" data-snapshot="{{ $product->discount_snapshot }}" class="sim-option px-3 py-3 text-sm text-white hover:bg-navy-700 cursor-pointer border-b border-navy-700/50 last:border-0 transition-colors">
                                        <div class="font-bold text-yellow-400 text-xs mb-0.5">{{ $product->sku }}</div>
                                        <div class="truncate text-gray-200">{{ $product->product_name }}</div>
                                        <div class="text-[10px] text-gray-400 mt-0.5 font-medium uppercase tracking-wider">{{ $product->category }}</div>
                                    </li>
                                @empty
                                    <li class="px-3 py-3 text-sm text-gray-300">{{ $analysisAvailable ? 'No products available to simulate.' : 'Product selection is temporarily unavailable.' }}</li>
                                @endforelse
                            </ul>
                        </div>
                        
                    </div>

                    <!-- DISCOUNT SLIDER -->
                    <div class="dss-discount-control pt-1">
                        <div class="flex justify-between text-xs font-medium text-gray-300 mb-2">
                            <label for="simDiscountSlider">Simulate Promo Discount</label>
                            <span id="simDiscountLabel" class="text-yellow-400 font-bold">0%</span>
                        </div>
                        <input type="range" id="simDiscountSlider" min="0" max="50" value="0" step="5" oninput="runSimulation()" class="w-full h-2 bg-navy-700 rounded-lg appearance-none cursor-pointer accent-yellow-400">
                        <div class="flex justify-between text-[9px] text-gray-500 mt-1 font-mono">
                            <span>0%</span>
                            <span>25%</span>
                            <span>50% MAX</span>
                        </div>
                    </div>

                    <!-- PREDICTIVE OUTCOME -->
                    <div class="dss-simulator-outcome bg-navy-800 p-4 rounded-xl border border-navy-600 mt-2" aria-live="polite" aria-atomic="true">
                        <p class="text-xs text-gray-400 mb-1">Pricing Scenario (30 Days)</p>
                        <div class="dss-simulator-metrics">
                            <div class="dss-simulator-metric">
                                <div class="dss-metric-heading">
                                    <span class="dss-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.5 10.5a2 2 0 0 0 2 1.5H18a2 2 0 0 0 1.9-1.4L22 7H6"/><circle cx="10" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg></span>
                                    <p class="dss-metric-title">Assumed Demand Change</p>
                                </div>
                                <p id="simVolumeLabel" class="text-xl font-bold text-gray-400">+0%</p>
                                <p class="dss-metric-caption">Hypothetical</p>
                            </div>
                            <div class="dss-simulator-metric">
                                <div class="dss-metric-heading">
                                    <span class="dss-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4v16h16M8 14l4-5 4 3 5-7M17 5h4v4"/></svg></span>
                                    <p class="dss-metric-title">Illustrative Sales Revenue</p>
                                </div>
                                <p id="simRevenueLabel" class="text-xl font-bold text-yellow-400">₱0</p>
                                <p id="simNewPriceLabel" class="text-[10px] font-bold text-green-400 mt-0.5 hidden">Promo Price: ₱0.00</p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- ACTION: APPLY DISCOUNT TO SYSTEM FORM -->
                    <div class="dss-simulator-actions">
                    <form action="{{ route('dss.apply-discount') }}" method="POST" id="applyDiscountForm" data-can-apply="{{ Gate::allows('apply-dss-discount') ? '1' : '0' }}" data-state-key="kens-dss-simulator-{{ auth()->id() }}" onsubmit="return false">
                        @csrf
                        <input type="hidden" name="product_id" id="applyProductId">
                        <input type="hidden" id="applyNewPrice">
                        <input type="hidden" name="discount_percent" id="applyDiscountPercent">
                        <input type="hidden" name="snapshot" id="applySnapshot">
                        <input type="hidden" name="confirmed" id="applyConfirmed" value="0">
                        
                        <!-- UPGRADED BUTTON: Opens Custom Confirm Modal -->
                        <button type="button" id="applyDiscountButton" disabled aria-describedby="discountAvailability" onclick="showConfirmModal()" class="w-full py-2.5 bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold rounded-lg shadow-md transition-colors flex items-center justify-center gap-2">
                            <svg class="dss-apply-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3h7l11 11-7 7L3 10V3Z"/><circle cx="7.5" cy="7.5" r="1"/></svg> Apply Discount to System
                        </button>
                    </form>
                    <p id="discountAvailability" class="text-xs text-blue-200 mt-2" aria-live="polite">{{ Gate::allows('apply-dss-discount') ? 'Select a product and a 5–50% discount to apply.' : 'Only active, authorized admins can apply discounts. You can still simulate.' }}</p>
                    <p id="discountFeedback" class="hidden text-sm mt-2" role="status" aria-live="polite"></p>
                    <p id="simScenarioNote" class="dss-simulator-note">Select a product to review its recorded 30-day sales and an illustrative pricing scenario.</p>
                    </div>

                </div>
            </div>
        </div>

    </div>
</div>

<!-- ========================================== -->
<!-- DRILL-DOWN MODALS                          -->
<!-- ========================================== -->

<!-- NEW CUSTOM CONFIRMATION MODAL -->
<div id="confirmDiscountModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print p-4">
    <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl transform scale-95 transition-transform duration-300" id="confirmDiscountModalContent">
        <div class="flex items-center justify-between p-5 border-b border-gray-100 bg-navy-900 text-white rounded-t-2xl">
            <h3 class="text-lg font-semibold flex items-center gap-2">
                <i class="fa-solid fa-circle-question text-yellow-400"></i> Confirm Price Update
            </h3>
            <button onclick="closeDssModal('confirmDiscountModal')" class="text-gray-400 hover:text-white transition-colors focus:outline-none">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <div class="p-6">
            <p class="text-gray-700 text-sm mb-4">
                You are about to apply a <strong id="confirmDiscountText" class="text-orange-600"></strong> to the following product. This will permanently update the active database.
            </p>
            
            <div class="bg-gray-50 p-4 rounded-xl border border-gray-200 mb-5 text-center shadow-inner">
                <span class="text-[10px] text-gray-500 uppercase tracking-wider font-bold block mb-1">Target Item</span>
                <span id="confirmItemName" class="font-bold text-navy-900 text-sm block mb-3">Product Name</span>
                
                <span class="text-[10px] text-gray-500 uppercase tracking-wider font-bold block mb-1">New System Price</span>
                <span id="confirmNewPriceText" class="text-3xl font-bold text-green-600 block">₱0.00</span>
            </div>

            <p class="text-sm font-semibold text-red-700 mb-5" role="alert">Supplier cost and the original regular price are unverified. This discount may put the selling price below cost; gross profit or loss cannot be calculated.</p>

            <div class="flex justify-end gap-3">
                <button type="button" onclick="closeDssModal('confirmDiscountModal')" class="px-5 py-2.5 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors focus:outline-none">Cancel</button>
                @can('apply-dss-discount')
                <button type="button" id="confirmApplyDiscount" onclick="confirmAndApplyDiscount()" class="px-5 py-2.5 text-sm font-bold text-white bg-green-600 rounded-lg hover:bg-green-500 shadow-md transition-all flex items-center gap-2 focus:outline-none">
                    <i class="fa-solid fa-check"></i> Yes, Apply Now
                </button>
                @endcan
            </div>
        </div>
    </div>
</div>

<!-- FAST MOVERS MODAL -->
<div id="fastMoverModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print p-4">
    <div class="bg-white rounded-2xl w-full max-w-2xl shadow-2xl flex flex-col max-h-full transform scale-95 transition-transform duration-300" id="fastMoverModalContent">
        <div class="flex items-center justify-between p-5 border-b border-gray-100 bg-green-600 text-white rounded-t-2xl shrink-0">
            <h3 class="text-lg font-semibold flex items-center gap-2">
                <i class="fa-solid fa-bolt"></i> Fast-Selling Products (Last 30 Days)
            </h3>
            <button onclick="closeDssModal('fastMoverModal')" class="text-white/80 hover:text-white transition-colors focus:outline-none">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <div class="overflow-y-auto p-0 flex-1 custom-scrollbar">
            <table class="w-full text-sm text-left text-gray-500">
                <thead class="text-[10px] text-gray-400 uppercase bg-white sticky top-0 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 font-semibold tracking-wider">Product Name</th>
                        <th class="px-4 py-3 text-center font-semibold tracking-wider">Units Sold</th>
                        <th class="px-4 py-3 text-center font-semibold tracking-wider">Current Stock</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($allFastMovers as $item)
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-4 py-3 text-gray-800 font-medium">{{ $item->product_name }}</td>
                            <td class="px-4 py-3 text-center font-bold text-green-600">{{ $item->total_sold }}</td>
                            <td class="px-4 py-3 text-center text-gray-600">{{ $item->in_stock }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-4 py-6 text-center text-gray-500 italic">{{ $analysisAvailable ? 'No sales recorded in the last 30 days.' : 'Inventory analysis is temporarily unavailable.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-gray-100 bg-gray-50 flex justify-end">
            <button onclick="closeDssModal('fastMoverModal')" class="px-5 py-2.5 text-sm font-medium text-gray-600 bg-white border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors shadow-sm focus:outline-none">Close Window</button>
        </div>
    </div>
</div>

<!-- SLOW-MOVING MODAL -->
<div id="stagnantModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print p-4">
    <div class="bg-white rounded-2xl w-full max-w-4xl shadow-2xl flex flex-col max-h-full transform scale-95 transition-transform duration-300" id="stagnantModalContent">
        <div class="flex items-center justify-between p-5 border-b border-gray-100 bg-orange-500 text-white rounded-t-2xl shrink-0">
            <h3 class="text-lg font-semibold flex items-center gap-2">
                <i class="fa-solid fa-hourglass-half"></i> Slow-Moving Report (30 to 90 Days, Low or No Sales)
            </h3>
            <button onclick="closeDssModal('stagnantModal')" class="text-white/80 hover:text-white transition-colors focus:outline-none">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <div class="overflow-y-auto p-0 flex-1 custom-scrollbar">
            <table class="w-full text-sm text-left text-gray-500">
                <thead class="text-[10px] text-gray-400 uppercase bg-white sticky top-0 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 font-semibold tracking-wider">Product Name</th>
                        <th class="px-4 py-3 text-center font-semibold tracking-wider">Unsold Stock</th>
                        <th class="px-4 py-3 text-center font-semibold tracking-wider">Sold (Last 90 Days)</th>
                        <th class="px-4 py-3 text-center font-semibold tracking-wider">Days Without Sale</th>
                        <th class="px-4 py-3 text-right font-semibold tracking-wider">Unit Value</th>
                        <th class="px-4 py-3 text-right font-semibold tracking-wider">Total Capital Tied Up</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($allStagnantProducts as $item)
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-4 py-3 text-gray-800 font-medium truncate max-w-[200px]" title="{{ $item->product_name }}">{{ $item->product_name }}</td>
                            <td class="px-4 py-3 text-center font-bold text-orange-600">{{ $item->in_stock }}</td>
                            <td class="px-4 py-3 text-center text-gray-600">{{ $item->sold_90d }}</td>
                            <td class="px-4 py-3 text-center text-gray-600">{{ $item->days_idle }}</td>
                            <td class="px-4 py-3 text-right text-gray-500">₱{{ number_format($item->unit_price, 2) }}</td>
                            <td class="px-4 py-3 text-right font-bold text-gray-900">₱{{ number_format($item->capital_tied, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500 italic">{{ $analysisAvailable ? 'No slow-moving products detected.' : 'Inventory analysis is temporarily unavailable.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-gray-100 bg-gray-50 flex justify-end">
            <button onclick="closeDssModal('stagnantModal')" class="px-5 py-2.5 text-sm font-medium text-gray-600 bg-white border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors shadow-sm focus:outline-none">Close Window</button>
        </div>
    </div>
</div>

<!-- NON-MOVING MODAL -->
<div id="nonMovingModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print p-4">
    <div class="bg-white rounded-2xl w-full max-w-3xl shadow-2xl flex flex-col max-h-full transform scale-95 transition-transform duration-300" id="nonMovingModalContent">
        <div class="flex items-center justify-between p-5 border-b border-gray-100 bg-purple-600 text-white rounded-t-2xl shrink-0">
            <h3 class="text-lg font-semibold flex items-center gap-2">
                <i class="fa-solid fa-box-archive"></i> Non-Moving Report (No Sales for Over 3 Months)
            </h3>
            <button onclick="closeDssModal('nonMovingModal')" class="text-white/80 hover:text-white transition-colors focus:outline-none">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <div class="overflow-y-auto p-0 flex-1 custom-scrollbar">
            <table class="w-full text-sm text-left text-gray-500">
                <thead class="text-[10px] text-gray-400 uppercase bg-white sticky top-0 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 font-semibold tracking-wider">Product Name</th>
                        <th class="px-4 py-3 text-center font-semibold tracking-wider">Unsold Stock</th>
                        <th class="px-4 py-3 text-center font-semibold tracking-wider">Days Without Sale</th>
                        <th class="px-4 py-3 text-right font-semibold tracking-wider">Unit Value</th>
                        <th class="px-4 py-3 text-right font-semibold tracking-wider">Total Capital Tied Up</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($allNonMovingProducts as $item)
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-4 py-3 text-gray-800 font-medium truncate max-w-[200px]" title="{{ $item->product_name }}">{{ $item->product_name }}</td>
                            <td class="px-4 py-3 text-center font-bold text-purple-600">{{ $item->in_stock }}</td>
                            <td class="px-4 py-3 text-center text-gray-600">{{ $item->days_idle }}</td>
                            <td class="px-4 py-3 text-right text-gray-500">₱{{ number_format($item->unit_price, 2) }}</td>
                            <td class="px-4 py-3 text-right font-bold text-gray-900">₱{{ number_format($item->capital_tied, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-gray-500 italic">{{ $analysisAvailable ? 'No non-moving products detected.' : 'Inventory analysis is temporarily unavailable.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-gray-100 bg-gray-50 flex justify-end">
            <button onclick="closeDssModal('nonMovingModal')" class="px-5 py-2.5 text-sm font-medium text-gray-600 bg-white border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors shadow-sm focus:outline-none">Close Window</button>
        </div>
    </div>
</div>

<!-- RESTOCK MODAL -->
<div id="restockModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print p-4">
    <div class="bg-white rounded-2xl w-full max-w-2xl shadow-2xl flex flex-col max-h-full transform scale-95 transition-transform duration-300" id="restockModalContent">
        <div class="flex items-center justify-between p-5 border-b border-gray-100 bg-red-500 text-white rounded-t-2xl shrink-0">
            <h3 class="text-lg font-semibold flex items-center gap-2">
                <i class="fa-solid fa-cart-arrow-down"></i> Restock Required
            </h3>
            <button onclick="closeDssModal('restockModal')" class="text-white/80 hover:text-white transition-colors focus:outline-none">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <div class="overflow-y-auto p-0 flex-1 custom-scrollbar">
            <table class="w-full text-sm text-left text-gray-500">
                <thead class="text-[10px] text-gray-400 uppercase bg-white sticky top-0 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 font-semibold tracking-wider">Product Name</th>
                        <th class="px-4 py-3 text-center font-semibold tracking-wider">Current Stock</th>
                        <th class="px-4 py-3 text-center font-semibold tracking-wider">Minimum Threshold</th>
                        <th class="px-4 py-3 text-center font-semibold tracking-wider text-red-600">Suggested Top-Up Qty</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($allCriticalRestocks as $item)
                        @php($restockSuggestion = $restockSuggestions[$item->id] ?? null)
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-4 py-3 text-gray-800 font-medium">{{ $item->product_name }}</td>
                            <td class="px-4 py-3 text-center font-bold {{ $item->in_stock == 0 ? 'text-red-600' : 'text-orange-500' }}">{{ $item->in_stock }}</td>
                            <td class="px-4 py-3 text-center text-gray-500">{{ $item->reorder_point }}</td>
                            <td class="px-4 py-3 text-center font-bold text-red-600 bg-red-50/30">
                                @if(($restockSuggestion['status'] ?? null) === 'ready')
                                    +{{ number_format($restockSuggestion['top_up']) }}
                                    <span class="block text-[10px] font-normal text-gray-500">Target: {{ number_format($restockSuggestion['target_stock']) }} total</span>
                                @elseif(($restockSuggestion['status'] ?? null) === 'no_order')
                                    0
                                    <span class="block text-[10px] font-normal text-gray-500">At maximum stock; review reorder point</span>
                                @else
                                    Unavailable
                                    <span class="block text-[10px] font-normal text-gray-500">Review stock data</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-gray-500 italic">{{ $analysisAvailable ? 'No restocks required.' : 'Inventory analysis is temporarily unavailable.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-gray-100 bg-gray-50 flex justify-end">
            <button onclick="closeDssModal('restockModal')" class="px-5 py-2.5 text-sm font-medium text-gray-600 bg-white border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors shadow-sm focus:outline-none">Close Window</button>
        </div>
    </div>
</div>

<style>
    #applyDiscountButton:disabled { opacity: .55; cursor: not-allowed; }
    #discountFeedback[data-state="success"] { color: #86efac; }
    #discountFeedback[data-state="error"] { color: #fca5a5; }
    .custom-scrollbar::-webkit-scrollbar { width: 6px; }
    .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
    .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // ==========================================
    // MODAL OPEN/CLOSE LOGIC
    // ==========================================
    function openDssModal(modalId) {
        const modal = document.getElementById(modalId);
        const content = document.getElementById(modalId + 'Content');
        modal.classList.remove('hidden');
        setTimeout(() => { 
            modal.classList.remove('opacity-0'); 
            content.classList.remove('scale-95'); 
        }, 10);
    }

    function closeDssModal(modalId) {
        if (modalId === 'confirmDiscountModal') {
            pendingDiscount = null;
            document.getElementById('applyConfirmed').value = '0';
        }
        const modal = document.getElementById(modalId);
        const content = document.getElementById(modalId + 'Content');
        modal.classList.add('opacity-0'); 
        content.classList.add('scale-95');
        setTimeout(() => { 
            modal.classList.add('hidden'); 
        }, 300);
    }

    // ==========================================
    // CUSTOM DROPDOWN LOGIC
    // ==========================================
    function toggleSimDropdown() {
        const menu = document.getElementById('simDropdownMenu');
        menu.classList.toggle('hidden');
        if (!menu.classList.contains('hidden')) {
            document.getElementById('simSearchInput').focus();
        }
    }

    function filterSimOptions() {
        const input = document.getElementById('simSearchInput').value.toLowerCase();
        const options = document.querySelectorAll('.sim-option');
        
        options.forEach(option => {
            const text = option.innerText.toLowerCase();
            if (text.includes(input)) {
                option.style.display = 'block';
            } else {
                option.style.display = 'none';
            }
        });
    }

    function selectSimProduct(id, price, displayName, snapshot = '') {
        document.getElementById('selectedProductPrice').value = price;
        document.getElementById('selectedProductId').value = id;
        document.getElementById('applyProductId').value = id;
        document.getElementById('applySnapshot').value = snapshot;
        
        const btnText = document.getElementById('simDropdownText');
        btnText.textContent = displayName;
        btnText.classList.remove('text-gray-400');
        btnText.classList.add('text-white');
        
        document.getElementById('simDropdownMenu').classList.add('hidden');
        
        const currentPriceLabel = document.getElementById('simCurrentPriceLabel');
        currentPriceLabel.classList.remove('hidden');
        currentPriceLabel.textContent = 'Current Price: ₱' + parseFloat(price).toLocaleString('en-US', {minimumFractionDigits: 2});
        
        runSimulation();
    }

    document.getElementById('simOptionsList').addEventListener('click', function(event) {
        const option = event.target.closest('.sim-option');
        if (!option || !this.contains(option)) return;
        selectSimProduct(option.dataset.id, option.dataset.price, option.dataset.label, option.dataset.snapshot);
    });

    document.addEventListener('click', function(event) {
        const container = document.getElementById('customDropdownContainer');
        const menu = document.getElementById('simDropdownMenu');
        if (container && !container.contains(event.target)) {
            menu.classList.add('hidden');
        }
    });

    // ==========================================
    // THE DSS WHAT-IF ENGINE
    // ==========================================
    function formatScenarioMoney(cents) {
        return '₱' + (cents / 100n).toLocaleString('en-US') + '.'
            + (cents % 100n).toString().padStart(2, '0');
    }

    function runSimulation() {
        const slider = document.getElementById('simDiscountSlider');
        const discountLabel = document.getElementById('simDiscountLabel');
        const volumeLabel = document.getElementById('simVolumeLabel');
        const revenueLabel = document.getElementById('simRevenueLabel');
        const newPriceLabel = document.getElementById('simNewPriceLabel');
        const scenarioNote = document.getElementById('simScenarioNote');
        document.getElementById('applyConfirmed').value = '0';
        pendingDiscount = null;
        saveSimulatorState();
        updateDiscountAvailability();

        const discountPercent = parseInt(slider.value);
        discountLabel.textContent = discountPercent + '%';
        slider.style.setProperty('--sim-discount-progress', (discountPercent / 50 * 100) + '%');

        const basePrice = parseFloat(document.getElementById('selectedProductPrice').value);
        const productId = document.getElementById('selectedProductId').value;

        if (!Number.isFinite(basePrice) || basePrice <= 0 || !productId) {
            revenueLabel.textContent = '—';
            volumeLabel.textContent = '—';
            newPriceLabel.classList.add('hidden');
            scenarioNote.textContent = productId
                ? 'A valid current selling price is needed for this scenario.'
                : 'Select a product to review its recorded 30-day sales and an illustrative pricing scenario.';
            return;
        }

        const baseCentavos = Math.round(basePrice * 100);
        const newCentavos = Math.floor((baseCentavos * (100 - discountPercent) + 50) / 100);
        const newPrice = newCentavos / 100;
        document.getElementById('applyNewPrice').value = newPrice.toFixed(2);
        document.getElementById('applyDiscountPercent').value = discountPercent;
        
        newPriceLabel.classList.remove('hidden');
        newPriceLabel.textContent = 'Promo Price: ₱' + newPrice.toLocaleString('en-US', {minimumFractionDigits: 2});

        const option = [...document.querySelectorAll('.sim-option')].find(item => item.dataset.id === productId);
        const baselineStatus = option?.dataset.baselineStatus;
        const recordedUnits = Number(option?.dataset.baselineUnits);
        const recordedDays = Number(option?.dataset.baselineDays);
        const availableStock = Number(option?.dataset.stock);
        if (!['recorded', 'sparse'].includes(baselineStatus)
            || !Number.isSafeInteger(recordedUnits) || recordedUnits <= 0
            || !Number.isSafeInteger(recordedDays) || recordedDays < 1
            || !Number.isSafeInteger(availableStock) || availableStock < 0 || availableStock > 1000000) {
            volumeLabel.textContent = '—';
            revenueLabel.textContent = '—';
            scenarioNote.textContent = baselineStatus === 'none'
                ? 'No sales recorded for this product in the last 30 days. Demand and revenue scenarios are unavailable; missing dates are not zero sales.'
                : 'Recorded sales or stock data cannot support a safe 30-day revenue scenario. The price preview remains available.';
            volumeLabel.classList.replace('text-green-400', 'text-gray-400');
            revenueLabel.classList.replace('text-red-400', 'text-yellow-400');
            return;
        }

        // The 2.5%-per-discount-point response is hypothetical, not fitted to sales.
        // Integer units and centavos retain the same price rounding as the endpoint.
        const volumeBoostPercent = discountPercent * 2.5;
        const demandUnits = (BigInt(recordedUnits) * BigInt(1000 + discountPercent * 25) + 500n) / 1000n;
        const fulfillableUnits = demandUnits < BigInt(availableStock) ? demandUnits : BigInt(availableStock);
        const scenarioRevenueCents = BigInt(newCentavos) * fulfillableUnits;
        const baselineFulfillableUnits = Math.min(recordedUnits, availableStock);
        const baselineRevenueCents = BigInt(baseCentavos) * BigInt(baselineFulfillableUnits);

        volumeLabel.textContent = '+' + volumeBoostPercent.toFixed(1) + '%';
        revenueLabel.textContent = formatScenarioMoney(scenarioRevenueCents);
        scenarioNote.textContent = (baselineStatus === 'sparse' ? 'Sparse history: ' : '')
            + recordedUnits.toLocaleString('en-US') + ' recorded units on ' + recordedDays
            + (recordedDays === 1 ? ' sale date' : ' sale dates')
            + ' in 30 days through today (Manila; coverage unverified). Demand change is hypothetical.'
            + (demandUnits > BigInt(availableStock)
                ? ' Revenue is capped by current stock; no restock assumed.'
                : ' No restock assumed.');

        if (discountPercent === 0) {
            volumeLabel.classList.replace('text-green-400', 'text-gray-400');
            if(volumeLabel.classList.contains('text-red-400')) volumeLabel.classList.replace('text-red-400', 'text-gray-400');
            revenueLabel.classList.replace('text-red-400', 'text-yellow-400');
        } else {
            volumeLabel.classList.replace('text-gray-400', 'text-green-400');
            
            if (scenarioRevenueCents < baselineRevenueCents) {
                revenueLabel.classList.replace('text-yellow-400', 'text-red-400');
            } else {
                revenueLabel.classList.replace('text-red-400', 'text-yellow-400');
            }
        }
    }

    // NEW LOGIC: Dynamic Confirmation Modal
    let pendingDiscount = null;
    let applyingDiscount = false;

    function saveSimulatorState() {
        const productId = document.getElementById('selectedProductId').value;
        const discount = Number(document.getElementById('simDiscountSlider').value);
        if (!productId) return;
        try {
            sessionStorage.setItem(document.getElementById('applyDiscountForm').dataset.stateKey,
                JSON.stringify({ productId, discount }));
        } catch { /* Simulation also works when browser storage is unavailable. */ }
    }

    function updateDiscountAvailability() {
        const form = document.getElementById('applyDiscountForm');
        const productId = document.getElementById('selectedProductId').value;
        const percent = Number(document.getElementById('simDiscountSlider').value);
        const cents = Math.round(Number(document.getElementById('selectedProductPrice').value) * 100);
        const discounted = Math.floor((cents * (100 - percent) + 50) / 100);
        const option = [...document.querySelectorAll('.sim-option')].find(item => item.dataset.id === productId);
        let reason = '';
        if (applyingDiscount) reason = 'Applying the confirmed discount…';
        else if (form.dataset.canApply !== '1') reason = 'Only active, authorized admins can apply discounts. You can still simulate.';
        else if (!productId) reason = 'Select a product and a 5–50% discount to apply.';
        else if (form.dataset.pricingUnavailable === '1' || !document.getElementById('applySnapshot').value)
            reason = option?.dataset.unavailableReason || 'Applying is unavailable for this product. Reload current prices or contact an administrator. You can still simulate.';
        else if (!Number.isInteger(percent) || percent < 5 || percent > 50 || percent % 5 !== 0)
            reason = 'Choose a discount from 5% to 50%, in 5% increments.';
        else if (!Number.isFinite(cents) || discounted <= 0 || discounted >= cents)
            reason = 'The discount must produce a positive price below the current price.';
        document.getElementById('applyDiscountButton').disabled = Boolean(reason);
        document.getElementById('discountAvailability').textContent = reason || 'Review the promo price, then confirm to apply.';
    }

    function invalidateDiscountSnapshot(productId, reason) {
        const option = [...document.querySelectorAll('.sim-option')].find(item => item.dataset.id === productId);
        if (option) { option.dataset.snapshot = ''; option.dataset.unavailableReason = reason; }
        if (document.getElementById('applyProductId').value === productId) document.getElementById('applySnapshot').value = '';
    }

    function showDiscountFeedback(message, success) {
        const feedback = document.getElementById('discountFeedback');
        feedback.textContent = message;
        feedback.dataset.state = success ? 'success' : 'error';
        feedback.classList.remove('hidden');
    }

    function showConfirmModal() {
        const form = document.getElementById('applyDiscountForm');
        updateDiscountAvailability();
        if (form.dataset.canApply !== '1' || document.getElementById('applyDiscountButton').disabled) return;
        const newPrice = document.getElementById('applyNewPrice').value;
        const discountPercent = document.getElementById('applyDiscountPercent').value;
        const productName = document.getElementById('simDropdownText').textContent;
        pendingDiscount = {
            productId: document.getElementById('applyProductId').value,
            snapshot: document.getElementById('applySnapshot').value,
            discountPercent,
        };

        document.getElementById('confirmItemName').textContent = productName;
        document.getElementById('confirmNewPriceText').textContent = '₱' + parseFloat(newPrice).toLocaleString('en-US', {minimumFractionDigits: 2});
        document.getElementById('confirmDiscountText').textContent = discountPercent + '% Markdown';

        openDssModal('confirmDiscountModal');
    }

    async function confirmAndApplyDiscount() {
        const form = document.getElementById('applyDiscountForm');
        if (applyingDiscount || form.dataset.canApply !== '1' || !pendingDiscount
            || document.getElementById('confirmDiscountModal').classList.contains('hidden')) return;
        if (pendingDiscount.productId !== document.getElementById('applyProductId').value
            || pendingDiscount.snapshot !== document.getElementById('applySnapshot').value
            || pendingDiscount.discountPercent !== document.getElementById('applyDiscountPercent').value) return;
        document.getElementById('applyConfirmed').value = '1';
        document.getElementById('confirmApplyDiscount').disabled = true;
        const productId = pendingDiscount.productId;
        const body = new URLSearchParams(new FormData(form));
        pendingDiscount = null;
        applyingDiscount = true;
        updateDiscountAvailability();
        try {
            const response = await fetch(form.action, {
                method: 'POST', credentials: 'same-origin', body,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const result = await response.json();
            if (!response.ok) {
                const message = Object.values(result.errors || {}).flat()[0] || result.message || 'The discount could not be applied.';
                showDiscountFeedback(message, false);
                if ([401, 403].includes(response.status)) form.dataset.canApply = '0';
                if (response.status >= 500) form.dataset.pricingUnavailable = '1';
                if ([401, 403, 409, 419].includes(response.status) || response.status >= 500 || result.errors?.snapshot)
                    invalidateDiscountSnapshot(productId, 'Reload current prices before applying this discount again. You can still simulate.');
            } else {
                if (typeof result.message !== 'string' || Number(result.product_id) !== Number(productId)) throw new Error('Unconfirmed response');
                showDiscountFeedback(result.message, true);
                invalidateDiscountSnapshot(productId, 'This preview has been applied. Reload current prices before applying another discount.');
            }
        } catch {
            showDiscountFeedback('Unable to confirm the result. Reload current prices before trying again.', false);
            invalidateDiscountSnapshot(productId, 'Reload current prices before applying this discount again. You can still simulate.');
        } finally {
            applyingDiscount = false;
            document.getElementById('confirmApplyDiscount').disabled = false;
            closeDssModal('confirmDiscountModal');
            updateDiscountAvailability();
        }
    }

    // ==========================================
    // AUTO-LOAD SIMULATOR FROM URL PARAMETERS
    // ==========================================
    document.addEventListener("DOMContentLoaded", function() {
        const urlParams = new URLSearchParams(window.location.search);
        let saved = null;
        try { saved = JSON.parse(sessionStorage.getItem(document.getElementById('applyDiscountForm').dataset.stateKey)); } catch {}
        const fromLink = urlParams.get('simulate_id');
        const simulateId = fromLink || saved?.productId;
        const savedDiscount = Number(saved?.discount);
        const linkedDiscount = Number(urlParams.get('suggested_discount'));
        const discount = fromLink && Number.isInteger(linkedDiscount) && linkedDiscount >= 5
            && linkedDiscount <= 50 && linkedDiscount % 5 === 0 ? linkedDiscount
            : !fromLink && Number.isInteger(savedDiscount) && savedDiscount >= 0
                && savedDiscount <= 50 && savedDiscount % 5 === 0 ? savedDiscount : 10;
        
        if (simulateId) {
            const optionToClick = [...document.querySelectorAll('.sim-option')].find(item => item.dataset.id === String(simulateId));
            if (optionToClick) {
                optionToClick.click();
                const slider = document.getElementById('simDiscountSlider');
                if (slider) {
                    slider.value = discount;
                    runSimulation();
                }
                setTimeout(() => {
                    document.getElementById('customDropdownContainer').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 300);
            }
        }
        updateDiscountAvailability();
    });

    // Real recorded-revenue forecast. All chart values and copy share this server result.
    const revenueForecastResult = @json($revenueForecast);
    let myForecastChart = null;
    let recordedHistoryChart = null;
    let forecastThemeObserver = null;
    let revenueScaleRegistered = false;

    // Compress positions only. Dataset amounts, currency labels, tooltips and totals stay original.
    function registerRevenueScale() {
        if (revenueScaleRegistered) return;
        const Linear = Chart.registry.getScale('linear');
        class RevenueRootScale extends Linear {
            static id = 'revenueRoot';
            buildTicks() {
                super.buildTicks();
                const low = Math.sqrt(Math.max(0, this.min));
                const span = Math.sqrt(Math.max(0, this.max)) - low;
                const ticks = Array.from({length: 6}, (_, index) => ({value: (low + span * index / 5) ** 2}));
                return this.options.reverse ? ticks.reverse() : ticks;
            }
            getPixelForValue(value) {
                if (value === null) return NaN;
                const low = Math.sqrt(Math.max(0, this.min));
                const span = Math.sqrt(Math.max(0, this.max)) - low || 1;
                return this.getPixelForDecimal((Math.sqrt(Math.max(0, value)) - low) / span);
            }
            getValueForPixel(pixel) {
                const low = Math.sqrt(Math.max(0, this.min));
                const span = Math.sqrt(Math.max(0, this.max)) - low;
                return (low + this.getDecimalForPixel(pixel) * span) ** 2;
            }
        }
        Chart.register(RevenueRootScale);
        revenueScaleRegistered = true;
    }

    function revenueScaleType(large) {
        const choice = document.getElementById('forecastChartScale').value;
        return choice === 'compressed' || (choice === 'auto' && large) ? 'revenueRoot' : 'linear';
    }

    function revenueScaleTitle(type, unit = null) {
        const label = unit || 'PHP';
        return {display: !!unit || type === 'revenueRoot',
            text: label + (type === 'revenueRoot' ? ' · compressed scale' : ''), color: forecastColors().text};
    }

    function forecastColors() {
        const dark = document.documentElement.classList.contains('dark');
        return {
            actual: dark ? '#78a7ef' : '#2563eb',
            forecast: dark ? '#39d7ad' : '#10b981',
            text: dark ? '#bbc5d6' : '#536b8d',
            grid: dark ? '#2c3039' : '#eaf0f8',
            fill: {
                actual: dark ? ['rgba(120,167,239,0.25)', 'rgba(120,167,239,0.025)']
                    : ['rgba(37,99,235,0.28)', 'rgba(37,99,235,0.025)'],
                forecast: dark ? ['rgba(57,215,173,0.20)', 'rgba(57,215,173,0.025)']
                    : ['rgba(16,185,129,0.20)', 'rgba(16,185,129,0.025)']
            }
        };
    }

    function forecastAreaFill(context, series) {
        const colors = forecastColors();
        const area = context.chart.chartArea;
        if (!area) return colors[series];
        const gradient = context.chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
        const stops = colors.fill[series];
        gradient.addColorStop(0, stops[0]);
        gradient.addColorStop(1, stops[1]);
        return gradient;
    }

    function forecastDate(date) {
        return new Intl.DateTimeFormat('en-PH', {month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC'})
            .format(new Date(date + 'T00:00:00Z'));
    }

    function selectedForecastPeriod() {
        return revenueForecastResult.periods[document.getElementById('forecastTimeframe').value];
    }

    function forecastAxisLabel(index) {
        const period = selectedForecastPeriod();
        const bucket = period.chart.buckets[index];
        if (!bucket || bucket.kind === 'gap') return '';
        const date = new Date(bucket.start + 'T00:00:00Z');
        const month = new Intl.DateTimeFormat('en-PH', {month: 'short', timeZone: 'UTC'}).format(date);
        const day = date.getUTCDate().toString();
        // Two short lines fit every forecast date in the seven-day view, including mobile.
        return period.chart.bucketDays === 1 ? [month, day] : month + ' ' + day;
    }

    function forecastDateTicks(scale) {
        const period = selectedForecastPeriod();
        const firstFuture = period.chart.forecastStartIndex;
        const lastFuture = period.chart.buckets.length - 1;
        const width = scale.width || scale.chart.width - 60;
        const pixelsPerBucket = width / Math.max(1, period.chart.buckets.length - 1);
        const chosen = new Set();
        const addIfSpaced = (index, gap) => {
            if (index >= 0 && period.chart.buckets[index]?.kind !== 'gap'
                && [...chosen].every(other => Math.abs(other - index) * pixelsPerBucket >= gap)) chosen.add(index);
        };
        if (period.chart.bucketDays === 1) {
            for (let index = 0; index <= lastFuture; index++) chosen.add(index);
        } else {
            chosen.add(firstFuture);
            chosen.add(lastFuture);
            chosen.add(0);
            chosen.add(period.chart.historyEndIndex);
            const gap = width / (width >= 600 ? 7 : width >= 360 ? 5 : 4);
            addIfSpaced(period.chart.actual.findLastIndex(value => value !== null), gap);
            const steps = width >= 600 ? 6 : 4;
            for (let step = 1; step < steps; step++) {
                addIfSpaced(Math.round(period.chart.historyEndIndex * step / steps), gap);
                addIfSpaced(Math.round(firstFuture + (lastFuture - firstFuture) * step / steps), gap);
            }
        }
        // Select ticks ourselves so Chart.js cannot silently omit either forecast boundary.
        scale.ticks = scale.ticks.filter(tick => chosen.has(tick.value));
    }

    const forecastWindowPlugin = {
        id: 'forecastWindow',
        beforeDraw(chart) {
            const area = chart.chartArea;
            if (!area || !chart.scales.x || !selectedForecastPeriod().forecastAvailable) return;
            const period = selectedForecastPeriod();
            const index = period.chart.forecastStartIndex;
            const boundary = Math.max(area.left, chart.scales.x.getPixelForValue(index - 0.5));
            const dark = document.documentElement.classList.contains('dark');
            const ctx = chart.ctx;
            ctx.save();
            ctx.fillStyle = dark ? 'rgba(57,215,173,0.045)' : 'rgba(16,185,129,0.045)';
            ctx.fillRect(boundary, area.top, area.right - boundary, area.bottom - area.top);
            if (index > period.chart.historyEndIndex + 1) {
                const gapStart = chart.scales.x.getPixelForValue(period.chart.historyEndIndex + 0.5);
                ctx.fillStyle = dark ? 'rgba(187,197,214,0.035)' : 'rgba(83,107,141,0.035)';
                ctx.fillRect(gapStart, area.top, boundary - gapStart, area.bottom - area.top);
                if (boundary - gapStart > 85) {
                    ctx.fillStyle = forecastColors().text;ctx.font = '11px system-ui, sans-serif';ctx.textAlign = 'center';
                    ctx.fillText('No estimates', (gapStart + boundary) / 2, area.top + 13);ctx.textAlign = 'start';
                }
            }
            ctx.strokeStyle = dark ? '#4c9c89' : '#91c8b8';
            ctx.setLineDash([4, 4]);
            ctx.beginPath();ctx.moveTo(boundary, area.top);ctx.lineTo(boundary, area.bottom);ctx.stroke();
            ctx.fillStyle = dark ? '#8ee0c8' : '#387e69';
            ctx.font = '11px system-ui, sans-serif';
            if (area.right - boundary > 75) ctx.fillText('Forecast', boundary + 7, area.top + 13);
            ctx.restore();
        },
        afterDatasetsDraw(chart) {
            const period = selectedForecastPeriod();
            const values = period.chart.actual;
            const points = chart.getDatasetMeta(0).data;
            const ctx = chart.ctx;
            let previous = -1;
            ctx.save();
            ctx.beginPath();
            ctx.rect(chart.chartArea.left, chart.chartArea.top, chart.chartArea.width, chart.chartArea.height);
            ctx.clip();
            ctx.strokeStyle = forecastColors().actual;
            ctx.lineWidth = 2;
            ctx.setLineDash([4, 5]);
            for (let index = 0; index <= period.chart.historyEndIndex; index++) {
                if (values[index] === null) continue;
                if (previous >= 0 && index > previous + 1 && points[previous] && points[index]) {
                    ctx.beginPath();
                    ctx.moveTo(points[previous].x, points[previous].y);
                    ctx.lineTo(points[index].x, points[index].y);
                    ctx.stroke();
                }
                previous = index;
            }
            ctx.restore();
        }
    };

    // Annotation only: never remove, cap or change a recorded amount or a forecast input.
    function describeLargeRevenue(dates, amounts, target, money) {
        if (!target) return false;
        const observations = amounts.flatMap((amount, index) =>
            Number.isFinite(amount) ? [{amount, date: dates[index]}] : []);
        const sorted = observations.map(row => row.amount).sort((a, b) => a - b);
        const middle = Math.floor(sorted.length / 2);
        const median = sorted.length ? (sorted[middle] + sorted[Math.floor((sorted.length - 1) / 2)]) / 2 : 0;
        const largest = observations.reduce((max, row) => !max || row.amount > max.amount ? row : max, null);
        target.hidden = !largest || largest.amount <= 0 || sorted.length < 3 || largest.amount < median * 10;
        target.textContent = target.hidden ? '' : 'Large recorded day: ' + money.format(largest.amount)
            + ' on ' + forecastDate(largest.date) + '. Original values are retained; all sales within the selected period count in the calculation.';
        if (!target.hidden && target.id === 'forecastOutlierNote') {
            target.textContent = 'Large sale: ' + money.format(largest.amount) + ' on ' + forecastDate(largest.date) + '; retained in recorded history.';
        }
        return !target.hidden;
    }

    function updateRevenueSummary(period, ready, money) {
        const history = period.historical;
        document.getElementById('forecastActualTotal').textContent = ready && history.actualTotal !== null ? money.format(history.actualTotal) : 'No records in period';
        document.getElementById('forecastActualPeriod').textContent = ready
            ? forecastDate(history.start) + ' – ' + forecastDate(history.end) : '';
        document.getElementById('forecastActualCoverage').textContent = ready
            ? history.recordedDays + ' of ' + history.windowDays + ' calendar days' : '';
        document.getElementById('forecastDailyAverage').textContent = ready && history.averageDailyRevenue !== null
            ? money.format(history.averageDailyRevenue) : 'Unavailable';
        document.getElementById('forecastAverageBasis').textContent = ready
            ? 'Recorded revenue ÷ ' + history.windowDays + ' completed calendar days; ' + history.recordedDays + ' dates have sales records' : '';
        document.getElementById('forecastEstimatedTotal').textContent = ready && period.forecastAvailable ? money.format(period.total)
            : ready ? 'Insufficient data'
            : revenueForecastResult.status === 'empty' ? 'No sales records available yet.' : 'Unavailable';
        document.getElementById('forecastEstimatedLabelText').textContent = history.provisional ? 'Provisional estimated revenue' : 'Estimated revenue';
        document.getElementById('forecastSelectedRange').textContent = period.rangeLabel + ' · ' + period.days + ' days';
        document.getElementById('forecastBrief').textContent = period.rangeLabel;
        document.getElementById('forecastDateContext').hidden = !ready;
        document.getElementById('forecastRecordedDates').textContent = ready
            ? 'Displayed history: ' + forecastDate(period.chartHistory.start) + ' – ' + forecastDate(period.chartHistory.end) : '';
        document.getElementById('forecastAsOf').textContent = 'As of ' + forecastDate(revenueForecastResult.asOf) + ' · Asia/Manila';
        document.getElementById('forecastChartHelp').hidden = !ready;
        document.getElementById('forecastChartHelp').textContent = history.windowDays + ' complete historical calendar days. '
            + 'Chart points are ' + period.chart.bucketDays + '-day interval totals, with shorter final intervals labelled in tooltips. '
            + 'Dashed blue connectors cross incomplete coverage; missing dates are not confirmed zero-sales days. '
            + (period.forecastAvailable ? period.days + ' future calendar days have provisional interval totals.' : 'Future estimates are withheld without usable recorded revenue.');
        document.getElementById('forecastLimitedHistory').hidden = !history.limited;
        document.getElementById('forecastDetailsWarning').hidden = !history.limited;
        const note = document.getElementById('forecastHistoryNote');
        note.textContent = history.includesToday ? 'Today’s partial sales remain in View Sales History; the chart and average use completed days.'
            : history.olderHistory ? 'No sales recorded in the selected complete-day window; older history remains in View Sales History.' : '';
        note.hidden = !note.textContent;
        const recordedDates = new Set(revenueForecastResult.history.dates);
        const recordedAmounts = period.actual.map((amount, index) => recordedDates.has(period.dates[index]) ? amount : null);
        const largeActual = describeLargeRevenue(period.dates, recordedAmounts, document.getElementById('forecastOutlierNote'), money);
        const largeHistory = describeLargeRevenue(revenueForecastResult.history.dates, revenueForecastResult.history.amounts,
            document.getElementById('historyOutlierNote'), money);
        document.getElementById('forecastScaleControls').hidden = !ready || !(largeActual || largeHistory);
        document.getElementById('forecastScaleNote').textContent = document.getElementById('forecastChartScale').value === 'linear'
            ? 'Linear scale shows actual proportions. Compressed scale is optional for inspecting smaller values.'
            : 'Compressed axes use square-root spacing; labels and tooltips show original PHP amounts.';
        return largeActual;
    }

    function updateForecastChart() {
        const period = revenueForecastResult.periods[document.getElementById('forecastTimeframe').value];
        if (!period) return;
        const canvas = document.getElementById('forecastChart');
        const state = document.getElementById('forecastStatus');
        const summary = document.getElementById('forecastSummary');
        const ready = revenueForecastResult.status === 'ready';
        const unit = period.chart.bucketDays === 1 ? 'daily' : period.chart.bucketDays === 7 ? 'weekly' : '14-day';
        canvas.setAttribute('aria-label', 'Recorded and provisional estimated ' + unit + ' revenue totals in Philippine pesos. Dashed blue connectors cross buckets with no records; they do not represent sales. '
            + (period.forecastAvailable ? period.days + ' future calendar days are forecast.' : 'Forecast unavailable for this period.'));
        document.getElementById('forecastRevenueSummary').hidden = !ready;
        document.getElementById('forecastMethod').hidden = !ready;
        const history = period.historical;
        document.getElementById('forecastInsightText').textContent = ready
            ? period.forecastAvailable ? 'Average = recorded revenue \u00f7 ' + history.windowDays + ' completed calendar days. Provisional estimate = average \u00d7 ' + period.days + ' future days.'
                : 'No numerical forecast is calculated without usable recorded revenue in the observation window.' : '';
        const money = new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP', maximumFractionDigits: 2});
        const largeActual = updateRevenueSummary(period, ready, money);
        summary.textContent = period.rangeLabel + ' · ' + period.days + ' future calendar days'
            + (period.total === null ? ' · ' + (revenueForecastResult.status === 'empty' ? 'No sales records available yet.' : 'Insufficient usable recorded revenue') : ' · Provisional recorded-data forecast: ' + money.format(period.total));
        document.getElementById('forecastEmptyMessage').textContent = ready ? '' : revenueForecastResult.status === 'empty'
            ? 'A provisional forecast will appear when the selected completed-calendar-day window contains usable recorded revenue.' : period.explanation;
        state.hidden = ready;
        canvas.parentElement.hidden = !ready;
        if (!ready) return;

        try {
            if (typeof Chart !== 'function') throw new Error('Chart library unavailable.');
            registerRevenueScale();
            const scaleType = revenueScaleType(largeActual);
            const colors = forecastColors();
            const axisUnit = period.chart.bucketDays === 1 ? 'PHP per day'
                : 'PHP per ' + period.chart.bucketDays + '-day interval';
            const datasets = [
                {label: 'Recorded Revenue', data: period.chart.actual, borderColor: colors.actual,
                    backgroundColor: context => forecastAreaFill(context, 'actual'), borderWidth: 3, fill: 'origin', tension: 0.2, showLine: true,
                    spanGaps: false, pointBackgroundColor: colors.actual,
                    segment: {borderDash: context => {
                        const buckets = selectedForecastPeriod().chart.buckets;
                        const first = buckets[context.p0DataIndex];
                        const second = buckets[context.p1DataIndex];
                        return first.recordedDays < first.days || second.recordedDays < second.days ? [4, 5] : [];
                    }},
                    pointRadius: 3,
                    pointHoverRadius: 4, pointHitRadius: 6},
                {label: 'Estimated Revenue', data: period.chart.predicted, borderColor: colors.forecast,
                    backgroundColor: context => forecastAreaFill(context, 'forecast'), pointBackgroundColor: colors.forecast,
                    borderWidth: 3, borderDash: [5, 5], showLine: true,
                    fill: 'origin', tension: 0, spanGaps: false, pointRadius: 2, pointHoverRadius: 4, pointHitRadius: 6}
            ];
            if (myForecastChart) {
                myForecastChart.data.labels = period.chart.labels;
                myForecastChart.data.datasets = datasets;
                myForecastChart.options.scales.y.type = scaleType;
                myForecastChart.options.scales.y.title = revenueScaleTitle(scaleType, axisUnit);
                myForecastChart.update();
            } else {
                const context = canvas.getContext('2d');
                if (!context) throw new Error('Chart canvas unavailable.');
                myForecastChart = new Chart(context, {
                    type: 'line',
                    plugins: [forecastWindowPlugin],
                    data: {labels: period.chart.labels, datasets},
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        animation: {duration: 300},
                        plugins: {
                            legend: {position: 'top', align: 'end', labels: {usePointStyle: true,
                                boxWidth: 8, padding: 15, color: colors.text,
                                font: {family: 'Inter, system-ui, sans-serif', size: 12}}},
                            tooltip: {callbacks: {
                                title: items => {
                                    const bucket = selectedForecastPeriod().chart.buckets[items[0].dataIndex];
                                    return forecastDate(bucket.start) + (bucket.end === bucket.start ? '' : ' – ' + forecastDate(bucket.end));
                                },
                                label: context => context.dataset.label + ' (' + selectedForecastPeriod().chart.buckets[context.dataIndex].days + '-day total): ' + money.format(context.raw),
                                footer: items => {
                                    const bucket = selectedForecastPeriod().chart.buckets[items[0].dataIndex];
                                    return bucket.kind === 'recorded'
                                        ? bucket.recordedDays + ' of ' + bucket.days + ' dates have recorded sales; missing dates are unknown.'
                                        : 'Provisional calendar-day baseline; not a validated prediction.';
                                }
                            }}
                        },
                        scales: {
                            y: {type: scaleType, title: revenueScaleTitle(scaleType, axisUnit), beginAtZero: true, grid: {color: colors.grid}, border: {display: false},
                                ticks: {color: colors.text, maxTicksLimit: 6, font: {family: 'Inter, system-ui, sans-serif', size: 12},
                                    callback: value => new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP',
                                        notation: 'compact', maximumFractionDigits: 1}).format(value)}},
                            x: {grid: {display: false}, border: {display: false}, afterBuildTicks: forecastDateTicks,
                                ticks: {color: colors.text, autoSkip: false, maxRotation: 0, callback: forecastAxisLabel,
                                    font: context => ({family: 'Inter, system-ui, sans-serif',
                                        size: selectedForecastPeriod().days === 7 && context.chart.width < 380 ? 10 : 11})}}
                        }
                    }
                });
            }
            refreshRecordedHistoryTheme();
        } catch (error) {
            // Keep the genuine result, selector and simulator usable if Chart.js or canvas fails.
            document.getElementById('forecastEmptyTitle').textContent = 'Chart unavailable';
            document.getElementById('forecastEmptyMessage').textContent =
                'Chart unavailable. The date range and forecast summary remain available. Reload the page to retry.';
            state.hidden = false;
            canvas.parentElement.hidden = true;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        updateForecastChart();
        document.getElementById('recordedHistory')?.addEventListener('toggle', renderRecordedHistory);
        forecastThemeObserver = new MutationObserver(function () {
            refreshRecordedHistoryTheme();
            if (!myForecastChart || !myForecastChart.options) return;
            try {
                const colors = forecastColors();
                myForecastChart.data.datasets[0].borderColor = colors.actual;
                myForecastChart.data.datasets[0].pointBackgroundColor = colors.actual;
                myForecastChart.data.datasets[0].backgroundColor = context => forecastAreaFill(context, 'actual');
                myForecastChart.data.datasets[1].borderColor = colors.forecast;
                myForecastChart.data.datasets[1].backgroundColor = context => forecastAreaFill(context, 'forecast');
                myForecastChart.data.datasets[1].pointBackgroundColor = colors.forecast;
                myForecastChart.options.plugins.legend.labels.color = colors.text;
                myForecastChart.options.scales.x.ticks.color = colors.text;
                myForecastChart.options.scales.y.ticks.color = colors.text;
                myForecastChart.options.scales.y.grid.color = colors.grid;
                myForecastChart.options.scales.y.title.color = colors.text;
                myForecastChart.update('none');
            } catch (error) {
                document.getElementById('forecastEmptyTitle').textContent = 'Chart appearance unavailable';
                document.getElementById('forecastEmptyMessage').textContent = 'Chart appearance could not refresh. Reload the page to retry.';
                document.getElementById('forecastStatus').hidden = false;
            }
        });
        forecastThemeObserver.observe(document.documentElement, {attributes: true, attributeFilter: ['class']});
    });

    // A separate observation-only bar chart never connects sparse dates or invents daily activity.
    function renderRecordedHistory() {
        const details = document.getElementById('recordedHistory');
        if (!details?.open || recordedHistoryChart) return;
        try {
            if (typeof Chart !== 'function') throw new Error('Chart library unavailable.');
            registerRevenueScale();
            const colors = forecastColors();
            const scaleType = revenueScaleType(!document.getElementById('historyOutlierNote').hidden);
            const money = new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP'});
            recordedHistoryChart = new Chart(document.getElementById('recordedHistoryChart'), {
                type: 'bar',
                data: {labels: revenueForecastResult.history.dates, datasets: [{
                    label: 'Recorded daily revenue', data: revenueForecastResult.history.amounts,
                    backgroundColor: colors.actual, borderRadius: 3, maxBarThickness: 24
                }]},
                options: {responsive: true, maintainAspectRatio: false, animation: false,
                    plugins: {legend: {display: false}, tooltip: {callbacks: {
                        label: context => money.format(context.raw)
                    }}},
                    scales: {
                        x: {grid: {display: false}, ticks: {color: colors.text, maxTicksLimit: 6, maxRotation: 0}},
                        y: {type: scaleType, title: revenueScaleTitle(scaleType), beginAtZero: true, grid: {color: colors.grid},
                            ticks: {color: colors.text, callback: value => money.format(value)}}
                    }
                }
            });
        } catch (error) {
            document.querySelector('.dss-history-chart').hidden = true;
            document.getElementById('recordedHistoryStatus').hidden = false;
            document.getElementById('recordedHistoryTable').open = true;
        }
    }

    function refreshRecordedHistoryTheme() {
        if (!recordedHistoryChart) return;
        try {
            const colors = forecastColors();
            recordedHistoryChart.data.datasets[0].backgroundColor = colors.actual;
            recordedHistoryChart.options.scales.x.ticks.color = colors.text;
            recordedHistoryChart.options.scales.y.ticks.color = colors.text;
            recordedHistoryChart.options.scales.y.grid.color = colors.grid;
            const scaleType = revenueScaleType(!document.getElementById('historyOutlierNote').hidden);
            recordedHistoryChart.options.scales.y.type = scaleType;
            recordedHistoryChart.options.scales.y.title = revenueScaleTitle(scaleType);
            recordedHistoryChart.update('none');
        } catch (error) {
            document.getElementById('recordedHistoryStatus').hidden = false;
            document.getElementById('recordedHistoryTable').open = true;
        }
    }

    window.addEventListener('beforeunload', () => forecastThemeObserver?.disconnect());
</script>
@endsection
