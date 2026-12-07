@extends('layouts.app')

@section('title', 'Inventory Module - Ken\'s Marketing')
@section('header_title', 'Inventory Management')

@section('content')

<style>
</style>

<div class="inventory-overview space-y-6 print:hidden">

    <!-- ========================================== -->
    <!-- MINIMALIST TOAST NOTIFICATIONS             -->
    <!-- ========================================== -->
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

    @if($errors->any())
        <div id="toast-error" class="fixed top-24 right-6 z-50 flex items-center w-full max-w-sm p-4 bg-white border border-gray-100 rounded-2xl shadow-xl animate-fade-in" role="alert">
            <div class="inline-flex items-center justify-center shrink-0 w-8 h-8 text-red-600 bg-red-50 rounded-lg">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>
            <div class="ml-3 text-sm font-medium text-gray-700 pr-4">{{ $errors->first() ?: 'Update Failed! Please check your inputs.' }}</div>
            <button type="button" onclick="closeToast('toast-error')" class="ml-auto -mx-1.5 -my-1.5 bg-white text-gray-400 hover:text-gray-900 rounded-lg p-1.5 hover:bg-gray-50 inline-flex items-center justify-center h-8 w-8 transition-colors">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    @endif
    <!-- ========================================== -->

    <div class="inventory-heading flex justify-between items-end animate-fade-in mb-2">
        <div>
            <h1>Inventory Management</h1>
            <p class="text-gray-500 text-sm">Manage your product inventory, stock levels, and product information.</p>
        </div>
        <div class="flex gap-3 ml-auto pl-4">
            <button type="button" onclick="openImportModal()" class="inventory-import px-4 py-2 bg-white border border-gray-200 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50 hover:shadow transition-all duration-200 flex items-center gap-2">
                <i class="fa-solid fa-file-excel text-green-600"></i> Import Products
            </button>
            
            <button type="button" onclick="openAddProductModal()" class="inventory-add px-4 py-2 bg-white border border-gray-200 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50 hover:shadow transition-all duration-200 flex items-center gap-2">
                <i class="fa-solid fa-plus"></i> Add New Product
            </button>
        </div>
    </div>

    <!-- 4 KPI CARDS (Strictly Global Database Stats) -->
    <div class="inventory-kpis grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 animate-fade-in">
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 hover:-translate-y-1 hover:shadow-lg transition-all duration-300">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-3">
                    <h3 class="font-medium text-gray-500 text-sm">Total SKUs</h3>
                </div>
            </div>
            <h2 class="text-3xl font-bold text-gray-800 tracking-tight">{{ \App\Models\Product::count() }}</h2>
            <p class="text-xs text-gray-400 mt-2">Products in inventory</p>
        </div>

        <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 hover:-translate-y-1 hover:shadow-lg transition-all duration-300 overflow-hidden">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-3">
                    <h3 class="font-medium text-gray-500 text-sm">Total Asset Value</h3>
                </div>
            </div>

            @php
                $totalAssetValue = \App\Models\Product::sum(DB::raw('unit_price * in_stock'));
                $formattedAssetValue = '₱' . number_format($totalAssetValue, 2);
                $length = strlen($formattedAssetValue);
                
                $textSize = 'text-3xl';
                if ($length > 18) {
                    $textSize = 'text-lg';
                } elseif ($length > 14) {
                    $textSize = 'text-xl';
                } elseif ($length > 11) {
                    $textSize = 'text-2xl';
                }
            @endphp

            <h2 class="{{ $textSize }} font-bold text-gray-800 tracking-tight truncate" title="{{ $formattedAssetValue }}">
                {{ $formattedAssetValue }}
            </h2>
            <p class="text-xs text-gray-400 mt-2">Current holding value</p>
        </div>

        <!-- CLICKABLE LIMITED STOCK CARD -->
        <div role="button" tabindex="0" onkeydown="if(event.key === 'Enter' || event.key === ' '){event.preventDefault();this.click();}" onclick="openDssModal('limitedStockModal')" class="bg-orange-50 rounded-2xl p-6 shadow-sm border border-orange-100 hover:-translate-y-1 hover:shadow-lg transition-all duration-300 cursor-pointer border-l-4 border-l-orange-500">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-3">
                    <h3 class="font-medium text-orange-800 text-sm">Limited Stock</h3>
                </div>
                <span class="text-xs font-semibold text-orange-700 underline">View list <i class="fa-solid fa-arrow-up-right-from-square ml-0.5"></i></span>
            </div>
            <h2 class="text-3xl font-bold text-orange-900 tracking-tight">{{ \App\Models\Product::where('in_stock', '>', 0)->whereColumn('in_stock', '<=', 'reorder_point')->count() }}</h2>
            <p class="text-xs text-orange-700 mt-2 font-medium">Approaching reorder point</p>
        </div>

        <!-- CLICKABLE OUT OF STOCK CARD -->
        <div role="button" tabindex="0" onkeydown="if(event.key === 'Enter' || event.key === ' '){event.preventDefault();this.click();}" onclick="openDssModal('outOfStockModal')" class="bg-red-50 rounded-2xl p-6 shadow-sm border border-red-100 hover:-translate-y-1 hover:shadow-lg transition-all duration-300 cursor-pointer border-l-4 border-l-red-500">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-3">
                    <h3 class="font-medium text-red-800 text-sm">Out of Stock</h3>
                </div>
                <span class="text-xs font-semibold text-red-700 underline">View list <i class="fa-solid fa-arrow-up-right-from-square ml-0.5"></i></span>
            </div>
            <h2 class="text-3xl font-bold text-red-900 tracking-tight">{{ \App\Models\Product::where('in_stock', '<=', 0)->count() }}</h2>
            <p class="text-xs text-red-700 mt-2 font-medium">Action required immediately</p>
        </div>
    </div>

    <div class="inventory-content animate-fade-in delay-100">
    <!-- ========================================== -->
    <!-- MAIN PRODUCT LIST                          -->
    <!-- ========================================== -->
    <div id="inventory-table-container" class="inventory-card inventory-masterlist bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden animate-fade-in delay-200" style="overflow-anchor: none;">
        <div class="p-6 border-b border-gray-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
            
            <!-- NEW: Dynamic Records Counter for Table Filter -->
            <h2 class="text-lg font-semibold text-gray-800 flex items-center gap-3">
                Product Masterlist
                <span class="text-[11px] font-bold text-navy-600 bg-blue-50 border border-blue-100 px-2 py-1 rounded-md uppercase tracking-wider shadow-sm">
                    {{ method_exists($products, 'total') ? $products->total() : $products->count() }} Records Found
                </span>
            </h2>
            
            <form action="{{ route('inventory.index') }}" method="GET" class="flex flex-col sm:flex-row gap-3 w-full md:w-auto" id="filterForm" onsubmit="applyAjaxFilter(event)">
                
                <select name="category" id="categoryFilter" onchange="applyAjaxFilter()" class="px-3 py-2 bg-gray-50 border border-gray-200 text-gray-600 text-sm rounded-lg focus:outline-none focus:ring-2 focus:ring-navy-700 focus:bg-white transition-all cursor-pointer">
                    <option value="all" {{ request('category') == 'all' || !request('category') ? 'selected' : '' }}>All Categories</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat }}" {{ request('category') == $cat ? 'selected' : '' }}>{{ $cat }}</option>
                    @endforeach
                </select>

                <select name="status" id="statusFilter" onchange="applyAjaxFilter()" class="px-3 py-2 bg-gray-50 border border-gray-200 text-gray-600 text-sm rounded-lg focus:outline-none focus:ring-2 focus:ring-navy-700 focus:bg-white transition-all cursor-pointer">
                    <option value="all" {{ request('status') == 'all' || !request('status') ? 'selected' : '' }}>All Status</option>
                    <option value="available" {{ request('status') == 'available' ? 'selected' : '' }}>Available</option>
                    <option value="limited_stock" {{ request('status') == 'limited_stock' ? 'selected' : '' }}>Limited Stock</option>
                    <option value="out_of_stock" {{ request('status') == 'out_of_stock' ? 'selected' : '' }}>Out of Stock</option>
                </select>

                <div class="relative flex items-center">
                    <i class="fa-solid fa-search absolute left-3 text-gray-400 text-xs" aria-hidden="true"></i>
                    <input type="text" name="search" id="inventorySearchInput" value="{{ request('search') }}" oninput="debounceAjaxFilter()" placeholder="Search SKU or Name..." aria-label="Search inventory by SKU or product name" class="pl-8 pr-16 py-2.5 bg-gray-50 border border-gray-200 text-gray-600 text-sm rounded-lg focus:outline-none focus:ring-2 focus:ring-navy-700 focus:bg-white w-full sm:w-64 transition-all shadow-sm" autocomplete="off">
                    <button type="button" class="inventory-search-clear absolute right-10 text-gray-400 hover:text-red-500 transition-colors p-1" onclick="clearInventorySearch()" aria-label="Clear product search" title="Clear search"><i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i></button>
                    <button type="submit" class="absolute right-1 bg-navy-900 hover:bg-navy-800 text-white px-3 py-1.5 rounded-md transition-colors" aria-label="Search products" title="Search"><i class="fa-solid fa-arrow-right text-xs" aria-hidden="true"></i></button>
                </div>

            </form>

        </div>
        
        <div class="overflow-x-auto">
            <table class="inventory-table w-full text-sm text-left text-gray-500 relative">
                <thead class="text-xs text-gray-700 uppercase bg-gray-50 sticky top-0 z-10 shadow-sm border-b border-gray-200">
                    <tr>
                        <th scope="col" class="px-6 py-4 font-semibold">SKU</th>
                        <th scope="col" class="px-6 py-4 font-semibold">Product Name</th>
                        <th scope="col" class="px-6 py-4 font-semibold">Category</th>
                        <th scope="col" class="px-6 py-4 font-semibold">Unit Price</th>
                        <th scope="col" class="px-6 py-4 font-semibold text-center">In Stock</th>
                        <th scope="col" class="px-6 py-4 font-semibold text-center">Status</th>
                        <th scope="col" class="px-6 py-4 font-semibold text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($products as $product)
                    <tr class="bg-white hover:bg-gray-50 transition-colors duration-200">
                        <td class="px-6 py-4 font-medium text-navy-700">{{ $product->sku }}</td>
                        <td class="px-6 py-4 text-gray-900 font-medium"><span class="inventory-product-name {{ \Illuminate\Support\Str::length($product->product_name) > 40 ? 'inventory-product-name-long' : '' }}" title="{{ $product->product_name }}">{{ $product->product_name }}</span></td>
                        <td class="px-6 py-4 text-xs">{{ $product->category }}</td>
                        <td class="px-6 py-4">₱{{ number_format($product->unit_price, 2) }}</td>
                        
                        <td class="px-6 py-4 text-center font-bold 
                            @if($product->in_stock <= 0) text-red-600
                            @elseif($product->in_stock <= $product->reorder_point) text-orange-500
                            @else text-gray-800
                            @endif">
                            {{ $product->in_stock }}
                        </td>
                        
                        <td class="px-6 py-4 text-center">
                            @if($product->in_stock <= 0)
                                <span class="bg-red-100 text-red-700 px-2.5 py-1 rounded-full text-xs font-medium border border-red-200">Out of Stock</span>
                            @elseif($product->in_stock <= $product->reorder_point)
                                <span class="bg-orange-100 text-orange-700 px-2.5 py-1 rounded-full text-xs font-medium border border-orange-200">Limited Stock</span>
                            @else
                                <span class="bg-green-100 text-green-700 px-2.5 py-1 rounded-full text-xs font-medium border border-green-200">Available</span>
                            @endif
                        </td>
                        
                        <td class="px-6 py-4 text-right">
                            <button type="button" class="inventory-action-trigger" data-inventory-actions data-product-id="{{ $product->id }}" data-product-name="{{ $product->product_name }}" data-product-stock="{{ $product->in_stock }}" data-reorder-point="{{ $product->reorder_point }}" aria-label="Actions for {{ $product->product_name }}" aria-haspopup="menu" aria-expanded="false" aria-controls="inventory-product-actions-menu">
                                <i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr class="inventory-empty-row">
                    <td colspan="7" class="px-6 py-8 text-center text-gray-500">
                            @if(request('search') || (request('category') && request('category') != 'all') || (request('status') && request('status') != 'all'))
                                No matching records.
                            @else
                                No products found in the database. Add one to get started!
                            @endif
                        </td>
                    </tr>
                    @endforelse
                    @if($products->count() > 0)
                        @for($slot = $products->count(); $slot < $products->perPage(); $slot++)
                            <tr class="inventory-placeholder-row" aria-hidden="true"><td colspan="7">&nbsp;</td></tr>
                        @endfor
                    @endif
                </tbody>
            </table>
        </div>
        
        <div class="border-t border-gray-100 bg-gray-50 rounded-b-2xl">
            <p id="inventory-fetch-error" class="px-4 pt-2 text-xs text-red-600" role="alert" hidden>Products could not be updated. Please try again.</p>
            @if(method_exists($products, 'links'))
                <div class="p-4 flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div class="text-sm text-gray-500 font-medium">
                        Page <span class="text-navy-900 font-bold" id="currentPageDisplay">{{ $products->currentPage() }}</span> of <span class="text-navy-900 font-bold" id="lastPageDisplay">{{ $products->lastPage() }}</span>
                    </div>
                    <div class="w-full sm:w-auto overflow-x-auto">
                        {{ $products->links() }}
                    </div>
                </div>
            @endif
        </div>
    </div>

        <aside class="inventory-side-panels" aria-label="Inventory insights and availability">
            <section class="inventory-card inventory-movement" aria-labelledby="inventory-movement-title">
                <div class="inventory-movement-heading">
                    <h2 id="inventory-movement-title">Inventory Sales Insights</h2>
                    <span class="inventory-movement-bars" aria-hidden="true"><span></span><span></span><span></span></span>
                    <button type="button" class="inventory-movement-more" disabled aria-label="Product movement actions (coming soon)" title="Coming soon"><i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i></button>
                </div>
                <div class="inventory-movement-body">
                    <h3>{{ $stagnantTitle }}</h3>
                    @if($stagnantValue > 0)
                        <dl class="inventory-movement-metrics">
                            <div class="inventory-movement-sold">
                                <dt><span class="inventory-movement-metric-icon" aria-hidden="true"><i class="fa-solid fa-box"></i></span><span class="inventory-movement-metric-label">Sold in 45 days</span></dt>
                                <dd>0 units</dd>
                            </div>
                            <div class="inventory-movement-value">
                                <dt><span class="inventory-movement-metric-icon" aria-hidden="true"><i class="fa-solid fa-tag"></i></span><span class="inventory-movement-metric-label">Current stock value</span></dt>
                                <dd>&#8369;{{ number_format($stagnantValue, 2) }}</dd>
                            </div>
                        </dl>
                        <button type="button" class="inventory-movement-action" onclick="openDssModal('promoModal')"><i class="fa-solid fa-tag" aria-hidden="true"></i><span>Suggest Markdown Promo</span></button>
                    @else
                        <p class="inventory-movement-empty">{{ $stagnantMessage }}</p>
                    @endif
                </div>
            </section>

        <section class="inventory-card inventory-health" aria-labelledby="inventory-health-title">
            <h2 id="inventory-health-title">Overall Stock Availability</h2>
            @php
                $totalCount = \App\Models\Product::count();
                $availableCount = \App\Models\Product::whereColumn('in_stock', '>', 'reorder_point')->count();
                $limitedCount = \App\Models\Product::where('in_stock', '>', 0)->whereColumn('in_stock', '<=', 'reorder_point')->count();
                $outOfStockCount = \App\Models\Product::where('in_stock', '<=', 0)->count();
            @endphp
            <div class="inventory-doughnut">
                <canvas id="stockHealthChart" role="img" aria-label="Stock availability. The counts and percentages are listed below."></canvas>
                <div class="inventory-doughnut-center">
                    <strong>{{ number_format($totalCount) }}</strong>
                    <span>Total SKUs</span>
                </div>
            </div>
            <ul class="inventory-health-legend">
                <li>
                    <span class="stock-dot" style="background: #10b981" aria-hidden="true"></span>
                    <strong>Available Stock</strong><strong>{{ number_format($availableCount) }} items</strong>
                    <small>{{ number_format($totalCount > 0 ? $availableCount / $totalCount * 100 : 0, 1) }}% of total</small>
                </li>
                <li>
                    <span class="stock-dot" style="background: #f59e0b" aria-hidden="true"></span>
                    <strong>Limited Stock</strong><strong>{{ number_format($limitedCount) }} items</strong>
                    <small>{{ number_format($totalCount > 0 ? $limitedCount / $totalCount * 100 : 0, 1) }}% of total</small>
                </li>
                <li>
                    <span class="stock-dot" style="background: #ef4444" aria-hidden="true"></span>
                    <strong>Out of Stock</strong><strong>{{ number_format($outOfStockCount) }} items</strong>
                    <small>{{ number_format($totalCount > 0 ? $outOfStockCount / $totalCount * 100 : 0, 1) }}% of total</small>
                </li>
            </ul>
        </section>
        </aside>

    </div>




