@extends('layouts.app')

@section('title', 'Sales Module - Ken\'s Marketing')
@section('header_title', 'Sales Management')

@section('content')

<!-- ADD SELECT2 CSS FOR SEARCHABLE DROPDOWN -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<style>
    /* Custom styling to make Select2 match Tailwind's design */
    .select2-container .select2-selection--single {
        height: 38px !important;
        border-color: #e5e7eb !important;
        border-radius: 0.5rem !important;
        background-color: #f9fafb !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 38px !important;
        color: #4b5563 !important;
        font-size: 0.875rem !important;
        padding-left: 12px !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 36px !important;
    }
    .select2-dropdown {
        border-color: #e5e7eb !important;
        border-radius: 0.5rem !important;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06) !important;
    }
    .select2-search__field {
        border-radius: 0.25rem !important;
        outline: none !important;
    }
    .select2-container--default .select2-results__option--highlighted[aria-selected] {
        background-color: #17507E !important; /* Navy 900 */
    }

    /* Keep the searchable product dropdown consistent with application dark mode. */
    .dark .select2-container .select2-selection--single {
        background-color: #1b1d22 !important;
        border-color: #3b3f49 !important;
    }
    .dark .select2-container--default.select2-container--focus .select2-selection--single,
    .dark .select2-container--default.select2-container--open .select2-selection--single {
        border-color: #60a5fa !important;
        box-shadow: 0 0 0 2px rgb(96 165 250 / 0.2) !important;
    }
    .dark .select2-container--default .select2-selection--single .select2-selection__rendered {
        color: #f8fafc !important;
    }
    .dark .select2-container--default .select2-selection--single .select2-selection__placeholder {
        color: #94a3b8 !important;
    }
    .dark .select2-container--default .select2-selection--single .select2-selection__arrow b {
        border-color: #94a3b8 transparent transparent transparent !important;
    }
    .dark .select2-container--default.select2-container--open .select2-selection--single .select2-selection__arrow b {
        border-color: transparent transparent #94a3b8 transparent !important;
    }
    .dark .select2-dropdown,
    .dark .select2-search--dropdown {
        background-color: #141518 !important;
        border-color: #3b3f49 !important;
    }
    .dark .select2-search--dropdown .select2-search__field {
        background-color: #1b1d22 !important;
        border-color: #3b3f49 !important;
        color: #f8fafc !important;
    }
    .dark .select2-results__options {
        background-color: #141518 !important;
    }
    .dark .select2-container--default .select2-results__option {
        background-color: #141518 !important;
        color: #e2e8f0 !important;
    }
    .dark .select2-container--default .select2-results__option[aria-selected="true"] {
        background-color: #23375b !important;
        color: #dbeafe !important;
    }
    .dark .select2-container--default .select2-results__option--highlighted[aria-selected] {
        background-color: #17507E !important;
        color: #ffffff !important;
    }
    
    /* Custom Scrollbar for the locked table */
    .locked-table-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
    .locked-table-scroll::-webkit-scrollbar-track { background: transparent; }
    .locked-table-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
    .locked-table-scroll::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
</style>

