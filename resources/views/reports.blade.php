@extends('layouts.app')

@section('title', 'Reports Module - Ken\'s Marketing')
@section('header_title', 'Report Center & Analytics')

@section('content')

<div class="reports-overview space-y-6">

    <!-- SUCCESS ALERT WITH "X" DISMISS BUTTON -->
    @if(session('success'))
        <div id="toast-success" class="fixed top-24 right-6 z-50 flex items-center w-full max-w-sm p-4 bg-white border border-gray-100 rounded-2xl shadow-xl animate-fade-in" role="alert">
            <div class="inline-flex items-center justify-center shrink-0 w-8 h-8 text-green-600 bg-green-50 rounded-lg">
                <i class="fa-solid fa-check"></i>
            </div>
            <div class="ml-3 text-sm font-medium text-gray-700 pr-4">{{ session('success') }}</div>
            <button type="button" onclick="closeToast('toast-success')" class="ml-auto -mx-1.5 -my-1.5 bg-white text-gray-400 hover:text-gray-900 rounded-lg p-1.5 hover:bg-gray-50 inline-flex items-center justify-center h-8 w-8 transition-colors">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    @endif

    <div class="reports-heading animate-fade-in">
        <div>
            <h1>Report Center &amp; Analytics</h1>
            <p>Generate, download, and analyze historical business performance.</p>
        </div>
    </div>

    <div class="reports-top-grid animate-fade-in">
        
        <div class="reports-card reports-builder bg-white rounded-2xl p-6 shadow-sm border border-gray-100">
            <div class="reports-card-heading flex items-center gap-3 mb-6 border-b border-gray-100 pb-4">
                <div class="reports-section-icon bg-navy-50 p-2 rounded-lg text-navy-900" aria-hidden="true"><i class="fa-solid fa-file-lines text-lg"></i></div>
                <div>
                    <h2 class="text-lg font-semibold text-gray-800">Custom Report Builder</h2>
                    <p>Create a customized report with the data you need.</p>
                </div>
            </div>
            
            @php
                $builderReports = [
                    'sales_summary' => 'Sales & Revenue Summary',
                    'inventory_audit' => 'Inventory & Stock Audit',
                    'fast_slow' => 'Fast/Slow/Non-Moving Products (DSS)',
                    'profit_margin' => 'Estimated Gross Profit Analysis (30% markup assumption)',
                ];
                // Match the fields exported by report-print and ReportsController::downloadArchive.
                $builderDescriptions = [
                    'sales_summary' => 'Includes sale dates, products sold, quantities, and recorded sales amounts for {period}.',
                    'inventory_audit' => 'Includes product SKUs, categories, unit prices, and current stock quantities. Selected timeframe: {period}; stock reflects current inventory.',
                    'fast_slow' => 'Includes product rankings, units sold, recorded sales revenue, and movement status for {period}. Status also uses current stock and sales history.',
                    'profit_margin' => 'Includes recorded revenue, estimated COGS (100/130), and estimated gross profit (30/130) for {period}. Assumes regular-price sales; discounts may make estimates too high.',
                ];
            @endphp
            <form id="reportBuilderForm" action="{{ route('reports.generate') }}" method="POST">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label for="report-report-type" class="block text-sm font-medium text-gray-700 mb-1">Select Report Type</label>
                        <div class="reports-builder-select">
                        <select id="report-report-type" name="report_type" class="w-full px-3 py-2.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white cursor-pointer transition-colors" required>
                            <option value="" disabled>Choose report type...</option>
                            @foreach($builderReports as $value => $title)
                                <option value="{{ $value }}" data-preview="{{ $builderDescriptions[$value] }}" @selected(old('report_type', 'sales_summary') === $value)>{{ $title }}</option>
                            @endforeach
                        </select>
                        </div>
                    </div>
                    
                    <div>
                        <label for="report-timeframe" class="block text-sm font-medium text-gray-700 mb-1">Timeframe</label>
                        <div class="reports-builder-select">
                        <select id="report-timeframe" name="timeframe" class="w-full px-3 py-2.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white cursor-pointer transition-colors" required>
                            <optgroup label="Recent periods">
                                <option value="today" @selected(old('timeframe', 'this_month') === 'today')>Today</option>
                                <option value="this_week" @selected(old('timeframe', 'this_month') === 'this_week')>This Week</option>
                                <option value="this_month" @selected(old('timeframe', 'this_month') === 'this_month')>This Month</option>
                                <option value="last_month" @selected(old('timeframe', 'this_month') === 'last_month')>Last Month</option>
                            </optgroup>
                            @php
                                $quarterLabels = [
                                    1 => 'Jan - Mar',
                                    2 => 'Apr - Jun',
                                    3 => 'Jul - Sep',
                                    4 => 'Oct - Dec',
                                ];
                            @endphp
                            <optgroup label="Calendar quarters — {{ now()->year }}">
                                @for($quarter = 1; $quarter <= now()->quarter; $quarter++)
                                    <option value="q{{ $quarter }}" @selected(old('timeframe') === "q{$quarter}")>Quarter {{ $quarter }} ({{ $quarterLabels[$quarter] }}, {{ now()->year }})</option>
                                @endfor
                            </optgroup>
                        </select>
                        </div>
                    </div>
                </div>

                <div class="reports-builder-format">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Output Format</label>
                        <div class="reports-formats flex gap-4" role="group" aria-label="Output Format">
                            <label class="flex items-center gap-2 cursor-pointer group">
                                <input type="radio" name="format" value="pdf" class="w-4 h-4 text-navy-700 focus:ring-navy-700 border-gray-300" @checked(old('format', 'pdf') === 'pdf')>
                                <span class="text-sm text-gray-600 group-hover:text-navy-900"><i class="fa-regular fa-file-pdf text-red-500 mr-1"></i> PDF Document</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer group">
                                <input type="radio" name="format" value="excel" class="w-4 h-4 text-navy-700 focus:ring-navy-700 border-gray-300" @checked(old('format') === 'excel')>
                                <span class="text-sm text-gray-600 group-hover:text-navy-900"><i class="fa-regular fa-file-excel text-green-600 mr-1"></i> Excel Spreadsheet</span>
                            </label>
                        </div>
                </div>

                <section class="reports-builder-preview" aria-labelledby="report-preview-heading">
                    <div>
                        <h3 id="report-preview-heading">Report Preview</h3>
                        <p id="report-preview-description" role="status" aria-live="polite" aria-atomic="true">Select a report type to preview its contents.</p>
                        <noscript><p>Select your options above, then generate your report.</p></noscript>
                    </div>
                </section>

                <div class="reports-builder-actions">
                        <button type="submit" class="reports-generate w-full md:w-auto px-6 py-2.5 text-white font-medium rounded-lg hover:shadow-lg transition-all duration-200 flex items-center justify-center gap-2">
                            <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
                            Generate Report
                        </button>
                </div>
            </form>
        </div>

        <!-- Daily Sales Snapshot: actual recorded transaction dates only. -->
        <section class="reports-card reports-snapshot bg-white rounded-2xl p-6 shadow-sm border border-gray-100 flex flex-col" id="daily-sales-snapshot" aria-labelledby="daily-snapshot-heading">
            <div class="snapshot-heading">
                <div>
                    <h2 id="daily-snapshot-heading">Daily Revenue Overview</h2>
                    <p>Recent recorded daily sales totals.</p>
                </div>
            </div>
            @php
                $snapshotRows = array_slice($dailySnapshot, 0, 5);
                $snapshotHighest = null;
                foreach ($snapshotRows as $row) {
                    if ($snapshotHighest === null || (int) $row['centavos'] > (int) $snapshotHighest['centavos']) $snapshotHighest = $row;
                }
            @endphp
            <div class="snapshot-table-wrap" tabindex="0" role="region" aria-label="Recent daily sales totals">
                <table class="snapshot-table">
                    <thead><tr><th scope="col">Date</th><th scope="col">Total Sales (PHP)</th></tr></thead>
                    <tbody id="daily-snapshot-rows">
                        @forelse ($snapshotRows as $row)
                            <tr><td><time datetime="{{ $row['date'] }}">{{ $row['label'] }}</time></td><td>&#8369;{{ $row['formatted_amount'] }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="snapshot-empty">No recorded sales available</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="snapshot-highest" id="daily-snapshot-highest" role="status" aria-live="polite" @if (!$snapshotHighest) hidden @endif>
                <div><span>Highest Recorded Day</span><strong id="daily-snapshot-best">@if ($snapshotHighest){{ $snapshotHighest['label'] }} · &#8369;{{ $snapshotHighest['formatted_amount'] }}@endif</strong></div>
            </div>
        </section>
        <!-- ========================================== -->

    </div>

    <div class="reports-card reports-trend bg-white rounded-2xl p-6 shadow-sm border border-gray-100 animate-fade-in delay-100">
        <div class="flex flex-wrap justify-between items-center mb-6">
            <div class="reports-trend-title"><span class="reports-section-icon" aria-hidden="true"><i class="fa-solid fa-chart-line"></i></span><div><h2>6-Month Revenue vs. Estimated Gross Profit Trend</h2><p title="{{ $revenueTrend['profit_note'] }} {{ $revenueTrend['note'] }}">Estimated gross profit assumes regular prices; discounts may make it too high.</p></div></div>
            <div class="min-w-0 max-w-full bg-gray-50 px-3 py-1 rounded border border-gray-200 text-xs font-medium text-gray-600">
                <label for="reportsRevenuePeriod" class="sr-only">Revenue chart period</label>
                <select id="reportsRevenuePeriod" class="max-w-full bg-transparent text-xs font-medium text-gray-600 focus:outline-none" aria-controls="macroAnalyticsChart reportsTrendCoverage">
                    @foreach (\App\Support\ReportsRevenueTrend::PRESENTATION_PERIODS as $period => $label)
                        <option value="{{ $period }}" @selected($period === 'jan_jun_2026')>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="reports-chart relative w-full">
            <canvas id="macroAnalyticsChart" role="img" aria-label="Recorded revenue and assumption-based estimated gross profit over six calendar months; missing months have unknown coverage" aria-describedby="reportsProfitAvailability reportsTrendCoverage"></canvas>
        </div>
        <p id="reportsProfitAvailability" class="sr-only">{{ $revenueTrend['profit_note'] }}</p>
        <div id="reportsTrendCoverage" class="sr-only">
            <p id="reportsTrendCoverageSummary">{{ $revenueTrend['note'] }}</p>
            <p id="reportsTrendAsOf" class="mt-2">As of {{ $revenueTrend['as_of'] }}.</p>
            <ul id="reportsTrendMonths" class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-2">
                @foreach ($revenueTrend['months'] as $month)
                    <li><strong>{{ $month['label'] }}:</strong>
                        @if ($month['amount'] !== null)
                            ₱{{ number_format((float) $month['amount'], 2) }} · {{ $month['records'] }} transaction(s).
                            @if ($month['estimate_status'] === 'assumption_based')
                                Estimated gross profit: ₱{{ $month['estimated_gross_profit'] }} (estimate).
                            @else
                                Estimated gross profit unavailable for this period.
                            @endif
                        @endif
                        {{ $month['description'] }}
                    </li>
                @endforeach
            </ul>
        </div>
        <p id="reportsTrendStatus" class="reports-trend-status" role="status" aria-live="polite" hidden></p>
    </div>

    <!-- REPORT ARCHIVE SECTION -->
    <div id="report-archive-container" class="reports-card reports-archive bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden animate-fade-in delay-200">
        <div class="reports-archive-heading p-6 border-b border-gray-100 flex justify-between items-center">
            <div class="reports-archive-title"><span class="reports-section-icon" aria-hidden="true"><i class="fa-solid fa-file-lines"></i></span><div><h2>Report Archive</h2><p>Access and manage your previously generated reports.</p></div></div>
            <form id="reportArchiveSearchForm" action="{{ route('reports') }}" method="GET" class="relative" onsubmit="event.preventDefault(); applyReportArchiveSearch();">
                <i class="fa-solid fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400 text-xs"></i>
                <input id="reportArchiveSearchInput" type="text" name="search" value="{{ request('search') }}" oninput="debounceReportArchiveSearch()" placeholder="Search name, type, or date..." aria-label="Search reports by name, type, or generated date" class="pl-8 pr-16 py-2.5 bg-gray-50 border border-gray-200 text-gray-600 text-sm rounded-lg focus:outline-none focus:ring-2 focus:ring-navy-700 focus:bg-white w-64 sm:w-80 transition-all" autocomplete="off">
                <button type="button" id="reportArchiveClearBtn" onclick="clearReportArchiveSearch()" class="absolute right-10 top-1/2 -translate-y-1/2 text-gray-400 hover:text-red-500 p-1" style="{{ request('search') ? 'display:block;' : 'display:none;' }}" title="Clear search"><i class="fa-solid fa-xmark text-sm"></i></button>
                <button type="button" onclick="applyReportArchiveSearch()" class="absolute right-1 top-1/2 -translate-y-1/2 bg-navy-900 hover:bg-navy-800 text-white px-3 py-1.5 rounded-md transition-colors" title="Search"><i class="fa-solid fa-arrow-right text-xs"></i></button>
            </form>
        </div>
        
        <div id="report-archive-results">
        <div class="reports-table-scroll overflow-x-auto" style="overflow-anchor: none;">
            <table class="reports-table w-full text-sm text-left text-gray-500 relative">
                <thead class="text-xs text-gray-700 uppercase bg-gray-50 sticky top-0 shadow-sm z-10 border-b border-gray-200">
                    <tr>
                        <th scope="col" class="px-6 py-4 font-semibold">Report Name</th>
                        <th scope="col" class="px-6 py-4 font-semibold">Type</th>
                        <th scope="col" class="px-6 py-4 font-semibold">Generated On</th>
                        <th scope="col" class="px-6 py-4 font-semibold">Prepared By</th>
                        <th scope="col" class="px-6 py-4 font-semibold text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($archives as $archive)
                        <tr class="bg-white hover:bg-gray-50 transition-colors duration-200">
                            <td class="px-6 py-4 font-medium text-gray-900"><div class="reports-file-name">
                                @if($archive->format == 'pdf')
                                    <i class="fa-regular fa-file-pdf text-red-500 text-lg"></i>
                                @else
                                    <i class="fa-regular fa-file-excel text-green-600 text-lg"></i>
                                @endif
                                <span class="reports-archive-name {{ \Illuminate\Support\Str::length($archive->report_name) > 45 ? 'reports-archive-name-long' : '' }}" title="{{ $archive->report_name }}">{{ $archive->report_name }}</span>
                            </div></td>
                            <td class="px-6 py-4">
                                @if($archive->report_type == 'sales_summary')
                                    <span class="bg-blue-50 text-blue-700 px-2 py-1 rounded text-xs font-medium">Sales Summary</span>
                                @elseif($archive->report_type == 'inventory_audit')
                                    <span class="bg-orange-50 text-orange-700 px-2 py-1 rounded text-xs font-medium">Inventory Audit</span>
                                @elseif($archive->report_type == 'fast_slow')
                                    <span class="bg-yellow-50 text-yellow-700 px-2 py-1 rounded text-xs font-medium">Fast/Slow/Non-Moving</span>
                                @else
                                    <span class="bg-purple-50 text-purple-700 px-2 py-1 rounded text-xs font-medium">Estimated Gross Profit</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-xs">{{ $archive->created_at->format('M d, Y - h:i A') }}</td>
                            <td class="px-6 py-4 text-xs">{{ $archive->prepared_by }}</td>
                            
                            <td class="px-6 py-4 text-right"><div class="reports-row-actions">
                                <!-- SMART BUTTONS -->
                                @if($archive->format == 'pdf')
                                    <a href="{{ route('reports.view', $archive->id) }}" target="_blank" class="inline-flex items-center px-3 py-1.5 bg-red-50 text-red-600 hover:bg-red-100 rounded-md transition-colors text-xs font-semibold border border-red-100" title="View / Print PDF">
                                        <i class="fa-solid fa-file-pdf mr-1.5"></i> Open PDF
                                    </a>
                                @else
                                    <a href="{{ route('reports.download', $archive->id) }}" class="inline-flex items-center px-3 py-1.5 bg-green-50 text-green-700 hover:bg-green-100 rounded-md transition-colors text-xs font-semibold border border-green-100" title="Download Excel (.csv)">
                                        <i class="fa-solid fa-file-excel mr-1.5"></i> Download
                                    </a>
                                @endif

                                <!-- STANDARD FORM DELETE BUTTON -->
                                <form action="{{ route('reports.delete', $archive->id) }}" method="POST" class="inline-block m-0 p-0">
                                    @csrf
                                    @method('DELETE')
                                    <button type="button" data-report-delete data-report-name="{{ $archive->report_name }}" class="inline-flex items-center px-2 py-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-md transition-colors" title="Delete Report" aria-label="Delete report {{ $archive->report_name }}">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </div></td>
                        </tr>
                    @empty
                        <tr class="reports-empty-row">
                            <td colspan="5" class="px-6 py-12 text-center text-gray-500">{{ request('search') ? 'No reports match your search.' : 'No reports have been generated yet. Use the builder above to create one!' }}</td>
                        </tr>
                    @endforelse
                    @for($slot = max(1, $archives->count()); $slot < $archives->perPage(); $slot++)
                        <tr class="reports-placeholder-row" aria-hidden="true"><td colspan="5">&nbsp;</td></tr>
                    @endfor
                </tbody>
            </table>
        </div>
        
        <!-- Pagination sits below the report table. -->
        <div class="reports-pagination border-t border-gray-100 bg-gray-50 rounded-b-2xl">
            <p id="report-archive-fetch-error" class="px-4 pt-2 text-xs text-red-600" role="alert" hidden>Reports could not be updated. Please try again.</p>
            @if(method_exists($archives, 'links'))
                <div class="p-4 flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div class="text-sm text-gray-500 font-medium">
                        Page <span class="text-navy-900 font-bold">{{ $archives->currentPage() }}</span> of <span class="text-navy-900 font-bold">{{ $archives->lastPage() }}</span>
                    </div>
                    <div class="w-full sm:w-auto overflow-x-auto">
                        {{ $archives->links('pagination::simple-tailwind') }}
                    </div>
                </div>
            @endif
        </div>
        </div>
    </div>