</div>


<div id="inventory-product-actions-menu" class="inventory-product-menu" role="menu" aria-label="Product actions" hidden>
    <button type="button" role="menuitem" tabindex="-1" data-inventory-action="restock"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>Restock</span></button>
    <button type="button" role="menuitem" tabindex="-1" data-inventory-action="edit"><i class="fa-solid fa-pen" aria-hidden="true"></i><span>Edit</span></button>
</div>

<!-- ALL MODALS REMAIN THE SAME BELOW -->

<div id="addProductModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print">
    <div class="bg-white rounded-2xl w-full max-w-lg shadow-2xl transform scale-95 transition-transform duration-300" id="modalContent">
        <div class="flex items-center justify-between p-5 border-b border-gray-100 bg-navy-900 text-white rounded-t-2xl">
            <h3 class="text-lg font-semibold flex items-center gap-2">
                <i class="fa-solid fa-box-open"></i> Add New Product
            </h3>
            <button onclick="closeAddProductModal()" class="text-gray-300 hover:text-white transition-colors focus:outline-none">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form action="{{ route('inventory.store') }}" method="POST" class="p-6 space-y-5">
            @csrf
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">SKU</label>
                    <input type="text" name="sku" placeholder="e.g. FUR-1005" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white transition-colors" required>
                </div>
                <div>
                    <div class="flex justify-between items-center mb-1">
                        <label class="block text-sm font-medium text-gray-700">Category</label>
                        <button type="button" onclick="addNewCategory('categorySelect')" class="text-xs font-semibold text-navy-700 hover:text-navy-900 transition-colors focus:outline-none">
                            <i class="fa-solid fa-plus mr-1"></i>Add New
                        </button>
                    </div>
                    <select id="categorySelect" name="category" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white cursor-pointer transition-colors" required>
                        <option value="" disabled selected>Select...</option>
                        <option value="Furniture">Furniture</option>
                        <option value="Appliances">Appliances</option>
                        <option value="Foams">Foams</option>
                        <option value="Speakers">Speakers</option>
                        <option value="TV">TV</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Product Name</label>
                <input type="text" name="product_name" placeholder="e.g. 3-Door Wooden Wardrobe Cabinet" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white transition-colors" required>
            </div>
            <div class="grid grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Unit Price (₱)</label>
                    <input type="number" name="unit_price" step="0.01" placeholder="0.00" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white transition-colors" required>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Initial Stock</label>
                    <input type="number" name="in_stock" min="0" max="1000000" step="1" value="0" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white transition-colors" required>
                </div>
                <div>
                    <label class="block text-sm font-bold text-navy-700 mb-1">Reorder Point</label>
                    <input type="number" name="reorder_point" min="1" value="5" class="w-full px-3 py-2 border border-navy-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-blue-50 focus:bg-white transition-colors" required>
                </div>
            </div>
            <div class="pt-4 mt-2 flex justify-end gap-3 border-t border-gray-100">
                <button type="button" onclick="closeAddProductModal()" class="px-5 py-2.5 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors focus:outline-none">Cancel</button>
                <button type="submit" class="px-5 py-2.5 text-sm font-medium text-white bg-navy-900 rounded-lg hover:bg-navy-700 hover:shadow-lg transition-all flex items-center gap-2 focus:outline-none">
                    <i class="fa-solid fa-floppy-disk"></i> Save Product
                </button>
            </div>
        </form>
    </div>