<div class="sales-overview space-y-6">
    
    <div class="sales-heading animate-fade-in mb-6">
        <div>
            <h1>Sales Management</h1>
            <p class="text-gray-500 text-sm">Manage and track your daily transactions.</p>
            @if($salesImportReady && $salesImportAdmin && $demoContext)
                <p class="mt-1 text-xs font-semibold text-navy-700">
                    SIMULATED DEMO DATA ONLY · Excluded from business Dashboard, Reports, and DSS totals.
                    <a href="{{ route('sales.index') }}" class="underline">View business sales</a>
                </p>
            @endif
        </div>
        <button type="button" id="sales-import-button" class="sales-import-button" @disabled(!$salesImportReady || !$salesImportAdmin) aria-disabled="{{ (!$salesImportReady || !$salesImportAdmin) ? 'true' : 'false' }}" title="{{ !$salesImportAdmin ? 'Administrator access required' : (!$salesImportReady ? 'Database update required before importing' : 'Import historical sales') }}">
            <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
            <span>Import Sales</span>
        </button>
    </div>

    @if($salesImportReady && $salesImportAdmin)
    <div id="sales-import-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-black/60 p-4" role="dialog" aria-modal="true" aria-labelledby="sales-import-title">
        <div class="w-full max-w-3xl max-h-[90vh] overflow-y-auto rounded-2xl border border-gray-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
                <div>
                    <h2 id="sales-import-title" class="text-xl font-bold text-navy-900">Import Historical Sales</h2>
                    <p class="text-sm text-gray-500">Preview recorded transactions before saving. Current inventory will not change.</p>
                </div>
                <button type="button" id="sales-import-close" class="rounded-lg px-3 py-2 text-gray-500 hover:bg-gray-100" aria-label="Close import window">&times;</button>
            </div>
            <div class="space-y-4 p-6">
                @if($errors->has('sales_file'))
                    <p class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $errors->first('sales_file') }}</p>
                @endif
                @if($errors->has('data_origin'))
                    <p class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $errors->first('data_origin') }}</p>
                @endif
                @if(!$salesImportPreview)
                <form action="{{ route('sales.import.preview') }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    @csrf
                    <div class="min-w-0 flex-1">
                        <label for="historical-sales-file" class="mb-1 block text-sm font-medium text-gray-700">Sales ledger (.xlsx or .csv)</label>
                        <input id="historical-sales-file" name="sales_file" type="file" accept=".xlsx,.csv" required class="block w-full rounded-lg border border-gray-200 bg-gray-50 p-2 text-sm text-gray-700">
                    </div>
                    <input type="hidden" name="data_origin" value="historical_import">
                    <button type="submit" class="rounded-lg bg-navy-900 px-4 py-2.5 text-sm font-semibold text-white">Preview File</button>
                </form>
                <p class="text-xs text-gray-500">Required columns: Receipt No | Date | Product | Qty | Total Amount (PHP). Product names must match one inventory product. Dates without times stay date-only.</p>
                @endif
                @if($salesImportPreview)
                    <div class="border-t border-gray-100 pt-4">
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-semibold text-navy-900">Preview: {{ $salesImportPreview['file_name'] }}</h3>
                            <span class="text-xs font-semibold text-navy-700">{{ $salesImportPreview['data_origin'] === \App\Models\Sale::DEMO_SOURCE ? 'SIMULATED DEMO DATA — excluded from business totals' : 'Verified historical records' }}</span>
                            <span class="text-xs text-gray-500">{{ count($salesImportPreview['rows']) }} rows · {{ collect($salesImportPreview['rows'])->where('status', 'new')->count() }} new · {{ collect($salesImportPreview['rows'])->where('status', 'already imported')->count() }} already imported · {{ $salesImportPreview['unresolved'] }} need selection</span>
                        </div>
                        @if($salesImportPreview['errors'])
                            <p class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ implode(' ', array_slice($salesImportPreview['errors'], 0, 10)) }}</p>
                        @endif
                        @if($salesImportPreview['stale'])
                            <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800" role="alert">This preview is no longer current. Choose Change File and preview again.</p>
                        @endif
                        <div class="max-h-64 overflow-auto rounded-lg border border-gray-200">
                            <table class="min-w-full text-left text-xs">
                                <thead class="sticky top-0 bg-gray-50 text-navy-900"><tr><th class="p-2">Receipt</th><th class="p-2">Date</th><th class="p-2">Product</th><th class="p-2">Qty</th><th class="p-2">Total</th><th class="p-2">Status</th></tr></thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach($salesImportPreview['rows'] as $row)
                                        <tr><td class="p-2">{{ $row['receipt'] }}</td><td class="p-2">{{ $row['date'] }}</td><td class="p-2">{{ $row['product'] }}</td><td class="p-2">{{ $row['quantity'] }}</td><td class="p-2">₱{{ number_format((float) $row['amount'], 2) }}</td><td class="p-2">{{ $row['status'] }}@if($row['product_id']) · ID {{ $row['product_id'] }}@endif</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if($salesImportPreview['needs_resolution'] && !$salesImportPreview['stale'] && $salesImportPreview['ambiguities'])
                            <form action="{{ route('sales.import.resolve') }}" method="POST" class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-3">
                                @csrf
                                <input type="hidden" name="preview_token" value="{{ $salesImportPreview['token'] }}">
                                <h4 class="text-sm font-semibold text-navy-900">Choose an inventory product for each ambiguous row</h4>
                                <p class="mt-1 text-xs text-gray-600">Match each receipt to its actual product. Current prices and stock are shown only to help identify inventory records; imported amounts will stay unchanged.</p>
                                <div class="mt-3 max-h-56 space-y-3 overflow-y-auto">
                                    @foreach($salesImportPreview['rows'] as $row)
                                        @if(isset($salesImportPreview['ambiguities'][(string) $row['line']]))
                                            <div class="rounded-lg border border-blue-100 bg-white p-3">
                                                <label for="import-choice-{{ $row['line'] }}" class="block text-xs font-semibold text-navy-900">Excel row {{ $row['line'] }} · {{ $row['receipt'] }} · {{ $row['date'] }} · {{ $row['product'] }} · Qty {{ $row['quantity'] }} · ₱{{ number_format((float) $row['amount'], 2) }}</label>
                                                <select id="import-choice-{{ $row['line'] }}" name="choices[{{ $row['line'] }}]" required class="mt-2 w-full rounded-lg border border-gray-200 bg-white p-2 text-xs text-navy-900">
                                                    <option value="">Select inventory product</option>
                                                    @foreach($salesImportPreview['ambiguities'][(string) $row['line']] as $candidate)
                                                        <option value="{{ $candidate['id'] }}">ID {{ $candidate['id'] }} · {{ $candidate['sku'] }} · {{ $candidate['product_name'] }} · {{ $candidate['category'] }} · Current price ₱{{ number_format((float) $candidate['unit_price'], 2) }} · Stock {{ $candidate['in_stock'] }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                                <button type="submit" class="mt-3 rounded-lg bg-navy-900 px-4 py-2.5 text-sm font-semibold text-white">Apply Product Matches</button>
                            </form>
                        @endif
                        @if($salesImportPreview['overlap_count'])
                            <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900" role="status">
                                <strong>{{ $salesImportPreview['overlap_count'] }} possible regular-sale overlap(s).</strong> These are warnings, not automatic duplicates. Review the receipts before confirming.
                                @foreach($salesImportPreview['rows'] as $row)
                                    @if($row['regular_overlaps'])
                                        <p class="mt-1">Excel row {{ $row['line'] }} ({{ $row['receipt'] }}) may match regular sale {{ implode(', ', $row['regular_overlaps']) }}: same date, product, quantity and amount.</p>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                        <div class="mt-4 flex flex-wrap items-center justify-end gap-2">
                            <form action="{{ route('sales.import.reset') }}" method="POST" class="mr-auto">
                                @csrf
                                <input type="hidden" name="intent" value="change">
                                <button type="submit" class="rounded-lg border border-gray-200 px-4 py-2.5 text-sm font-semibold text-navy-900">Change File</button>
                            </form>
                            <form id="sales-import-cancel-form" action="{{ route('sales.import.reset') }}" method="POST">
                                @csrf
                                <input type="hidden" name="intent" value="cancel">
                                <button type="submit" class="rounded-lg border border-gray-200 px-4 py-2.5 text-sm font-semibold text-navy-900">Cancel</button>
                            </form>
                            @if(!$salesImportPreview['errors'] && !$salesImportPreview['stale'] && !$salesImportPreview['needs_resolution'] && !$salesImportPreview['unresolved'])
                                <button type="button" id="sales-import-review-button" class="rounded-lg bg-navy-900 px-4 py-2.5 text-sm font-semibold text-white">Confirm Import</button>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
    @if($salesImportPreview && !$salesImportPreview['errors'] && !$salesImportPreview['stale'] && !$salesImportPreview['needs_resolution'] && !$salesImportPreview['unresolved'])
    <div id="sales-import-confirm-dialog" class="hidden fixed inset-0 z-[60] items-center justify-center bg-black/70 p-4" role="dialog" aria-modal="true" aria-labelledby="sales-import-confirm-title">
        <div class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-6 shadow-2xl">
            <h3 id="sales-import-confirm-title" class="text-xl font-bold text-navy-900">Confirm historical sales import</h3>
            <p class="mt-2 text-sm text-gray-600">Review this file before saving its recorded sales.</p>
            <dl class="mt-4 space-y-3 rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm">
                <div><dt class="font-semibold text-gray-600">File</dt><dd class="break-all text-navy-900">{{ $salesImportPreview['file_name'] }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="font-semibold text-gray-600">New records</dt><dd class="font-semibold text-navy-900">{{ $salesImportPreview['summary']['new_count'] }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="font-semibold text-gray-600">Recorded amount</dt><dd class="font-semibold text-navy-900">₱{{ $salesImportPreview['summary']['formatted_amount'] }}</dd></div>
            </dl>
            <form id="sales-import-confirm-form" action="{{ route('sales.import.confirm') }}" method="POST" class="mt-6 flex flex-wrap justify-end gap-2">
                @csrf
                <input type="hidden" name="preview_token" value="{{ $salesImportPreview['token'] }}">
                @if($salesImportPreview['overlap_count'])
                    <label class="flex w-full items-start gap-2 text-xs text-amber-900"><input type="checkbox" name="reviewed_overlaps" value="1" required class="mt-0.5">I reviewed the {{ $salesImportPreview['overlap_count'] }} possible regular-sale overlap(s). These may be independent transactions.</label>
                @endif
                <button type="button" id="sales-import-confirm-back" class="rounded-lg border border-gray-200 px-4 py-2.5 text-sm font-semibold text-navy-900">Back</button>
                <button type="submit" id="sales-import-final-submit" class="rounded-lg bg-navy-900 px-4 py-2.5 text-sm font-semibold text-white">Final Confirm Import</button>
            </form>
        </div>
    </div>
    @endif
    @endif

    <!-- ========================================== -->
    <!-- MINIMALIST TOAST NOTIFICATIONS             -->
    <!-- ========================================== -->
    @if(session('success'))
        <div id="toast-success" class="fixed top-16 right-6 z-50 flex items-center w-full max-w-sm p-4 bg-white border border-gray-100 rounded-2xl shadow-xl animate-fade-in" role="alert">
            <div class="inline-flex items-center justify-center shrink-0 w-8 h-8 text-green-600 bg-green-50 rounded-lg">
                <i class="fa-solid fa-check"></i>
            </div>
            <div class="ml-3 text-sm font-medium text-gray-700 pr-4">{{ session('success') }}</div>
            <button type="button" onclick="closeToast('toast-success')" class="ml-auto -mx-1.5 -my-1.5 bg-white text-gray-400 hover:text-gray-900 rounded-lg p-1.5 hover:bg-gray-50 inline-flex items-center justify-center h-8 w-8 transition-colors">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    @endif

    @if($errors->any())
        <div id="toast-error" class="fixed top-24 right-6 z-50 flex items-center w-full max-w-sm p-4 bg-white border border-gray-100 rounded-2xl shadow-xl animate-fade-in" role="alert">
            <div class="inline-flex items-center justify-center shrink-0 w-8 h-8 text-red-600 bg-red-50 rounded-lg">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>
            <div class="ml-3 text-sm font-medium text-gray-700 pr-4">{{ $errors->first() }}</div>
            <button type="button" onclick="closeToast('toast-error')" class="ml-auto -mx-1.5 -my-1.5 bg-white text-gray-400 hover:text-gray-900 rounded-lg p-1.5 hover:bg-gray-50 inline-flex items-center justify-center h-8 w-8 transition-colors">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    @endif
    <!-- ========================================== -->
    
    <div class="sales-kpis grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 animate-fade-in">
        <div class="sales-card sales-kpi bg-white rounded-2xl p-6 shadow-sm border border-gray-100 hover:-translate-y-1 hover:shadow-lg transition-all duration-300">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-3">
                    <h3 class="font-medium text-gray-500 text-sm">Today's Sales</h3>
                </div>
            </div>
            <h2 class="text-3xl font-bold text-gray-800 tracking-tight">₱{{ number_format($todaySales, 2) }}</h2>
            <p class="text-xs text-gray-400 mt-2">Live total for today</p>
        </div>

        <div class="sales-card sales-kpi bg-white rounded-2xl p-6 shadow-sm border border-gray-100 hover:-translate-y-1 hover:shadow-lg transition-all duration-300">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-3">
                    <h3 class="font-medium text-gray-500 text-sm">This Week</h3>
                </div>
            </div>
            <h2 class="text-3xl font-bold text-gray-800 tracking-tight">₱{{ number_format($weekSales, 2) }}</h2>
            <p class="text-xs text-gray-400 mt-2">Current week accumulated</p>
        </div>

        <div class="sales-card sales-kpi bg-white rounded-2xl p-6 shadow-sm border border-gray-100 hover:-translate-y-1 hover:shadow-lg transition-all duration-300">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-3">
                    <h3 class="font-medium text-gray-500 text-sm">This Month</h3>
                </div>
            </div>
            <h2 class="text-3xl font-bold text-gray-800 tracking-tight">₱{{ number_format($monthSales, 2) }}</h2>
            <p class="text-xs text-gray-400 mt-2">Current month accumulated</p>
        </div>

        <!-- ========================================== -->
        <!-- DYNAMIC WEEKEND FORECAST CARD              -->
        <!-- ========================================== -->
        <div class="sales-card sales-kpi sales-forecast bg-white rounded-2xl p-6 shadow-sm border border-gray-100 hover:-translate-y-1 hover:shadow-lg transition-all duration-300">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-3">
                    <h3 class="font-medium text-gray-500 text-sm">Weekend Forecast</h3>
                </div>
            </div>
            <h2 class="text-3xl font-bold text-gray-800 tracking-tight">{{ $forecastValue }}</h2>
            <p class="text-xs text-gray-400 mt-2">{{ $forecastTitle === 'Insufficient Data' ? 'Insufficient sales history' : 'Estimated weekend sales' }}</p>
        </div>
        <!-- ========================================== -->

    </div>

    <div class="sales-workspace grid grid-cols-1 lg:grid-cols-4 gap-6 animate-fade-in delay-100">
        <!-- ========================================== -->
        <!-- LIVE POS FORM                              -->
        <!-- ========================================== -->
        <div class="sales-card sales-entry bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden lg:col-span-1 flex flex-col">
            <div class="bg-navy-900 text-white p-4 border-b border-navy-700">
                <h2 class="text-md font-semibold flex items-center gap-2">
                    <i class="fa-solid fa-cart-plus"></i> Record Sale
                </h2>
            </div>
            <form action="{{ route('sales.store') }}" method="POST" class="p-4 space-y-4 flex-1 flex flex-col justify-between">
                @csrf
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Customer / Reference</label>
                        <input type="text" name="customer_name" placeholder="e.g. Walk-in or Name" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white transition-colors">
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Select Item from Inventory</label>
                        <select id="productSelect" name="product_id" class="searchable-select w-full" required onchange="updateMaxQuantity(); calculateTotal();">
                            <option value="" disabled selected>Choose item...</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}" data-price="{{ $product->unit_price }}" data-stock="{{ $product->in_stock }}">
                                    {{ $product->product_name }} (Stock: {{ $product->in_stock }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Qty</label>
                            <input type="number" id="qtyInput" name="quantity_sold" min="1" value="1" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white transition-colors" required oninput="calculateTotal()">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Total (₱)</label>
                            <input type="text" id="totalDueDisplay" placeholder="0.00" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm bg-gray-100 text-green-700 font-bold" readonly>
                        </div>
                    </div>
                </div>
                <div class="pt-2 mt-4">
                    <button type="submit" class="sales-process-button w-full text-white text-sm font-medium py-2.5 rounded-lg hover:shadow-lg transition-all duration-200 flex justify-center items-center gap-2">
                        <i class="fa-solid fa-check"></i> Process Sale
                    </button>
                </div>
            </form>
        </div>

    <!-- ========================================== -->
    <!-- LIVE SALES LEDGER TABLE                    -->
    <!-- ========================================== -->
    <div class="sales-card sales-ledger bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden animate-fade-in delay-200">
        
        <!-- HEADER & SEARCH ARE COMPLETELY ISOLATED OUTSIDE THE REFRESH ZONE -->
        <div class="p-5 border-b border-gray-100 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white">
            
            <!-- ISOLATED HEADER FOR RECORD COUNTER UPDATE -->
            <div id="sales-header-count">
                <div class="flex items-center gap-3">
                    <h2 class="text-lg font-semibold text-gray-800 flex items-center gap-3">
                        Recent Sales Ledger
                        <span class="text-[11px] font-bold text-green-700 bg-green-100 border border-green-200 px-2 py-1 rounded-md uppercase tracking-wider shadow-sm">
                            {{ method_exists($recentSales, 'total') ? $recentSales->total() : $recentSales->count() }} Records Found
                        </span>
                    </h2>
                </div>
            </div>
            
            <!-- MODERN UNIFIED SEARCH BAR (Fixed Action Route to prevent URL stacking) -->
            <form action="{{ route('sales.index') }}" id="salesFilterForm" class="w-full md:w-auto relative" onsubmit="event.preventDefault(); applyAjaxFilter();">
                @if($demoContext)<input type="hidden" name="sales_context" value="demo">@endif
                <div class="relative flex items-center w-full sm:w-80">
                    <i class="fa-solid fa-search absolute left-3 text-gray-400 text-xs"></i>
                    
                    <!-- Search Input -->
                    <input type="text" name="search" id="salesSearchInput" value="{{ request('search') }}" onkeyup="debounceAjaxFilter()" placeholder="Search date, customer, product, or RC#..." aria-label="Search sales by date, customer, product, or receipt number" class="pl-8 pr-16 py-2.5 bg-gray-50 border border-gray-200 text-gray-600 text-sm rounded-lg focus:outline-none focus:ring-2 focus:ring-navy-700 focus:bg-white w-full transition-all shadow-sm" autocomplete="off">
                    
                    <!-- Integrated Clear Button (X) -->
                    <button type="button" id="salesClearBtn" onclick="clearSearch()" class="absolute right-10 text-gray-400 hover:text-red-500 transition-colors p-1" style="{{ request('search') ? 'display:block;' : 'display:none;' }}" title="Clear search">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>

                    <!-- Safe Search Trigger (type="button" ignores global scripts) -->
                    <button type="button" onclick="applyAjaxFilter()" class="absolute right-1 bg-navy-900 hover:bg-navy-800 text-white px-3 py-1.5 rounded-md transition-colors" title="Search">
                        <i class="fa-solid fa-arrow-right text-xs"></i>
                    </button>
                </div>
            </form>
        </div>
        
        <!-- ONLY THIS SECTION GETS REPLACED BY AJAX -->
        <div id="sales-table-results">
            <div class="overflow-x-auto locked-table-scroll">
                <table class="w-full text-sm text-left text-gray-500 relative">
                    <thead class="text-xs text-gray-700 uppercase bg-gray-50 sticky top-0 z-10 shadow-sm border-b border-gray-200">
                        <tr>
                            <th scope="col" class="px-6 py-4 font-semibold">Receipt No.</th>
                            <th scope="col" class="px-6 py-4 font-semibold">Date & Time</th>
                            <th scope="col" class="px-6 py-4 font-semibold">Customer</th>
                            <th scope="col" class="px-6 py-4 font-semibold">Purchased Items</th>
                            <th scope="col" class="px-6 py-4 font-semibold text-right">Total Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($recentSales as $sale)
                        <tr class="bg-white hover:bg-gray-50 transition-colors duration-200">
                            <td class="px-6 py-4 font-medium text-navy-700" title="#{{ $sale->receipt_reference }}">#{{ $sale->receipt_reference }}</td>
                            <td class="px-6 py-4 text-xs">{{ $sale->created_at->format('M d, Y') }} @if($sale->has_recorded_time)<br> <span class="text-gray-400">{{ $sale->created_at->format('h:i A') }}</span>@endif</td>
                            <td class="px-6 py-4 text-gray-900 font-medium" title="{{ $sale->customer_name ?? 'Walk-in' }}">{{ $sale->customer_name ?? 'Walk-in' }}</td>
                            @php($ledgerProductName = $sale->import_product_name ?: ($sale->product?->product_name ?? 'Unknown Item'))
                            <td class="px-6 py-4 text-xs font-bold"><span class="sales-product-label {{ mb_strlen($ledgerProductName) > 30 ? 'is-long' : '' }}" title="{{ $sale->quantity_sold }}x {{ $ledgerProductName }}">{{ $sale->quantity_sold }}x <span class="font-normal">{{ $ledgerProductName }}</span></span></td>
                            <td class="px-6 py-4 font-bold text-green-600 text-right">₱{{ number_format($sale->total_amount, 2) }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="sales-ledger-empty px-6 py-12 text-center text-gray-500">
                                @if(request('search'))
                                    No sales transactions found matching "{{ request('search') }}".
                                @else
                                    No sales transactions recorded yet.
                                @endif
                            </td>
                        </tr>
                        @endforelse
                        @for($slot = max(1, $recentSales->count()); $slot < 5; $slot++)
                            <tr class="sales-ledger-placeholder" aria-hidden="true"><td colspan="5">&nbsp;</td></tr>
                        @endfor
                    </tbody>
                </table>
            </div>
            
            <div class="border-t border-gray-100 bg-gray-50 rounded-b-2xl">
                @if(method_exists($recentSales, 'links') && $recentSales->hasPages())
                    <div class="p-4 flex flex-col sm:flex-row items-center justify-between gap-4">
                        <div class="text-sm text-gray-500 font-medium">
                            Page <span class="text-navy-900 font-bold">{{ $recentSales->currentPage() }}</span> of <span class="text-navy-900 font-bold">{{ $recentSales->lastPage() }}</span>
                        </div>
                        <div class="w-full sm:w-auto overflow-x-auto">
                            {{ $recentSales->links() }}
                        </div>
                    </div>
                @endif
            </div>
        </div>
        <!-- END AJAX REPLACEMENT SECTION -->
    </div>
        <!-- ========================================== -->
        <!-- LIVE TOP SELLERS                           -->
        <!-- ========================================== -->
        <div class="sales-card sales-sellers bg-white rounded-2xl p-5 shadow-sm border border-gray-100 lg:col-span-1 flex flex-col">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-md font-semibold text-gray-800">Top Sellers</h2>
                <span class="text-xs text-green-600 bg-green-50 px-2 py-1 rounded font-medium">This Week</span>
            </div>
            <div class="space-y-4 flex-1">
                @forelse($topSellers as $index => $seller)
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded bg-navy-50 text-navy-900 font-bold flex items-center justify-center text-xs">
                            {{ $index + 1 }}
                        </div>
                        <div class="flex-1 sales-seller-details">
                            <h4 class="text-sm font-semibold text-gray-800 line-clamp-1" title="{{ $seller->product->product_name ?? 'Unknown Item' }}">{{ $seller->product->product_name ?? 'Unknown Item' }}</h4>
                            <p class="text-xs text-gray-500">{{ $seller->total_qty }} units sold</p>
                        </div>
                        <div class="text-sm font-bold text-gray-900">₱{{ number_format($seller->total_revenue, 0) }}</div>
                    </div>
                @empty
                    <div class="sales-sellers-empty text-center text-gray-400 text-xs py-4">No sales recorded this week.</div>
                @endforelse
            </div>
            <a href="{{ route('inventory.index') }}" class="mt-4 text-center text-xs text-navy-700 font-medium hover:underline block">View Full Inventory &rarr;</a>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const modal = document.getElementById('sales-import-modal');
        const open = document.getElementById('sales-import-button');
        const close = document.getElementById('sales-import-close');
        if (!modal || !open || !close) return;
        const cancelForm = document.getElementById('sales-import-cancel-form');
        const reviewButton = document.getElementById('sales-import-review-button');
        const confirmDialog = document.getElementById('sales-import-confirm-dialog');
        const confirmBack = document.getElementById('sales-import-confirm-back');
        const confirmForm = document.getElementById('sales-import-confirm-form');
        const finalSubmit = document.getElementById('sales-import-final-submit');
        let cancelling = false;
        let submitting = false;
        const show = () => { modal.classList.remove('hidden'); modal.classList.add('flex'); close.focus(); };
        const hide = () => { modal.classList.add('hidden'); modal.classList.remove('flex'); open.focus(); };
        const hideConfirmation = () => {
            if (!confirmDialog) return;
            confirmDialog.classList.add('hidden');
            confirmDialog.classList.remove('flex');
            reviewButton?.focus();
        };
        const cancel = () => {
            if (!cancelForm) { hide(); return; }
            if (cancelling) return;
            cancelling = true;
            cancelForm.requestSubmit();
        };
        open.addEventListener('click', show);
        close.addEventListener('click', cancel);
        modal.addEventListener('click', event => { if (event.target === modal) cancel(); });
        document.addEventListener('keydown', event => {
            if (event.key !== 'Escape') return;
            if (confirmDialog && !confirmDialog.classList.contains('hidden')) hideConfirmation();
            else if (!modal.classList.contains('hidden')) cancel();
        });
        reviewButton?.addEventListener('click', () => {
            confirmDialog.classList.remove('hidden');
            confirmDialog.classList.add('flex');
            confirmBack.focus();
        });
        confirmBack?.addEventListener('click', hideConfirmation);
        confirmDialog?.addEventListener('click', event => {
            if (event.target === confirmDialog) hideConfirmation();
        });
        confirmForm?.addEventListener('submit', event => {
            if (submitting) { event.preventDefault(); return; }
            submitting = true;
            finalSubmit.disabled = true;
            finalSubmit.textContent = 'Importing...';
            confirmBack.disabled = true;
        });
        @if(session('sales_import_open')) show(); @endif
    });
    // --- INITIALIZE SEARCHABLE DROPDOWN ---
    $(document).ready(function() {
        $('.searchable-select').select2({
            placeholder: "Search or select an item...",
            allowClear: false,
            width: '100%' 
        });
        
        $('.searchable-select').on('change', function() {
            updateMaxQuantity();
            calculateTotal();
        });
    });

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
        if (document.getElementById('toast-success')) setTimeout(() => closeToast('toast-success'), 10000);
        if (document.getElementById('toast-error')) setTimeout(() => closeToast('toast-error'), 10000);
    });

    function calculateTotal() {
        const select = document.getElementById('productSelect');
        const qtyInput = document.getElementById('qtyInput');
        const totalDueDisplay = document.getElementById('totalDueDisplay');

        if (qtyInput.value !== "" && qtyInput.value < 1) qtyInput.value = 1;

        if (select.selectedIndex > 0 && qtyInput.value > 0) {
            const price = parseFloat(select.options[select.selectedIndex].getAttribute('data-price'));
            const stock = parseInt(select.options[select.selectedIndex].getAttribute('data-stock'));
            let currentQty = parseInt(qtyInput.value);

            if (currentQty > stock) {
                alert("Warning: You cannot sell more than the current available stock (" + stock + " units).");
                qtyInput.value = stock;
                currentQty = stock; 
            }

            totalDueDisplay.value = (price * currentQty).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        } else {
            totalDueDisplay.value = '0.00';
        }
    }

    function updateMaxQuantity() {
        const select = document.getElementById('productSelect');
        const qtyInput = document.getElementById('qtyInput');
        
        if (select.selectedIndex > 0) {
            qtyInput.max = select.options[select.selectedIndex].getAttribute('data-stock');
            qtyInput.value = 1; 
        }
    }

    // --- TRUE BULLETPROOF DOM ISOLATION AJAX ---
    let currentFetchId = 0; 
    let currentAbortController = null;
    let currentFetchUrl = null;

    function performAjaxFetch(url) {
        const tableContainer = document.getElementById('sales-table-results');
        const headerCount = document.getElementById('sales-header-count');
        
        if(!tableContainer) return;
        if (currentFetchUrl === url) return;
        
        const fetchId = ++currentFetchId;
        
        if (currentAbortController) {
            currentAbortController.abort();
        }
        currentAbortController = new AbortController();
        currentFetchUrl = url;
        
        tableContainer.style.opacity = '0.5';
        tableContainer.style.transition = 'opacity 0.2s ease-in-out';
        tableContainer.setAttribute('aria-busy', 'true');
        
        fetch(url, { signal: currentAbortController.signal })
            .then(response => {
                if (!response.ok) throw new Error('Sales ledger is unavailable.');
                return response.text();
            })
            .then(html => {
                if (fetchId !== currentFetchId) return;

                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                if (!doc.getElementById('sales-table-results')) throw new Error('Sales ledger response is invalid.');
                
                // UPDATE TABLE & RECORD COUNT (LEAVING THE SEARCH BAR UNTOUCHED)
                tableContainer.innerHTML = doc.getElementById('sales-table-results').innerHTML;
                if (headerCount && doc.getElementById('sales-header-count')) {
                    headerCount.innerHTML = doc.getElementById('sales-header-count').innerHTML;
                }
                
                window.history.pushState({}, '', url);
            })
            .catch(error => {
                if (error.name !== 'AbortError') {
                    console.error("AJAX Error:", error);
                }
            }).finally(() => {
                if (fetchId === currentFetchId) {
                    currentFetchUrl = null;
                    currentAbortController = null;
                    tableContainer.style.opacity = '1';
                    tableContainer.removeAttribute('aria-busy');
                }
            });
    }
    
    let typingTimer;
    function debounceAjaxFilter() {
        clearTimeout(typingTimer);
        
        // Show/Hide the Clear button instantly while typing
        const searchInput = document.getElementById('salesSearchInput');
        const clearBtn = document.getElementById('salesClearBtn');
        if(clearBtn) {
            clearBtn.style.display = searchInput.value.trim().length > 0 ? 'block' : 'none';
        }

        typingTimer = setTimeout(function() {
            applyAjaxFilter();
        }, 500); 
    }

    function applyAjaxFilter(event = null) {
        if (event) event.preventDefault();
        const form = document.getElementById('salesFilterForm');
        const formData = new FormData(form);
        const searchParams = new URLSearchParams(formData).toString();
        
        // STRICT URL FIX: Grab absolute base path to prevent ?search stacking
        const baseUrl = window.location.protocol + "//" + window.location.host + window.location.pathname;
        const url = baseUrl + '?' + searchParams;
        
        performAjaxFetch(url);
    }
    
    // Custom function to clear the search input immediately
    function clearSearch() {
        const input = document.getElementById('salesSearchInput');
        input.value = '';
        document.getElementById('salesClearBtn').style.display = 'none';
        input.focus();
        applyAjaxFilter();
    }

    document.addEventListener("DOMContentLoaded", function() {
        const tableContainer = document.getElementById('sales-table-results');
        if (tableContainer) {
            tableContainer.addEventListener('click', function(e) {
                const link = e.target.closest('a');
                if (link && link.href && link.href.includes('page=')) {
                    e.preventDefault(); 
                    performAjaxFetch(link.href);
                }
            });
        }
    });
</script>
<script id="sales-sellers-size-script">
document.addEventListener('DOMContentLoaded', () => {
    const ledger = document.querySelector('.sales-ledger');
    const sellers = document.querySelector('.sales-sellers');
    if (!ledger || !sellers) return;
    const desktop = window.matchMedia('(min-width: 1281px)');
    const align = () => {
        // A minimum keeps all five products accessible if text needs more room.
        sellers.style.minHeight = desktop.matches ? ledger.getBoundingClientRect().height + 'px' : '';
    };
    const observer = new ResizeObserver(align);
    observer.observe(ledger);
    desktop.addEventListener('change', align);
    align();
    window.addEventListener('beforeunload', () => observer.disconnect(), {once: true});
});
</script>
@endsection