</div>

<div id="report-delete-dialog" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4" role="alertdialog" aria-modal="true" aria-labelledby="report-delete-title" aria-describedby="report-delete-description">
    <div class="w-full max-w-sm rounded-2xl border border-gray-200 bg-white p-6 shadow-2xl dark:border-gray-700 dark:bg-[#1b1d22]">
        <h2 id="report-delete-title" class="text-lg font-semibold text-navy-900 dark:text-white">Delete report?</h2>
        <p id="report-delete-description" class="mt-2 text-sm text-gray-600 dark:text-gray-300">This will permanently remove <strong id="report-delete-name" class="font-semibold text-navy-900 dark:text-white"></strong> from the archive.</p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" id="report-delete-cancel" class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-navy-900 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-100 dark:hover:bg-gray-800">Cancel</button>
            <button type="button" id="report-delete-confirm" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Delete report</button>
        </div>
    </div>
</div>

<script>
    (() => {
        const dialog = document.getElementById('report-delete-dialog');
        const name = document.getElementById('report-delete-name');
        const cancel = document.getElementById('report-delete-cancel');
        const confirmDelete = document.getElementById('report-delete-confirm');
        let pendingForm = null;
        let previousFocus = null;

        function closeDialog() {
            dialog.classList.add('hidden');
            dialog.classList.remove('flex');
            pendingForm = null;
            previousFocus?.focus();
        }

        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-report-delete]');
            if (!button) return;
            pendingForm = button.closest('form');
            previousFocus = button;
            name.textContent = button.dataset.reportName;
            dialog.classList.remove('hidden');
            dialog.classList.add('flex');
            cancel.focus();
        });
        cancel.addEventListener('click', closeDialog);
        dialog.addEventListener('click', (event) => { if (event.target === dialog) closeDialog(); });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !dialog.classList.contains('hidden')) closeDialog();
        });
        confirmDelete.addEventListener('click', () => {
            if (!pendingForm?.isConnected || confirmDelete.disabled) return;
            confirmDelete.disabled = true;
            pendingForm.requestSubmit();
        });
    })();