</div>

<div id="addCategoryModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center p-4 no-print" role="dialog" aria-modal="true" aria-labelledby="addCategoryTitle">
    <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden">
        <div class="flex items-center justify-between p-5 bg-navy-900 text-white">
            <h3 id="addCategoryTitle" class="text-lg font-semibold">Add New Category</h3>
            <button type="button" onclick="closeAddCategoryModal()" class="text-gray-300 hover:text-white transition-colors" aria-label="Close Add New Category"><i class="fa-solid fa-xmark text-xl" aria-hidden="true"></i></button>
        </div>
        <form id="addCategoryForm" class="p-6 space-y-5">
            <div>
                <label for="newCategoryName" class="block text-sm font-medium text-gray-700 mb-1">Category name</label>
                <input id="newCategoryName" type="text" required class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white transition-colors">
            </div>
            <div class="flex justify-end gap-3 border-t border-gray-100 pt-4">
                <button type="button" onclick="closeAddCategoryModal()" class="px-5 py-2.5 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">Cancel</button>
                <button type="submit" class="px-5 py-2.5 text-sm font-medium text-white bg-navy-900 rounded-lg hover:bg-navy-700 transition-colors">Add Category</button>
            </div>
        </form>
    </div>
</div>

<form id="deleteProductForm" action="{{ route('inventory.delete') }}" method="POST" class="hidden">
    @csrf
    <input type="hidden" name="id" id="deleteProductId">
</form>