</script>

<script id="report-builder-preview-script">
    (() => {
        const form = document.getElementById('reportBuilderForm');
        const reportType = document.getElementById('report-report-type');
        const timeframe = document.getElementById('report-timeframe');
        const description = document.getElementById('report-preview-description');
        function updatePreview() {
            const summary = reportType.selectedOptions[0]?.dataset.preview;
            const period = timeframe.selectedOptions[0]?.textContent.trim() || 'the selected timeframe';
            description.textContent = summary ? summary.replace('{period}', period) : 'Select a report type to preview its contents.';
        }
        reportType.addEventListener('change', updatePreview);
        timeframe.addEventListener('change', updatePreview);
        window.addEventListener('pageshow', updatePreview);
        form.addEventListener('reset', () => setTimeout(updatePreview, 0));
        updatePreview();
    })();
</script>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // --- TOAST NOTIFICATION LOGIC ---
    function closeToast(id) {
        const toast = document.getElementById(id);
        if (toast) {
            toast.style.opacity = '0';
            toast.style.transform = 'translateY(-10px)';
            toast.style.transition = 'all 0.3s ease-out';
            setTimeout(() => toast.remove(), 300); 
        }
    }

    document.addEventListener("DOMContentLoaded", function() {
        if (document.getElementById('toast-success')) {
            setTimeout(() => closeToast('toast-success'), 10000);
        }
        if (document.getElementById('toast-error')) {
            setTimeout(() => closeToast('toast-error'), 10000);
        }
    });


    document.addEventListener('DOMContentLoaded', function () {
        const canvas = document.getElementById('macroAnalyticsChart');
        const status = document.getElementById('reportsTrendStatus');
        const selector = document.getElementById('reportsRevenuePeriod');
        const trends = @json($revenueTrendPeriods);
        const periodStorageKey = 'kens-reports-revenue-period';
        try {
            const saved = window.localStorage.getItem(periodStorageKey);
            if (Object.hasOwn(trends, saved)) selector.value = saved;
        } catch (_) { /* Storage may be disabled; the selector still works. */ }
        let trend = trends[selector.value];
        let labels = trend.months.map(month => month.label);
        let series = trend.series;
        const money = new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP', minimumFractionDigits: 2, maximumFractionDigits: 2});
        const numeric = value => value === null || value === '' || !Number.isFinite(Number(value)) ? null : Number(value);
        const scaleFor = items => {
            const values = items.flatMap(item => item.values).map(numeric).filter(value => value !== null);
            const magnitude = Math.max(0, ...values.map(value => Math.abs(value)));
            return magnitude >= 1000000 ? {value: 1000000, suffix: 'M', title: 'Currency amount (PHP millions)'}
                : magnitude >= 1000 ? {value: 1000, suffix: 'K', title: 'Currency amount (PHP thousands)'}
                : {value: 1, suffix: '', title: 'Currency amount (PHP)'};
        };
        let unit = scaleFor(series);
        const renderCoverage = () => {
            document.getElementById('reportsTrendCoverageSummary').textContent = trend.note;
            document.getElementById('reportsTrendAsOf').textContent = 'As of ' + trend.as_of + '.';
            const list = document.getElementById('reportsTrendMonths');
            list.replaceChildren();
            trend.months.forEach(month => {
                const item = document.createElement('li');
                const heading = document.createElement('strong');
                heading.textContent = month.label + ': ';
                item.append(heading);
                if (month.amount !== null) {
                    item.append(document.createTextNode(money.format(Number(month.amount)) + ' · ' + month.records + ' transaction(s). '));
                    item.append(document.createTextNode(month.estimate_status === 'assumption_based'
                        ? 'Estimated gross profit: ' + money.format(Number(month.estimated_gross_profit.replaceAll(',', ''))) + ' (estimate). '
                        : 'Estimated gross profit unavailable for this period. '));
                }
                item.append(document.createTextNode(month.description));
                list.append(item);
            });
        };
        const renderAvailability = () => {
            canvas.parentElement.hidden = !trend.has_data;
            status.hidden = trend.has_data;
            if (!trend.has_data) status.textContent = 'No recorded revenue is available for this period yet. Future months have no sales or estimates.';
        };
        renderCoverage();
        renderAvailability();
        const compact = value => {
            const amount = Number(value);
            const size = Math.abs(amount) >= 1000000 ? {value: 1000000, suffix: 'M'}
                : Math.abs(amount) >= 1000 ? {value: 1000, suffix: 'K'} : {value: 1, suffix: ''};
            return '₱' + new Intl.NumberFormat('en-PH', {maximumFractionDigits: 2}).format(amount / size.value) + size.suffix;
        };
        const colors = () => document.documentElement.classList.contains('dark')
            ? {revenue: '#2563EB', estimated_gross_profit: '#10B981', text: '#bbc5d6', grid: '#2c3543', point: '#182332'}
            : {revenue: '#2563EB', estimated_gross_profit: '#10B981', text: '#536b8d', grid: '#e3ebf6', point: '#ffffff'};
        const fill = (context, series) => {
            const area = context.chart.chartArea;
            const dark = document.documentElement.classList.contains('dark');
            const rgb = series === 'estimated_gross_profit' ? '16,185,129' : '37,99,235';
            if (!area) return 'rgba(' + rgb + ',0.12)';
            const gradient = context.chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
            gradient.addColorStop(0, 'rgba(' + rgb + ',' + (dark ? '0.25' : '0.23') + ')');
            gradient.addColorStop(1, 'rgba(' + rgb + ',0.025)');
            return gradient;
        };
        const peaks = {
            id: 'reportsRevenuePeaks',
            afterDatasetsDraw(chart) {
                const {ctx, chartArea: area} = chart;
                const placed = [];
                const palette = colors();
                ctx.save();
                ctx.font = '600 11px Inter, system-ui, sans-serif';
                chart.data.datasets.forEach((dataset, series) => {
                    if (!chart.isDatasetVisible(series)) return;
                    const observations = dataset.data.map(numeric);
                    const finite = observations.filter(value => value !== null);
                    if (!finite.length || finite.every(value => value === 0)) return;
                    const value = Math.max(...finite);
                    const index = observations.indexOf(value);
                    const point = chart.getDatasetMeta(series).data[index];
                    if (!point || point.skip || !Number.isFinite(point.x) || !Number.isFinite(point.y)) return;
                    const text = compact(value) + ' ' + dataset.label.replace(/ \(.*\)$/, '');
                    const width = ctx.measureText(text).width + 12;
                    const height = 22;
                    const left = Math.min(Math.max(point.x - width / 2, area.left + 2), area.right - width - 2);
                    let top = Math.max(area.top + 3, point.y - height - 9);
                    const overlaps = box => left < box.left + box.width + 4 && left + width + 4 > box.left
                        && top < box.top + box.height + 4 && top + height + 4 > box.top;
                    if (placed.some(overlaps)) top = Math.min(area.bottom - height - 3, point.y + 10);
                    if (placed.some(overlaps)) top = Math.max(area.top + 3, Math.min(area.bottom - height - 3, placed[placed.length - 1].top + height + 6));
                    ctx.fillStyle = palette[dataset.seriesKey] || palette.revenue;
                    ctx.beginPath();
                    ctx.roundRect(left, top, width, height, 4);
                    ctx.fill();
                    ctx.fillStyle = document.documentElement.classList.contains('dark') ? '#071a25' : '#ffffff';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(text, left + width / 2, top + height / 2);
                    placed.push({series, index, value, text, left, top, width, height});
                });
                chart.$reportsPeakLabels = placed;
                ctx.restore();
            }
        };
        let chart;
        try {
            if (typeof Chart !== 'function') throw new Error('Chart library unavailable');
            const palette = colors();
            chart = new Chart(canvas.getContext('2d'), {
                type: 'line',
                data: {labels, datasets: series.map(item => ({
                    seriesKey: item.key, label: item.label, data: item.values, yAxisID: 'y',
                    showLine: item.available !== false, fill: item.available === false ? false : 'origin',
                    borderColor: palette[item.key] || palette.revenue,
                    backgroundColor: context => fill(context, item.key),
                    pointBorderColor: palette[item.key] || palette.revenue, pointBackgroundColor: palette.point,
                }))},
                plugins: [peaks],
                options: {
                    responsive: true, maintainAspectRatio: false,
                    animation: {duration: document.body.classList.contains('reduce-motion') || window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 450, easing: 'easeOutQuart'},
                    layout: {padding: {top: 10, right: 8}},
                    datasets: {line: {fill: 'origin', tension: 0.35, cubicInterpolationMode: 'monotone', borderWidth: 2.5, pointRadius: 3.5, pointHoverRadius: 5, pointBorderWidth: 2, spanGaps: false}},
                    interaction: {mode: 'index', intersect: false},
                    plugins: {
                        legend: {position: 'top', align: 'end', labels: {usePointStyle: true, pointStyle: 'circle',
                            boxWidth: 9, boxHeight: 9, color: palette.text, padding: 18,
                            sort: (a, b) => a.datasetIndex - b.datasetIndex,
                            font: {family: 'Inter, system-ui, sans-serif', size: 12}}},
                        tooltip: {backgroundColor: '#012c55', titleColor: '#ffffff', bodyColor: '#ffffff', padding: 12, cornerRadius: 7,
                            itemSort: (a, b) => a.datasetIndex - b.datasetIndex,
                            callbacks: {
                                label: context => context.parsed.y === null
                                    ? context.dataset.label + ': unavailable'
                                    : (context.dataset.seriesKey === 'revenue' ? 'Recorded Revenue' : 'Estimated Gross Profit') + ': ' + money.format(context.parsed.y),
                            }}
                    },
                    scales: {
                        y: {type: 'linear', position: 'left', beginAtZero: true, grace: '12%',
                            title: {display: context => context.chart.width > 480, text: unit.title, color: palette.text, font: {size: 12}},
                            grid: {color: palette.grid}, border: {display: false, dash: [3, 3]},
                            ticks: {color: palette.text, maxTicksLimit: 7, font: {family: 'Inter, system-ui, sans-serif', size: 12},
                                callback: value => '₱' + new Intl.NumberFormat('en-PH', {minimumFractionDigits: unit.suffix ? 1 : 0, maximumFractionDigits: unit.suffix ? 1 : 2}).format(value / unit.value) + unit.suffix}},
                        x: {grid: {color: palette.grid}, border: {display: false, dash: [3, 3]},
                            ticks: {color: palette.text, maxRotation: 0, maxTicksLimit: 6,
                                font: {family: 'Inter, system-ui, sans-serif', size: 12},
                                callback: function (value) { return String(this.getLabelForValue(value)).replace(/^([A-Za-z]{3})[A-Za-z]+/, '$1'); }}}
                    }
                }
            });
            let dark = document.documentElement.classList.contains('dark');
            const observer = new MutationObserver(() => {
                const next = document.documentElement.classList.contains('dark');
                if (next === dark) return;
                dark = next;
                const palette = colors();
                chart.data.datasets.forEach((dataset, index) => {
                    dataset.borderColor = palette[dataset.seriesKey] || palette.revenue;
                    dataset.pointBorderColor = dataset.borderColor;
                    dataset.pointBackgroundColor = palette.point;
                });
                chart.options.plugins.legend.labels.color = palette.text;
                chart.options.scales.y.title.color = palette.text;
                ['x', 'y'].forEach(axis => {
                    chart.options.scales[axis].ticks.color = palette.text;
                    chart.options.scales[axis].grid.color = palette.grid;
                });
                chart.update('none');
            });
            observer.observe(document.documentElement, {attributes: true, attributeFilter: ['class']});
            window.addEventListener('beforeunload', () => observer.disconnect(), {once: true});
        } catch (error) {
            if (chart) chart.destroy();
            chart = null;
            canvas.parentElement.hidden = true;
            document.getElementById('reportsTrendCoverage').classList.remove('sr-only');
            status.textContent = 'The revenue chart is unavailable. Recorded monthly totals remain available above.';
            status.hidden = false;
        }
        selector.addEventListener('change', () => {
            if (!Object.hasOwn(trends, selector.value)) return;
            trend = trends[selector.value];
            labels = trend.months.map(month => month.label);
            series = trend.series;
            unit = scaleFor(series);
            renderCoverage();
            try { window.localStorage.setItem(periodStorageKey, selector.value); } catch (_) { /* Optional persistence. */ }
            if (!chart) return;
            renderAvailability();
            chart.data.labels = labels;
            chart.data.datasets.forEach((dataset, index) => {
                const item = series[index];
                dataset.label = item.label;
                dataset.data = item.values;
                dataset.showLine = item.available !== false;
                dataset.fill = item.available === false ? false : 'origin';
            });
            chart.options.scales.y.title.text = unit.title;
            chart.update();
            if (trend.has_data) chart.resize();
        });
    });

    // Archive results update in place; requests started before a new search are discarded.
    let currentFetchId = 0;
    let currentAbortController = null;
    let currentFetchUrl = null;
    let reportSearchTimer;

    function cancelReportArchiveFetch() {
        currentFetchId++;
        currentAbortController?.abort();
        currentAbortController = null;
        currentFetchUrl = null;
        document.getElementById('report-archive-results')?.setAttribute('aria-busy', 'false');
    }

    function debounceReportArchiveSearch() {
        clearTimeout(reportSearchTimer);
        cancelReportArchiveFetch();
        const input = document.getElementById('reportArchiveSearchInput');
        const clearButton = document.getElementById('reportArchiveClearBtn');
        if (clearButton) clearButton.style.display = input.value.trim() ? 'block' : 'none';
        reportSearchTimer = setTimeout(() => { reportSearchTimer = null; applyReportArchiveSearch(); }, 250);
    }

    function applyReportArchiveSearch() {
        clearTimeout(reportSearchTimer);
        reportSearchTimer = null;
        const input = document.getElementById('reportArchiveSearchInput');
        const url = new URL('{{ route('reports') }}');
        if (input.value.trim()) url.searchParams.set('search', input.value.trim());
        performAjaxFetch(url.toString());
    }

    function clearReportArchiveSearch() {
        const input = document.getElementById('reportArchiveSearchInput');
        input.value = '';
        input.focus();
        clearTimeout(reportSearchTimer);
        reportSearchTimer = null;
        applyReportArchiveSearch();
    }

    function performAjaxFetch(url, pushHistory = true) {
        const tableContainer = document.getElementById('report-archive-container');
        const resultsContainer = document.getElementById('report-archive-results');
        if (!tableContainer || !resultsContainer) return;
        
        const target = new URL(url, location.href);
        if (target.origin !== location.origin || target.pathname !== location.pathname) return;
        if (currentFetchUrl === target.href) return;
        cancelReportArchiveFetch();
        const fetchId = currentFetchId;
        currentAbortController = new AbortController();
        currentFetchUrl = target.href;
        resultsContainer.setAttribute('aria-busy', 'true');
        const errorMessage = document.getElementById('report-archive-fetch-error');
        if (errorMessage) errorMessage.hidden = true;

        fetch(target.href, { signal: currentAbortController.signal, credentials: 'same-origin', headers: {'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest'} })
            .then(response => {
                if (!response.ok || response.redirected) throw new Error('Report archive request failed.');
                return response.text();
            })
            .then(html => {
                if (fetchId !== currentFetchId) return;

                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                
                const newResults = doc.getElementById('report-archive-results');
                if (!newResults) throw new Error('Report archive results were not found.');

                // Replace only the table and pagination. The search input stays
                // mounted so focus and uninterrupted typing are preserved.
                resultsContainer.innerHTML = newResults.innerHTML;
                
                if (pushHistory && target.href !== location.href) window.history.pushState({}, '', target.href);
                const searchInput = document.getElementById('reportArchiveSearchInput');
                searchInput.value = target.searchParams.get('search') || '';
                document.getElementById('reportArchiveClearBtn').style.display = searchInput.value ? 'block' : 'none';
            })
            .catch(error => {
                if (fetchId === currentFetchId && error.name !== 'AbortError' && errorMessage) errorMessage.hidden = false;
            })
            .finally(() => {
                if (fetchId === currentFetchId) {
                    currentAbortController = null;
                    currentFetchUrl = null;
                    resultsContainer.setAttribute('aria-busy', 'false');
                }
            });
    }

    document.addEventListener("DOMContentLoaded", function() {
        const tableContainer = document.getElementById('report-archive-container');

        if (tableContainer) {
            tableContainer.addEventListener('click', function(e) {
                const link = e.target.closest('a');
                
                if (link && link.href && link.href.includes('page=')) {
                    e.preventDefault(); 
                    if (reportSearchTimer) { clearTimeout(reportSearchTimer); reportSearchTimer = null; applyReportArchiveSearch(); return; }
                    if (document.activeElement) {
                        document.activeElement.blur();
                    }

                    performAjaxFetch(link.href);
                }
            });
        }
    });
    window.addEventListener('popstate', () => performAjaxFetch(location.href, false));
</script>


@endsection