<div id="editProductModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print">
    <div class="bg-white rounded-2xl w-full max-w-lg shadow-2xl transform scale-95 transition-transform duration-300" id="editModalContent">
        <div class="flex items-center justify-between p-5 border-b border-gray-100 bg-navy-700 text-white rounded-t-2xl">
            <h3 class="text-lg font-semibold flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square"></i> Edit Product
            </h3>
            <button onclick="closeEditProductModal()" class="text-gray-300 hover:text-white transition-colors focus:outline-none">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form action="{{ route('inventory.update') }}" method="POST" class="p-6 space-y-5">
            @csrf
            <input type="hidden" name="id" id="editProductId">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">SKU</label>
                    <input type="text" name="sku" id="editSku" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white transition-colors" required>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Category</label>
                    <select name="category" id="editCategorySelect" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white cursor-pointer transition-colors" required>
                        <option value="" disabled>Select...</option>
                        <option value="Furniture">Furniture</option>
                        <option value="Appliances">Appliances</option>
                        <option value="Foams">Foams</option>
                        <option value="Speakers">Speakers</option>
                        <option value="TV">TV</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Product Name</label>
                <input type="text" name="product_name" id="editName" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white transition-colors" required>
            </div>

            <div class="grid grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Unit Price (₱)</label>
                    <input type="number" name="unit_price" id="editPrice" step="0.01" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white transition-colors" required>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Current Stock</label>
                    <input type="number" name="in_stock" id="editStock" min="0" max="1000000" step="1" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 focus:bg-white transition-colors" required>
                </div>
                <div>
                    <label class="block text-sm font-bold text-navy-700 mb-1">Reorder Point</label>
                    <input type="number" name="reorder_point" id="editRop" min="1" class="w-full px-3 py-2 border border-navy-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-blue-50 focus:bg-white transition-colors" required>
                </div>
            </div>

            <div class="pt-4 mt-2 flex justify-between items-center border-t border-gray-100">
                <button type="button" onclick="openDeleteProductModal(this)" class="text-sm font-medium text-red-500 hover:text-red-700 transition-colors focus:outline-none">
                    <i class="fa-solid fa-trash mr-1"></i> Delete
                </button>
                <div class="flex gap-3">
                    <button type="button" onclick="closeEditProductModal()" class="px-5 py-2.5 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors focus:outline-none">Cancel</button>
                    <button type="submit" id="editProductSubmit" class="px-5 py-2.5 text-sm font-medium text-white bg-navy-700 rounded-lg hover:bg-navy-900 hover:shadow-lg transition-all flex items-center gap-2 focus:outline-none">
                        <i class="fa-solid fa-check"></i> Update Product
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<div id="deleteProductModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center p-4 no-print" role="alertdialog" aria-modal="true" aria-labelledby="deleteProductTitle" aria-describedby="deleteProductWarning">
    <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden">
        <div class="flex items-center justify-between p-5 bg-red-600 text-white">
            <h3 id="deleteProductTitle" class="text-lg font-semibold">Delete Product</h3>
            <button type="button" onclick="closeDeleteProductModal()" class="text-red-100 hover:text-white transition-colors" aria-label="Close Delete Product"><i class="fa-solid fa-xmark text-xl" aria-hidden="true"></i></button>
        </div>
        <div class="p-6">
            <p class="text-sm text-gray-700">Delete <strong id="deleteProductName" class="font-semibold text-gray-900 break-words"></strong>?</p>
            <p id="deleteProductWarning" class="mt-2 text-sm text-red-700">This permanently deletes the product and cannot be undone.</p>
            <div class="flex justify-end gap-3 border-t border-gray-100 pt-4 mt-5">
                <button type="button" onclick="closeDeleteProductModal()" class="px-5 py-2.5 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">Cancel</button>
                <button type="button" id="confirmDeleteProduct" onclick="confirmDeleteProduct()" class="px-5 py-2.5 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700 transition-colors">Delete Product</button>
            </div>
        </div>
    </div>
</div>

<div id="restockShipmentModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print">
    <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl transform scale-95 transition-transform duration-300" id="restockModalBoxContent">
        <div class="flex items-center justify-between p-5 border-b border-gray-100 bg-green-600 text-white rounded-t-2xl">
            <h3 class="text-lg font-semibold flex items-center gap-2">
                <i class="fa-solid fa-truck-ramp-box"></i> Receive Shipment
            </h3>
            <button onclick="closeRestockModal()" class="text-white/80 hover:text-white transition-colors focus:outline-none">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form action="{{ route('inventory.restock') }}" method="POST" class="p-6 space-y-4">
            @csrf
            <input type="hidden" name="product_id" id="restockProductId">
            
            <div class="bg-gray-50 p-3 rounded-xl border border-gray-200">
                <span class="text-xs text-gray-400 uppercase tracking-wider font-bold block">Target Item</span>
                <span class="font-bold text-navy-900 text-base" id="restockProductName">Product Name</span>
                <div class="text-xs text-gray-500 mt-0.5">Current Inventory: <span class="font-bold text-gray-700" id="restockCurrentStock">0</span> units</div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Quantity Delivered</label>
                <input type="number" id="restockQuantityAdded" name="quantity_added" min="1" max="1000000" step="1" placeholder="e.g. 15" class="w-full px-3 py-2 border border-green-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-600 bg-green-50/30 font-bold text-gray-800" required>
                <p id="restockQuantityHelp" class="text-xs text-gray-500 mt-1">You can add up to <span id="restockMaximumQuantity" class="font-semibold">1,000,000</span> more items.</p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Supplier Name</label>
                    <input type="text" name="supplier" placeholder="e.g. Uratex Direct" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">DR / Ref Number</label>
                    <input type="text" name="reference_no" placeholder="e.g. DR-88392" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50">
                </div>
            </div>

            <div class="pt-3 flex justify-end gap-3 border-t border-gray-100 mt-2">
                <button type="button" onclick="closeRestockModal()" class="px-4 py-2 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Cancel</button>
                <button type="submit" id="restockSubmitButton" class="px-5 py-2 text-sm font-bold text-white bg-green-600 rounded-lg hover:bg-green-700 shadow-md transition-all flex items-center gap-2 disabled:bg-gray-300 disabled:text-gray-500 disabled:cursor-not-allowed disabled:shadow-none">
                    <i class="fa-solid fa-check"></i> Add to Inventory
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================== -->
<!-- UPGRADED STAGNANT CAPITAL MODAL            -->
<!-- ========================================== -->
<div id="promoModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print">
    <div class="bg-white rounded-2xl w-full max-w-lg shadow-2xl transform scale-95 transition-transform duration-300" id="promoModalContent">
        <div class="flex items-center justify-between p-5 border-b border-gray-100 bg-white rounded-t-2xl">
            <h3 class="text-lg font-bold text-navy-900 flex items-center gap-2">
                <i class="fa-solid fa-tags text-orange-500"></i> Promotional Pricing Recommendation
            </h3>
            <button onclick="closeDssModal('promoModal')" class="text-gray-400 hover:text-gray-600 focus:outline-none">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        
        <div class="p-6">
            <div class="mb-5">
                <p class="text-sm text-gray-500 font-semibold mb-1 uppercase tracking-wider">Target Item</p>
                <p class="text-lg font-bold text-gray-900 uppercase">{{ $stagnantTitle }}</p>
            </div>
            
            <!-- Product Summary Card -->
            <div class="grid grid-cols-3 gap-3 bg-gray-50 p-4 rounded-xl border border-gray-200 mb-6 text-center">
                @php
                    $item = \App\Models\Product::find($stagnantId);
                    $unitPrice = $item ? $item->unit_price : 0;
                    $stock = $item ? $item->in_stock : 0;
                    $tiedUp = $unitPrice * $stock;
                    
                    $currentPriceCentavos = (int) round((float) $unitPrice * 100);
                    $promoPrice = intdiv($currentPriceCentavos * 90 + 50, 100) / 100;
                    $projectedRecovery = $promoPrice * $stock;
                @endphp
                
                <div>
                    <span class="text-xs text-gray-500 block mb-1">Unsold Stock</span>
                    <span class="font-bold text-gray-800 text-base">{{ $stock }} Units</span>
                </div>
                <div>
                    <span class="text-xs text-gray-500 block mb-1">Current Price</span>
                    <span class="font-bold text-gray-800 text-base">₱{{ number_format($unitPrice, 2) }}</span>
                </div>
                <div>
                    <span class="text-xs text-gray-500 block mb-1">Current Stock Selling Value</span>
                    <span class="font-bold text-red-600 text-base">₱{{ number_format($tiedUp, 2) }}</span>
                </div>
            </div>

            <!-- Strategy Recommendation Box -->
            <div class="bg-orange-50 border border-orange-200 rounded-xl p-5 mb-4">
                <div class="flex justify-between items-center mb-3">
                    <span class="text-xs font-bold uppercase tracking-wider text-orange-800">System Recommendation</span>
                    <span class="bg-orange-200 text-orange-900 text-[10px] font-bold px-2.5 py-1 rounded shadow-sm">10% Markdown</span>
                </div>
                
                <div class="flex items-baseline justify-between mb-3 pb-3 border-b border-orange-200/60">
                    <span class="text-sm font-medium text-gray-700">Suggested Promo Price:</span>
                    <span class="text-2xl font-bold text-green-700">₱{{ number_format($promoPrice, 2) }} <span class="text-sm line-through text-gray-400 font-normal ml-1">₱{{ number_format($unitPrice, 2) }}</span></span>
                </div>
                
                <p class="text-[11px] text-orange-800 leading-relaxed flex items-start gap-2">
                    <i class="fa-solid fa-chart-line mt-0.5 text-orange-500 shrink-0"></i>
                    <span>Potential recorded sales revenue: <strong>₱{{ number_format($projectedRecovery, 2) }}</strong> if all {{ $stock }} units are sold at the suggested promo price. This is not a sales or timing guarantee; actual acquisition costs and supplier margins have not been verified.</span>
                </p>
            </div>
        </div>
        
        <div class="p-4 border-t border-gray-100 bg-gray-50 rounded-b-2xl flex justify-center gap-3">
            <button onclick="closeDssModal('promoModal')" class="px-8 py-2.5 text-sm font-medium text-gray-600 bg-white border border-gray-200 rounded-lg hover:bg-gray-100 transition-colors shadow-sm focus:outline-none">Close</button>
            <a href="{{ route('dss-insights', ['simulate_id' => $stagnantId, 'suggested_discount' => 10]) }}" class="px-8 py-2.5 text-sm font-bold text-white bg-navy-900 rounded-lg hover:bg-navy-800 transition-all shadow-md flex items-center gap-2 focus:outline-none group">
                <i class="fa-solid fa-layer-group text-yellow-400"></i> Simulate in DSS Insights
            </a>
        </div>
    </div>
</div>

<div id="importExcelModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print p-4">
    <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl transform scale-95 transition-transform duration-300" id="importModalContent">
        <div class="flex items-center justify-between p-5 border-b border-gray-100 bg-gray-50 text-gray-700 rounded-t-2xl">
            <h3 class="text-lg font-semibold flex items-center gap-2">
                <i class="fa-solid fa-file-excel text-green-600"></i>  Import Inventory
            </h3>
            <button onclick="closeImportModal()" class="text-gray-400 hover:text-gray-700 transition-colors focus:outline-none">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form action="{{ route('inventory.import') }}" method="POST" enctype="multipart/form-data" class="p-6 space-y-4">
            @csrf
            <div class="bg-blue-50 border border-blue-200 p-3 rounded-lg text-xs text-blue-800 mb-4">
                <strong>Smart Importer Active:</strong> The system is configured to automatically read the official <strong>Ken's Marketing</strong> inventory format. It will skip header titles and extract data starting from Row 4.
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Upload Excel File (.xlsx, .csv)</label>
                <input type="file" name="excel_file" accept=".xlsx, .xls, .csv" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 bg-gray-50 cursor-pointer hover:bg-white transition-colors" required>
            </div>
            <div class="pt-3 flex justify-end gap-3 border-t border-gray-100 mt-2">
                <button type="button" onclick="closeImportModal()" class="px-4 py-2 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Cancel</button>
                <button type="submit" class="px-5 py-2 text-sm font-bold text-white bg-green-600 rounded-lg hover:bg-green-700 shadow-md transition-all flex items-center gap-2">
                    <i class="fa-solid fa-upload"></i> Upload & Process
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================== -->
<!-- NEW KPI DRILL-DOWN MODALS                  -->
<!-- ========================================== -->


@php
    $limitedItems = \App\Models\Product::where('in_stock', '>', 0)->whereColumn('in_stock', '<=', 'reorder_point')->get();
    $outItems = \App\Models\Product::where('in_stock', '<=', 0)->get();
@endphp
<!-- LIMITED STOCK MODAL -->
<div id="limitedStockModal" class="inventory-stock-modal fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print p-4" role="dialog" aria-modal="true" aria-labelledby="limited-stock-title" aria-describedby="limited-stock-description">
    <div class="inventory-stock-panel bg-white rounded-2xl w-full shadow-2xl flex flex-col transform scale-95 transition-transform duration-300 overflow-hidden" id="limitedStockModalContent">
        <div class="inventory-stock-header inventory-stock-header-limited">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            <div><h3 id="limited-stock-title">Limited Stock Items (Approaching Reorder Point)</h3><p id="limited-stock-description">These items are running low. Restock to avoid stockouts.</p></div>
            <button type="button" onclick="closeDssModal('limitedStockModal')" class="inventory-stock-dismiss" aria-label="Close limited stock items"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="inventory-stock-body">
            <div class="inventory-stock-toolbar">
                <label class="inventory-stock-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="sr-only">Search limited stock by SKU or product name</span><input type="search" data-stock-search placeholder="Search by SKU or product name..." autocomplete="off"></label>
                <span class="inventory-stock-count" data-stock-count role="status" aria-live="polite">{{ $limitedItems->count() }} items found</span>
            </div>
            <div class="inventory-stock-table-wrap">
                <table class="inventory-stock-table">
                    <thead><tr><th scope="col">SKU</th><th scope="col">Product Name</th><th scope="col" class="stock-number">In Stock</th><th scope="col" class="stock-number">Reorder Point</th><th scope="col" class="stock-action">Action</th></tr></thead>
                    <tbody>
                        @foreach($limitedItems as $item)
                            <tr data-stock-row>
                                <td class="inventory-stock-sku" data-stock-sku>{{ $item->sku }}</td>
                                <td class="inventory-stock-name" data-stock-name>{{ $item->product_name }}</td>
                                <td class="stock-number inventory-stock-low">{{ $item->in_stock }}</td>
                                <td class="stock-number">{{ $item->reorder_point }}</td>
                                <td class="stock-action"><button type="button" class="inventory-quick-restock" data-quick-restock data-product-id="{{ $item->id }}" data-product-name="{{ $item->product_name }}" data-product-stock="{{ $item->in_stock }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> Quick Restock<span class="sr-only"> {{ $item->product_name }}</span></button></td>
                            </tr>
                        @endforeach
                        <tr data-stock-empty @if($limitedItems->isNotEmpty()) hidden @endif><td colspan="5">No limited stock items found.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="inventory-stock-footer"><button type="button" onclick="closeDssModal('limitedStockModal')">Close Window</button></div>
    </div>
</div>

<!-- OUT OF STOCK MODAL -->
<div id="outOfStockModal" class="inventory-stock-modal fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center transition-opacity opacity-0 no-print p-4" role="dialog" aria-modal="true" aria-labelledby="out-stock-title" aria-describedby="out-stock-description">
    <div class="inventory-stock-panel bg-white rounded-2xl w-full shadow-2xl flex flex-col transform scale-95 transition-transform duration-300 overflow-hidden" id="outOfStockModalContent">
        <div class="inventory-stock-header inventory-stock-header-empty">
            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
            <div><h3 id="out-stock-title">Out of Stock Items (Immediate Action Required)</h3><p id="out-stock-description">These products need replenishing to avoid lost sales.</p></div>
            <button type="button" onclick="closeDssModal('outOfStockModal')" class="inventory-stock-dismiss" aria-label="Close out of stock items"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="inventory-stock-body">
            <div class="inventory-stock-toolbar">
                <label class="inventory-stock-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="sr-only">Search out of stock by SKU or product name</span><input type="search" data-stock-search placeholder="Search by SKU or product name..." autocomplete="off"></label>
                <span class="inventory-stock-count" data-stock-count role="status" aria-live="polite">{{ $outItems->count() }} items found</span>
            </div>
            <div class="inventory-stock-table-wrap">
                <table class="inventory-stock-table">
                    <thead><tr><th scope="col">SKU</th><th scope="col">Product Name</th><th scope="col">Category</th><th scope="col" class="stock-price">Unit Price</th><th scope="col" class="stock-number">In Stock</th><th scope="col" class="stock-action">Action</th></tr></thead>
                    <tbody>
                        @foreach($outItems as $item)
                            <tr data-stock-row>
                                <td class="inventory-stock-sku" data-stock-sku>{{ $item->sku }}</td>
                                <td class="inventory-stock-name" data-stock-name>{{ $item->product_name }}</td>
                                <td>{{ $item->category }}</td>
                                <td class="stock-price">&#8369;{{ number_format($item->unit_price, 2) }}</td>
                                <td class="stock-number inventory-stock-zero">{{ $item->in_stock }}</td>
                                <td class="stock-action"><button type="button" class="inventory-quick-restock" data-quick-restock data-product-id="{{ $item->id }}" data-product-name="{{ $item->product_name }}" data-product-stock="{{ $item->in_stock }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> Quick Restock<span class="sr-only"> {{ $item->product_name }}</span></button></td>
                            </tr>
                        @endforeach
                        <tr data-stock-empty @if($outItems->isNotEmpty()) hidden @endif><td colspan="6">No out of stock items found.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="inventory-stock-footer"><button type="button" onclick="closeDssModal('outOfStockModal')">Close Window</button></div>
    </div>
</div>

<div class="hidden print:block text-black bg-white w-full">
    <!-- ... (Print view remains exactly the same) ... -->
</div>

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


    // One floating menu avoids clipping inside the horizontally scrollable masterlist.
    let inventoryActionTrigger = null;

    function closeInventoryActions(restoreFocus = false) {
        const menu = document.getElementById('inventory-product-actions-menu');
        menu.hidden = true;
        const trigger = inventoryActionTrigger;
        inventoryActionTrigger = null;
        if (trigger) {
            trigger.setAttribute('aria-expanded', 'false');
            if (restoreFocus && trigger.isConnected) trigger.focus({preventScroll: true});
        }
    }

    function openInventoryActions(trigger, last = false) {
        closeInventoryActions();
        const menu = document.getElementById('inventory-product-actions-menu');
        inventoryActionTrigger = trigger;
        trigger.setAttribute('aria-expanded', 'true');
        menu.setAttribute('aria-label', 'Actions for ' + trigger.dataset.productName);
        menu.hidden = false;
        const bounds = trigger.getBoundingClientRect();
        const width = menu.offsetWidth, height = menu.offsetHeight;
        const maxLeft = Math.max(8, innerWidth - width - 8);
        const below = bounds.bottom + 6;
        const top = below + height <= innerHeight - 8 ? below : bounds.top - height - 6;
        menu.style.left = Math.min(maxLeft, Math.max(8, bounds.right - width)) + 'px';
        menu.style.top = Math.max(8, Math.min(innerHeight - height - 8, top)) + 'px';
        const actions = [...menu.querySelectorAll('[role="menuitem"]')].filter(action => !action.hidden);
        actions[last ? actions.length - 1 : 0].focus({preventScroll: true});
    }

    document.addEventListener('DOMContentLoaded', () => {
        const menu = document.getElementById('inventory-product-actions-menu');
        document.body.appendChild(menu);
        document.addEventListener('click', event => {
            const trigger = event.target.closest('[data-inventory-actions]');
            if (trigger) {
                if (trigger === inventoryActionTrigger) closeInventoryActions(true);
                else openInventoryActions(trigger);
                return;
            }
            const action = event.target.closest('[data-inventory-action]');
            if (!action || !menu.contains(action) || !inventoryActionTrigger) return;
            const source = inventoryActionTrigger;
            closeInventoryActions();
            if (action.dataset.inventoryAction === 'restock') {
                inventoryRestockReturnFocus = source;
                openRestockModal(Number(source.dataset.productId), source.dataset.productName, Number(source.dataset.productStock));
                setTimeout(() => document.getElementById('restockQuantityAdded').focus({preventScroll: true}), 30);
            } else {
                openEditProductModal(source, Number(source.dataset.productId), Number(source.dataset.reorderPoint));
                setTimeout(() => document.getElementById('editSku').focus({preventScroll: true}), 30);
            }
        });
        document.addEventListener('pointerdown', event => {
            if (inventoryActionTrigger && !menu.contains(event.target) && !inventoryActionTrigger.contains(event.target)) closeInventoryActions();
        });
        document.addEventListener('keydown', event => {
            const trigger = event.target.closest('[data-inventory-actions]');
            if (trigger && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
                event.preventDefault();
                openInventoryActions(trigger, event.key === 'ArrowUp');
                return;
            }
            if (!inventoryActionTrigger) return;
            if (event.key === 'Escape') { event.preventDefault(); closeInventoryActions(true); return; }
            if (event.key === 'Tab') { closeInventoryActions(true); return; }
            if (!menu.contains(event.target)) return;
            const items = [...menu.querySelectorAll('[role="menuitem"]')].filter(item => !item.hidden);
            const index = items.indexOf(document.activeElement);
            const next = event.key === 'ArrowDown' ? (index + 1) % items.length
                : event.key === 'ArrowUp' ? (index + items.length - 1) % items.length
                : event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : null;
            if (next !== null) { event.preventDefault(); items[next].focus(); }
        });
        window.addEventListener('resize', () => closeInventoryActions());
        document.addEventListener('scroll', event => {
            if (!menu.contains(event.target)) closeInventoryActions();
        }, true);
    });

    // Keep filters and pagination on the current page without replacing the layout.
    let currentFetchId = 0;
    let currentAbortController = null;
    let currentFetchUrl = null;
    let typingTimer;

    function cancelInventoryFetch() {
        currentFetchId++;
        currentAbortController?.abort();
        currentAbortController = null;
        currentFetchUrl = null;
        document.getElementById('inventory-table-container')?.setAttribute('aria-busy', 'false');
    }

    function performAjaxFetch(url, pushHistory = true) {
        closeInventoryActions();
        const tableContainer = document.getElementById('inventory-table-container');
        if(!tableContainer) return;
        const target = new URL(url, location.href);
        if (target.origin !== location.origin || target.pathname !== location.pathname) return;
        if (currentFetchUrl === target.href) return;
        cancelInventoryFetch();
        const fetchId = currentFetchId;
        currentAbortController = new AbortController();
        currentFetchUrl = target.href;
        tableContainer.setAttribute('aria-busy', 'true');
        const errorMessage = document.getElementById('inventory-fetch-error');
        if (errorMessage) errorMessage.hidden = true;

        fetch(target.href, { signal: currentAbortController.signal, credentials: 'same-origin', headers: {'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest'} })
            .then(response => {
                if (!response.ok || response.redirected) throw new Error('Inventory request failed.');
                return response.text();
            })
            .then(html => {
                if (fetchId !== currentFetchId) return;

                // STRICT DOM CAPTURE: Save exactly what the user is typing 
                // the millisecond before we replace the HTML table!
                let currentSearchValue = null;
                const activeElementId = document.activeElement ? document.activeElement.id : null;
                
                if (activeElementId === 'inventorySearchInput') {
                    currentSearchValue = document.getElementById('inventorySearchInput').value;
                }

                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const updated = doc.getElementById('inventory-table-container');
                if (!updated) throw new Error('Inventory results unavailable.');
                const newContent = updated.innerHTML;
                
                tableContainer.innerHTML = newContent;
                if (pushHistory && target.href !== location.href) window.history.pushState({}, '', target.href);

                const statusParam = target.searchParams.get('status');
                const selectElement = document.getElementById('statusFilter');
                
                if (selectElement) {
                    if (statusParam) {
                        selectElement.value = statusParam;
                    } else {
                        selectElement.value = 'all';
                    }
                }

                // STRICT RESTORE: Put the user's typing right back where they left off!
                if (activeElementId) {
                    const elem = document.getElementById(activeElementId);
                    if (elem && elem.tagName === 'INPUT') {
                        if (activeElementId === 'inventorySearchInput' && currentSearchValue !== null) {
                            elem.value = currentSearchValue; // This line fixes the typing bug!
                        }
                        elem.focus();
                        const len = elem.value.length;
                        elem.setSelectionRange(len, len);
                    }
                }
            })
            .catch(error => {
                if (fetchId === currentFetchId && error.name !== 'AbortError' && errorMessage) errorMessage.hidden = false;
            })
            .finally(() => {
                if (fetchId === currentFetchId) {
                    currentAbortController = null;
                    currentFetchUrl = null;
                    tableContainer.setAttribute('aria-busy', 'false');
                }
            });
    }

    function debounceAjaxFilter() {
        clearTimeout(typingTimer);
        cancelInventoryFetch();
        typingTimer = setTimeout(function() {
            typingTimer = null;
            applyAjaxFilter();
        }, 250);
    }

    function applyAjaxFilter(event = null) {
        if (event) event.preventDefault();
        clearTimeout(typingTimer);
        typingTimer = null;
        const form = document.getElementById('filterForm');
        const searchParams = new URLSearchParams(new FormData(form)).toString();
        performAjaxFetch(form.action + '?' + searchParams);
    }

    function clearInventorySearch() {
        const input = document.getElementById('inventorySearchInput');
        input.value = '';
        input.focus();
        applyAjaxFilter();
    }

    document.addEventListener("DOMContentLoaded", function() {
        const tableContainer = document.getElementById('inventory-table-container');

        if (tableContainer) {
            tableContainer.addEventListener('click', function(e) {
                const link = e.target.closest('a');
                
                if (link && link.href && (link.href.includes('page=') || link.classList.contains('clear-filter-btn'))) {
                    e.preventDefault(); 
                    if (typingTimer) { applyAjaxFilter(); return; }
                    if (document.activeElement) {
                        document.activeElement.blur();
                    }
                    performAjaxFetch(link.href);
                }
            });
        }
    });
    window.addEventListener('popstate', () => performAjaxFetch(location.href, false));

    // --- MODAL CONTROLS ---
    function openAddProductModal() {
        const addModal = document.getElementById('addProductModal');
        const addModalContent = document.getElementById('modalContent');
        addModal.classList.remove('hidden');
        setTimeout(() => { addModal.classList.remove('opacity-0'); addModalContent.classList.remove('scale-95'); }, 10);
    }
    function closeAddProductModal() {
        const addModal = document.getElementById('addProductModal');
        const addModalContent = document.getElementById('modalContent');
        addModal.classList.add('opacity-0'); addModalContent.classList.add('scale-95');
        setTimeout(() => { addModal.classList.add('hidden'); }, 300);
    }

    function openImportModal() {
        const importModal = document.getElementById('importExcelModal');
        const importModalContent = document.getElementById('importModalContent');
        importModal.classList.remove('hidden');
        setTimeout(() => { importModal.classList.remove('opacity-0'); importModalContent.classList.remove('scale-95'); }, 10);
    }
    function closeImportModal() {
        const importModal = document.getElementById('importExcelModal');
        const importModalContent = document.getElementById('importModalContent');
        importModal.classList.add('opacity-0'); importModalContent.classList.add('scale-95');
        setTimeout(() => { importModal.classList.add('hidden'); }, 300);
    }

    function openEditProductModal(buttonElement, productId, reorderPoint) {
        const editModal = document.getElementById('editProductModal');
        const editModalContent = document.getElementById('editModalContent');
        const row = buttonElement.closest('tr');
        const sku = row.cells[0].innerText.trim();
        const name = row.cells[1].innerText.trim();
        const categoryText = row.cells[2].innerText.trim().toLowerCase();
        let price = row.cells[3].innerText.trim().replace('₱', '').replace(/,/g, '');
        const stock = row.cells[4].innerText.trim();

        document.getElementById('editProductId').value = productId;
        document.getElementById('deleteProductId').value = productId;
        document.getElementById('deleteProductForm').dataset.productName = buttonElement.dataset.productName || name;
        document.getElementById('editSku').value = sku;
        document.getElementById('editName').value = name;
        document.getElementById('editPrice').value = price;
        document.getElementById('editStock').value = stock;
        document.getElementById('editRop').value = reorderPoint;

        const catSelect = document.getElementById('editCategorySelect');
        for (let i = 0; i < catSelect.options.length; i++) {
            if (catSelect.options[i].text.toLowerCase() === categoryText) { catSelect.selectedIndex = i; break; }
        }

        editModal.classList.remove('hidden');
        setTimeout(() => { editModal.classList.remove('opacity-0'); editModalContent.classList.remove('scale-95'); }, 10);
    }

    function closeEditProductModal() {
        const editModal = document.getElementById('editProductModal');
        const editModalContent = document.getElementById('editModalContent');
        editModal.classList.add('opacity-0'); editModalContent.classList.add('scale-95');
        setTimeout(() => { editModal.classList.add('hidden'); }, 300);
    }

    let inventoryChildOpener = null;
    let inventoryChildBodyOverflow = null;
    let categorySelectId = null;

    function showInventoryChildModal(parentId, modalId) {
        inventoryChildBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.getElementById(parentId).classList.add('hidden');
        const modal = document.getElementById(modalId);
        modal.classList.remove('hidden');
        modal.querySelector('input, button').focus({ preventScroll: true });
    }

    function hideInventoryChildModal(parentId, modalId, focusTarget = inventoryChildOpener) {
        const modal = document.getElementById(modalId);
        if (modal.classList.contains('hidden')) return;
        modal.classList.add('hidden');
        document.getElementById(parentId).classList.remove('hidden');
        document.body.style.overflow = inventoryChildBodyOverflow ?? '';
        inventoryChildBodyOverflow = null;
        focusTarget?.focus({ preventScroll: true });
        inventoryChildOpener = null;
    }

    function addNewCategory(selectElementId) {
        inventoryChildOpener = document.activeElement;
        categorySelectId = selectElementId;
        document.getElementById('addCategoryForm').reset();
        showInventoryChildModal('addProductModal', 'addCategoryModal');
        document.getElementById('newCategoryName').focus({ preventScroll: true });
    }

    function closeAddCategoryModal() {
        hideInventoryChildModal('addProductModal', 'addCategoryModal');
    }

    document.getElementById('addCategoryForm').addEventListener('submit', event => {
        event.preventDefault();
        const input = document.getElementById('newCategoryName');
        const cleanName = input.value.trim();
        if (!cleanName) {
            input.value = '';
            input.reportValidity();
            return;
        }
        const select = document.getElementById(categorySelectId);
        const option = document.createElement('option');
        option.value = cleanName.toLowerCase().replace(/[^a-z0-9]/g, '_');
        option.textContent = cleanName;
        select.add(option);
        select.value = option.value;
        hideInventoryChildModal('addProductModal', 'addCategoryModal', select);
    });

    function openDeleteProductModal(button) {
        inventoryChildOpener = button;
        document.getElementById('deleteProductName').textContent = document.getElementById('deleteProductForm').dataset.productName;
        showInventoryChildModal('editProductModal', 'deleteProductModal');
    }

    function closeDeleteProductModal() {
        hideInventoryChildModal('editProductModal', 'deleteProductModal');
    }

    function confirmDeleteProduct() {
        const button = document.getElementById('confirmDeleteProduct');
        if (button.disabled) return;
        button.disabled = true;
        document.getElementById('deleteProductForm').requestSubmit();
    }

    ['addCategoryModal', 'deleteProductModal'].forEach(id => {
        const modal = document.getElementById(id);
        const close = id === 'addCategoryModal' ? closeAddCategoryModal : closeDeleteProductModal;
        modal.addEventListener('click', event => { if (event.target === modal) close(); });
        modal.addEventListener('keydown', event => {
            if (event.key === 'Escape') { event.preventDefault(); close(); return; }
            if (event.key !== 'Tab') return;
            const focusable = [...modal.querySelectorAll('button, input')].filter(element => !element.disabled);
            const first = focusable[0], last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        });
    });


    // Stock drill-down controls reuse the existing validated Receive Shipment form.
    let inventoryStockOpener = null;
    let inventoryRestockReturnFocus = null;

    function filterInventoryStock(modal) {
        const query = modal.querySelector('[data-stock-search]').value.trim().toLocaleLowerCase();
        let matches = 0;
        modal.querySelectorAll('[data-stock-row]').forEach(row => {
            const text = row.querySelector('[data-stock-sku]').textContent + ' ' + row.querySelector('[data-stock-name]').textContent;
            row.hidden = !text.toLocaleLowerCase().includes(query);
            if (!row.hidden) matches++;
        });
        modal.querySelector('[data-stock-count]').textContent = matches + (matches === 1 ? ' item found' : ' items found');
        const empty = modal.querySelector('[data-stock-empty]');
        empty.hidden = matches !== 0;
        empty.firstElementChild.textContent = query ? 'No products match your search.' : 'No items in this stock list.';
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.inventory-stock-modal').forEach(modal => {
            modal.querySelector('[data-stock-search]').addEventListener('input', () => filterInventoryStock(modal));
            modal.querySelectorAll('[data-quick-restock]').forEach(button => {
                button.addEventListener('click', () => {
                    inventoryRestockReturnFocus = inventoryStockOpener;
                    closeDssModal(modal.id, false);
                    modal.classList.add('hidden');
                    openRestockModal(Number(button.dataset.productId), button.dataset.productName, Number(button.dataset.productStock));
                    setTimeout(() => document.getElementById('restockQuantityAdded').focus({preventScroll: true}), 30);
                });
            });
            modal.addEventListener('click', event => {
                if (event.target === modal) closeDssModal(modal.id);
            });
            modal.addEventListener('keydown', event => {
                if (event.key === 'Escape') { event.preventDefault(); closeDssModal(modal.id); return; }
                if (event.key !== 'Tab') return;
                const focusable = [...modal.querySelectorAll('button, input')].filter(element => !element.disabled && element.getClientRects().length);
                const first = focusable[0], last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            });
        });
    });

    function openRestockModal(id, name, currentStock) {
        const restockModal = document.getElementById('restockShipmentModal');
        const restockBox = document.getElementById('restockModalBoxContent');
        document.getElementById('restockProductId').value = id;
        document.getElementById('restockProductName').textContent = name;
        document.getElementById('restockCurrentStock').textContent = currentStock;
        const maximumQuantity = Math.max(0, 1000000 - Number(currentStock));
        const quantityInput = document.getElementById('restockQuantityAdded');
        const quantityHelp = document.getElementById('restockQuantityHelp');
        const submitButton = document.getElementById('restockSubmitButton');
        quantityInput.max = maximumQuantity;
        quantityInput.value = '';
        quantityInput.setCustomValidity('');
        const productIsFull = maximumQuantity === 0;
        quantityInput.disabled = productIsFull;
        submitButton.disabled = productIsFull;
        quantityHelp.className = productIsFull
            ? 'text-xs text-red-600 font-medium mt-1'
            : 'text-xs text-gray-500 mt-1';
        quantityHelp.innerHTML = productIsFull
            ? 'This product already has the maximum stock of 1,000,000 items. You cannot add more.'
            : `You can add up to <span id="restockMaximumQuantity" class="font-semibold">${maximumQuantity.toLocaleString()}</span> more items.`;

        quantityInput.oninput = () => {
            const quantity = Number(quantityInput.value);
            if (quantityInput.value && quantity < 1) {
                quantityInput.setCustomValidity('Please enter at least 1 item.');
            } else if (quantity > maximumQuantity) {
                quantityInput.setCustomValidity(`You can only add up to ${maximumQuantity.toLocaleString()} more items to this product.`);
            } else {
                quantityInput.setCustomValidity('');
            }
        };

        restockModal.classList.remove('hidden');
        setTimeout(() => { 
            restockModal.classList.remove('opacity-0'); 
            restockBox.classList.remove('scale-95'); 
        }, 10);
    }
    function closeRestockModal() {
        const restockModal = document.getElementById('restockShipmentModal');
        const restockBox = document.getElementById('restockModalBoxContent');
        restockModal.classList.add('opacity-0'); 
        restockBox.classList.add('scale-95');
        setTimeout(() => {
            restockModal.classList.add('hidden');
            if (inventoryRestockReturnFocus) { inventoryRestockReturnFocus.focus({preventScroll: true}); inventoryRestockReturnFocus = null; }
        }, 300);
    }

    // THE FUNCTION THAT CONTROLS ALL DSS MODALS (Including Promo)
    function openDssModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal.classList.contains('inventory-stock-modal')) {
            inventoryStockOpener = document.activeElement;
            filterInventoryStock(modal);
            setTimeout(() => modal.querySelector('[data-stock-search]').focus({preventScroll: true}), 30);
        }
        const content = document.getElementById(modalId + 'Content');
        modal.classList.remove('hidden');
        setTimeout(() => { 
            modal.classList.remove('opacity-0'); 
            content.classList.remove('scale-95'); 
        }, 10);
    }
    function closeDssModal(modalId, restoreFocus = true) {
        const modal = document.getElementById(modalId);
        const content = document.getElementById(modalId + 'Content');
        modal.classList.add('opacity-0'); 
        content.classList.add('scale-95');
        setTimeout(() => { 
            modal.classList.add('hidden');
            if (restoreFocus && modal.classList.contains('inventory-stock-modal') && inventoryStockOpener) inventoryStockOpener.focus({preventScroll: true});
        }, 300);
    }

    // --- FIXED CHART LOGIC ---
    document.addEventListener("DOMContentLoaded", function() {
        const ctx = document.getElementById('stockHealthChart').getContext('2d');
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Available', 'Limited Stock', 'Out of Stock'],
                datasets: [{
                    data: [
                        {{ \App\Models\Product::whereColumn('in_stock', '>', 'reorder_point')->count() }},
                        {{ \App\Models\Product::where('in_stock', '>', 0)->whereColumn('in_stock', '<=', 'reorder_point')->count() }},
                        {{ \App\Models\Product::where('in_stock', '<=', 0)->count() }}
                    ],
                    backgroundColor: ['#10B981', '#F59E0B', '#EF4444'],
                    borderWidth: 0, hoverOffset: 4
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false, cutout: '68%',
                animation: { duration: 1500, easing: 'easeOutBounce' },
                plugins: { legend: { display: false }, tooltip: { backgroundColor: '#012C55', padding: 10, cornerRadius: 8, callbacks: { label: function(context) { return ' ' + context.label + ': ' + context.raw + ' items'; } } } }
            }
        });
    });
</script>
@endsection
