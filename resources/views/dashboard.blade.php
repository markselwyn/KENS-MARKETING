@extends('layouts.app')

@section('title', 'Dashboard - Ken\'s Marketing')
@section('header_title', 'Dashboard Overview')

@section('content')
@php
    $categoryTotal = (float) $categoryVelocity->sum('total_sales');
    $categoryDisplay = match (true) {
        abs($categoryTotal) >= 1_000_000_000 => number_format($categoryTotal / 1_000_000_000, 1).'B',
        abs($categoryTotal) >= 1_000_000 => number_format($categoryTotal / 1_000_000, 1).'M',
        abs($categoryTotal) >= 1_000 => number_format($categoryTotal / 1_000, 1).'K',
        default => number_format($categoryTotal, 2),
    };
    $categoryColors = ['#0866ff', '#00a56b', '#ffa31a', '#9561ed'];
    $categoryChartData = $categoryVelocity->map(fn ($category) => [
        'label' => $category->category ?: 'Uncategorized',
        'value' => (float) $category->total_sales,
    ])->values();
    $dashboardPeriods = [
        '7days' => ['labels' => $labels7, 'sales' => $data7, 'estimatedGrossProfit' => $estimatedData7, 'total' => $total7],
        '30days' => ['labels' => $labels30, 'sales' => $data30, 'estimatedGrossProfit' => $estimatedData30, 'total' => $total30],
        'year' => ['labels' => $labelsYear, 'sales' => $dataYear, 'estimatedGrossProfit' => $estimatedDataYear, 'total' => $totalYear],
    ];
@endphp
<div class="dashboard-overview">
    <div class="dashboard-print-heading">
        <strong>Ken's Marketing</strong>
        <p>Executive Dashboard Snapshot &middot; {{ now()->format('M j, Y') }}</p>
    </div>

    <div class="dashboard-heading">
        <div>
            <h1>Dashboard Overview</h1>
            <p>Monitor your sales, inventory, and business performance.</p>
        </div>
        <div class="dashboard-header-tools">
            <div id="dashboard-live-clock" class="dashboard-live-clock" role="timer" aria-label="Time in Asia/Manila" aria-live="off">
                <i class="fa-regular fa-clock" aria-hidden="true"></i>
                <time>{{ now('Asia/Manila')->format('h:i:s A') }}</time>
            </div>
        <div class="dashboard-calendar-wrap">
            <button type="button" id="dashboard-calendar" class="dashboard-scope dashboard-calendar-trigger" data-date="{{ now()->toDateString() }}" aria-label="Calendar for reference" aria-haspopup="dialog" aria-expanded="false" aria-controls="dashboard-calendar-panel" title="Calendar for reference. Dashboard totals remain all time.">
                <span class="dashboard-calendar-icon" aria-hidden="true"><i class="fa-regular fa-calendar"></i></span>
                <span class="dashboard-calendar-caption"><span id="dashboard-calendar-date">{{ now()->format('M j, Y') }}</span></span>
                <i class="fa-solid fa-chevron-down dashboard-calendar-chevron" aria-hidden="true"></i>
            </button>
            <div id="dashboard-calendar-panel" class="dashboard-calendar-panel" role="dialog" aria-label="Choose a reference date" hidden>
                <div class="dashboard-calendar-toolbar">
                    <span id="dashboard-calendar-month" aria-live="polite"></span>
                    <div>
                        <button type="button" id="dashboard-calendar-previous" aria-label="Previous month"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
                        <button type="button" id="dashboard-calendar-next" aria-label="Next month"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
                    </div>
                </div>
                <div class="dashboard-calendar-weekdays" aria-hidden="true"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div>
                <div id="dashboard-calendar-days" class="dashboard-calendar-days" role="group" aria-label="Dates"></div>
            </div>
        </div>
        </div>
    </div>

    <div class="dashboard-kpis">
        <article class="dashboard-card dashboard-kpi">
            <h2>Recorded Revenue</h2>
            <p class="dashboard-kpi-value" data-kpi="revenue">&#8369;{{ number_format($grossRevenue, 2) }}</p>
            <span class="sr-only">All-time recorded sales</span>
        </article>
        <article class="dashboard-card dashboard-kpi">
            <h2 title="Estimate: recorded revenue × 30/130, assuming a regular-price sale. Discounts may make the estimate too high.">Estimated Gross Profit</h2>
            <p class="dashboard-kpi-value" data-kpi="profit">
                @if ($estimatedGrossProfit === null)
                    Unavailable
                @else
                    &#8369;{{ $estimatedGrossProfit }}
                @endif
            </p>
            <span class="sr-only">Assumption-based estimate using recorded revenue multiplied by 30 divided by 130. Discounted sales may make the estimate too high. This is not actual net profit.</span>
        </article>
        <article class="dashboard-card dashboard-kpi">
            <h2>Total Orders</h2>
            <p class="dashboard-kpi-value" data-kpi="orders">{{ number_format($totalOrders) }}</p>
            <span class="sr-only">All-time recorded transactions</span>
        </article>
        <article class="dashboard-card dashboard-kpi">
            <h2>Items to Restock</h2>
            <p class="dashboard-kpi-value" data-kpi="restock" title="{{ $priorityRestock }}">{{ number_format($lowStockCount) }}</p>
            <p id="restock-priority" class="sr-only" title="{{ $priorityRestock }}">{{ $priorityRestock }}</p>
            <a class="dashboard-restock-link" href="{{ route('inventory.index', ['status' => 'limited_stock']) }}">Review &amp; Restock</a>
        </article>
    </div>

    <div class="dashboard-row dashboard-row-charts">
        <section class="dashboard-card dashboard-trend" aria-labelledby="trend-heading">
            <div class="dashboard-card-heading">
                <div>
                    <h2 id="trend-heading">Sales &amp; Estimated Gross Profit Trend</h2>
                    <p>Estimated gross profit assumes regular-price sales at 30% markup; discounts may make it high.</p>
                </div>
                <label class="dashboard-period">
                    <span class="sr-only">Sales and estimated gross profit period</span>
                    <select id="timeframe-selector" onchange="updateChartData()">
                        <option value="7days" selected>This Week</option>
                        <option value="30days">Last 30 Days</option>
                        <option value="year">This Year</option>
                    </select>
                </label>
            </div>
            <div class="dashboard-chart-legend"><span><i class="dashboard-dot dashboard-dot-sales"></i> Sales</span><span><i class="dashboard-dot dashboard-dot-profit"></i> Estimated Gross Profit</span></div>
            <div class="dashboard-chart"><canvas id="revenueChart" role="img" aria-label="Recorded sales and assumption-based estimated gross profit trend"></canvas></div>
            <p class="dashboard-chart-status" hidden>Charts could not load. Summary values remain available.</p>
            <p class="dashboard-chart-footnote">Sales in selected period: <span id="revenue-total">&#8369;{{ number_format($total7, 2) }}</span></p>
        </section>

        <section class="dashboard-card dashboard-peak" aria-labelledby="peak-heading">
            <div class="dashboard-card-heading">
                <div>
                    <h2 id="peak-heading">Peak Hour Tracker</h2>
                    <p id="peak-description">Today's sales revenue by time bucket (PHP).</p>
                </div>
                <div class="dashboard-segmented" role="group" aria-label="Peak tracker period">
                    <button type="button" id="dashboard-daily-peak" aria-pressed="true" onclick="showDashboardPeak('daily')">Daily</button>
                    <button type="button" id="dashboard-weekly-peak" aria-pressed="false" onclick="showDashboardPeak('weekly')">Weekly</button>
                </div>
            </div>
            <div class="dashboard-chart"><canvas id="dashboardPeakChart" role="img" aria-label="Sales revenue by time bucket"></canvas></div>
            <p class="dashboard-chart-status" hidden>Charts could not load. Summary values remain available.</p>
            <p class="dashboard-chart-footnote">Daily: existing sales time buckets. Weekly: Monday&ndash;Sunday.</p>
        </section>
    </div>

    <div class="dashboard-row dashboard-row-details">
        <section class="dashboard-card dashboard-category" aria-labelledby="category-heading">
            <div class="dashboard-card-heading">
                <div><h2 id="category-heading">Sales by Category</h2><p>Analyze category performance by selected period.</p></div>
                <label class="dashboard-period dashboard-category-period">
                    <span class="sr-only">Category sales period</span>
                    <select id="category-period-selector">
                        <option value="today">Today</option>
                        <option value="week">This Week</option>
                        <option value="month">This Month</option>
                        <option value="30days">Last 30 Days</option>
                        <option value="all" selected>All Time</option>
                    </select>
                </label>
            </div>
            <div class="dashboard-category-tabs" role="group" aria-label="Category sales metric">
                <button type="button" data-category-metric="revenue" aria-pressed="true">Revenue</button>
                <button type="button" data-category-metric="units" aria-pressed="false">Units Sold</button>
            </div>
            <div class="dashboard-category-content" id="dashboard-category-content" @if($categoryTotal <= 0) hidden @endif>
                <div class="dashboard-doughnut">
                    <canvas id="dashboardCategoryChart" role="img" aria-label="Revenue share of the displayed categories"></canvas>
                    <div class="dashboard-doughnut-label"><strong id="dashboard-category-total" data-category-total="{{ number_format($categoryTotal, 2, '.', '') }}" title="PHP {{ number_format($categoryTotal, 2) }}" aria-label="Shown category sales: PHP {{ number_format($categoryTotal, 2) }}">&#8369;{{ $categoryDisplay }}</strong><span id="dashboard-category-total-label">Shown revenue</span></div>
                </div>
                <div class="dashboard-category-legend" id="dashboard-category-legend">
                    @foreach($categoryVelocity as $index => $cat)
                        @php $share = $categoryTotal > 0 ? ($cat->total_sales / $categoryTotal) * 100 : 0; @endphp
                        <div class="dashboard-category-item" title="{{ $cat->category ?: 'Uncategorized' }}: PHP {{ number_format($cat->total_sales, 2) }}">
                            <div class="dashboard-category-item-heading">
                                <span class="dashboard-dot" style="background-color: {{ $categoryColors[$index % 4] }}"></span>
                                <span class="dashboard-category-name" data-category-name title="{{ $cat->category ?: 'Uncategorized' }}">{{ $cat->category ?: 'Uncategorized' }}</span>
                                <strong class="sr-only">&#8369;{{ number_format($cat->total_sales, 2) }}</strong>
                                <span class="dashboard-category-share">{{ number_format($share, 1) }}%</span>
                            </div>
                            <div class="dashboard-category-bar"><span style="width: {{ $share }}%; background-color: {{ $categoryColors[$index % 4] }}"></span></div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="dashboard-empty" id="dashboard-category-empty" @if($categoryTotal > 0) hidden @endif><i class="fa-solid fa-chart-pie" aria-hidden="true"></i><p>No category sales to display yet.</p><span>Record transactions in the Sales Module to populate this chart.</span></div>
            <p id="dashboard-category-summary" class="sr-only" role="status" aria-live="polite"></p>
            <p class="dashboard-chart-footnote">Top four categories by selected metric. Percentages show shares within the displayed categories.</p>
            <p class="dashboard-chart-status" id="dashboard-category-chart-status" hidden>Charts could not load. Category totals remain available.</p>
        </section>

        <section class="dashboard-card dashboard-transactions" aria-labelledby="transactions-heading">
            <div class="dashboard-card-heading">
                <div><h2 id="transactions-heading">Recent Transactions</h2><p>The latest recorded sales.</p></div>
                <a href="{{ route('sales.index') }}" class="dashboard-view-all">View All <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
            </div>
            <div class="dashboard-table-scroll" aria-label="Recent transactions table">
                <table class="dashboard-table">
                    <thead><tr><th scope="col">Receipt No.</th><th scope="col">Purchased Items</th><th scope="col">Date</th><th scope="col">Amount</th></tr></thead>
                    <tbody>
                        @forelse($recentTransactions as $transaction)
                            <tr>
                                <td><a href="{{ route('sales.index', ['search' => $transaction->receipt_reference]) }}">#{{ $transaction->receipt_reference }}</a></td>
                                <td><span class="dashboard-item-name" title="{{ $transaction->quantity_sold ?? 1 }}x {{ $transaction->import_product_name ?: ($transaction->product?->product_name ?? 'Unknown Item') }}">{{ $transaction->quantity_sold ?? 1 }}x {{ $transaction->import_product_name ?: ($transaction->product?->product_name ?? 'Unknown Item') }}</span><small class="sr-only">{{ $transaction->customer_name ?? 'Walk-in Customer' }}</small></td>
                                <td><time datetime="{{ $transaction->created_at->toIso8601String() }}" title="{{ $transaction->created_at->diffForHumans() }}">{{ $transaction->created_at->format('M j, Y') }}</time></td>
                                <td class="dashboard-amount">&#8369;{{ number_format($transaction->total_amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="dashboard-empty-row">No recent transactions found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const dashboardPeriods = {{ \Illuminate\Support\Js::from($dashboardPeriods) }};
    const dashboardCategoryPeriods = {{ \Illuminate\Support\Js::from($dashboardCategoryPeriods) }};
    const dashboardCategoryColors = {{ \Illuminate\Support\Js::from($categoryColors) }};
    const dashboardPeakDaily = {{ \Illuminate\Support\Js::from($dashboardPeakDaily) }};
    const dashboardPeakWeekly = {{ \Illuminate\Support\Js::from($dashboardPeakWeekly) }};
    const dashboardMoney = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    const dashboardReducedMotion = document.body.classList.contains('reduce-motion');
    let myChart;
    let dashboardPeakChart;

    function dashboardAxisMoney(value) {
        const amount = Number(value);
        return '\u20b1' + (Math.abs(amount) >= 1000000 ? (amount / 1000000).toLocaleString('en-PH', { maximumFractionDigits: 1 }) + 'M' :
            Math.abs(amount) >= 1000 ? (amount / 1000).toLocaleString('en-PH', { maximumFractionDigits: 1 }) + 'K' : amount.toLocaleString('en-PH'));
    }

    function dashboardChartOptions() {
        const dark = document.documentElement.classList.contains('dark');
        return {
            responsive: true,
            maintainAspectRatio: false,
            animation: dashboardReducedMotion ? false : { duration: 450 },
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#012c55',
                    padding: 11,
                    callbacks: { label: context => context.raw === null
                        ? context.dataset.label + ': unavailable'
                        : context.dataset.label + ': ' + dashboardMoney.format(Number(context.raw)) },
                },
            },
            scales: {
                x: { grid: { color: dark ? '#26354b' : '#eaf0fa' }, border: { display: false }, ticks: { color: dark ? '#b2c5e0' : '#3b5383', font: { size: 13 }, maxRotation: 0 } },
                y: { beginAtZero: true, grid: { color: dark ? '#26354b' : '#eaf0fa' }, border: { display: false }, ticks: { color: dark ? '#b2c5e0' : '#3b5383', font: { size: 13 }, callback: dashboardAxisMoney, maxTicksLimit: 6 } },
            },
        };
    }

    function updateChartData() {
        const period = dashboardPeriods[document.getElementById('timeframe-selector').value];
        if (!period) return;
        document.getElementById('revenue-total').textContent = dashboardMoney.format(Number(period.total));
        if (!myChart) return;
        const sales = period.sales.map(Number);
        myChart.data.labels = period.labels;
        myChart.data.datasets[0].data = sales;
        myChart.data.datasets[1].data = period.estimatedGrossProfit.map(value => value === null ? null : Number(value));
        myChart.update();
    }

    function showDashboardPeak(period) {
        const daily = period === 'daily';
        document.getElementById('dashboard-daily-peak').setAttribute('aria-pressed', String(daily));
        document.getElementById('dashboard-weekly-peak').setAttribute('aria-pressed', String(!daily));
        document.getElementById('peak-description').textContent = daily
            ? "Today's sales revenue by time bucket (PHP)." : "This week's sales revenue by day (PHP).";
        document.getElementById('dashboardPeakChart').setAttribute('aria-label', daily ? 'Sales revenue by time bucket' : 'Sales revenue by weekday');
        if (!dashboardPeakChart) return;
        const values = (daily ? dashboardPeakDaily : dashboardPeakWeekly).map(Number);
        const maximum = Math.max(0, ...values);
        dashboardPeakChart.data.labels = daily ? ['8 AM', '10 AM', '12 PM', '2 PM', '4 PM', '6 PM'] : ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        dashboardPeakChart.data.datasets[0].data = values;
        dashboardPeakChart.data.datasets[0].backgroundColor = values.map(value => value > 0 && value === maximum ? '#1940e9' : '#3199ff');
        dashboardPeakChart.update();
    }


    let dashboardCategoryChart;
    let dashboardCategoryMetric = 'revenue';

    function dashboardCategoryChartOptions() {
        const dark = document.documentElement.classList.contains('dark');
        return {
            responsive: true, maintainAspectRatio: false, cutout: '68%',
            animation: dashboardReducedMotion || matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 350 },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: dark ? '#1b2534' : '#012c55', titleColor: '#fff', bodyColor: '#fff',
                    callbacks: { label: context => context.label + ': ' + (dashboardCategoryMetric === 'revenue'
                        ? dashboardMoney.format(Number(context.raw)) : Number(context.raw).toLocaleString('en-PH') + ' units') },
                },
            },
        };
    }

    function updateDashboardCategory() {
        const selector = document.getElementById('category-period-selector');
        const metric = dashboardCategoryMetric;
        const categories = [...(dashboardCategoryPeriods[selector.value] || [])]
            .filter(category => Number.isFinite(Number(category[metric])) && Number(category[metric]) > 0)
            .sort((a, b) => Number(b[metric]) - Number(a[metric]) || a.label.localeCompare(b.label))
            .slice(0, 4);
        const total = categories.reduce((sum, category) => sum + Number(category[metric]), 0);
        const content = document.getElementById('dashboard-category-content');
        const empty = document.getElementById('dashboard-category-empty');
        const legend = document.getElementById('dashboard-category-legend');
        const amount = document.getElementById('dashboard-category-total');
        const caption = metric === 'revenue' ? 'Shown revenue' : 'Units sold';
        const fullAmount = metric === 'revenue' ? dashboardMoney.format(total) : total.toLocaleString('en-PH') + ' units';
        content.hidden = total <= 0;
        empty.hidden = total > 0;
        empty.querySelector('p').textContent = metric === 'revenue' ? 'No category sales to display yet.' : 'No units sold in this period.';
        empty.querySelector('span').textContent = 'Choose another period or record sales to populate this chart.';
        document.querySelectorAll('[data-category-metric]').forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.categoryMetric === metric));
        });
        amount.dataset.categoryTotal = total.toFixed(metric === 'revenue' ? 2 : 0);
        amount.title = fullAmount;
        amount.setAttribute('aria-label', caption + ': ' + fullAmount);
        const compact = Math.abs(total) >= 1e9 ? [total / 1e9, 'B'] : Math.abs(total) >= 1e6 ? [total / 1e6, 'M']
            : Math.abs(total) >= 1e3 ? [total / 1e3, 'K'] : [total, ''];
        amount.textContent = (metric === 'revenue' ? '\u20b1' : '') + compact[0].toLocaleString('en-PH', {
            minimumFractionDigits: compact[1] ? 1 : metric === 'revenue' ? 2 : 0,
            maximumFractionDigits: compact[1] ? 1 : metric === 'revenue' ? 2 : 0,
        }) + compact[1];
        document.getElementById('dashboard-category-total-label').textContent = caption;
        document.getElementById('dashboardCategoryChart').setAttribute('aria-label', caption + ' share of the displayed categories');
        document.getElementById('dashboard-category-summary').textContent = selector.selectedOptions[0].textContent + ': ' + fullAmount + ' across ' + categories.length + ' displayed categories.';
        legend.replaceChildren();
        categories.forEach((category, index) => {
            const value = Number(category[metric]);
            const share = total > 0 ? value / total * 100 : 0;
            const color = dashboardCategoryColors[index % dashboardCategoryColors.length];
            const full = metric === 'revenue' ? dashboardMoney.format(value) : value.toLocaleString('en-PH') + ' units';
            const row = document.createElement('div');
            row.className = 'dashboard-category-item';
            row.title = category.label + ': ' + full;
            const heading = document.createElement('div');
            heading.className = 'dashboard-category-item-heading';
            const dot = document.createElement('span');
            dot.className = 'dashboard-dot';
            dot.style.backgroundColor = color;
            const name = document.createElement('span');
            name.className = 'dashboard-category-name';
            name.dataset.categoryName = '';
            name.textContent = category.label;
            name.title = category.label;
            const exact = document.createElement('strong');
            exact.className = 'sr-only';
            exact.textContent = full;
            const percent = document.createElement('span');
            percent.className = 'dashboard-category-share';
            percent.textContent = share.toFixed(1) + '%';
            heading.append(dot, name, exact, percent);
            const bar = document.createElement('div');
            bar.className = 'dashboard-category-bar';
            const fill = document.createElement('span');
            fill.style.width = Math.min(100, Math.max(0, share)) + '%';
            fill.style.backgroundColor = color;
            bar.appendChild(fill);
            row.append(heading, bar);
            legend.appendChild(row);
        });
        const status = document.getElementById('dashboard-category-chart-status');
        if (total <= 0) {
            if (dashboardCategoryChart) { dashboardCategoryChart.destroy(); dashboardCategoryChart = undefined; }
            status.hidden = true;
            return;
        }
        if (typeof Chart === 'undefined') { status.hidden = false; return; }
        try {
            if (dashboardCategoryChart) {
                dashboardCategoryChart.data.labels = categories.map(category => category.label);
                dashboardCategoryChart.data.datasets[0].data = categories.map(category => Number(category[metric]));
                dashboardCategoryChart.options = dashboardCategoryChartOptions();
                dashboardCategoryChart.update();
            } else {
                dashboardCategoryChart = new Chart(document.getElementById('dashboardCategoryChart'), {
                    type: 'doughnut',
                    data: { labels: categories.map(category => category.label), datasets: [{
                        data: categories.map(category => Number(category[metric])), backgroundColor: dashboardCategoryColors, borderWidth: 0, hoverOffset: 3,
                    }] },
                    options: dashboardCategoryChartOptions(),
                });
            }
            status.hidden = true;
        } catch (error) {
            const existing = Chart.getChart(document.getElementById('dashboardCategoryChart'));
            if (existing) existing.destroy();
            dashboardCategoryChart = undefined;
            status.hidden = false;
        }
    }

    function initializeDashboardCategories() {
        document.getElementById('category-period-selector').addEventListener('change', updateDashboardCategory);
        document.querySelectorAll('[data-category-metric]').forEach(button => button.addEventListener('click', () => {
            dashboardCategoryMetric = button.dataset.categoryMetric;
            updateDashboardCategory();
        }));
        updateDashboardCategory();
        new MutationObserver(() => {
            if (!dashboardCategoryChart) return;
            dashboardCategoryChart.options = dashboardCategoryChartOptions();
            dashboardCategoryChart.update('none');
        }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initializeDashboardCategories();
        if (typeof Chart === 'undefined') {
            document.querySelectorAll('.dashboard-chart-status').forEach(element => { element.hidden = false; });
            return;
        }
        Chart.defaults.font.family = 'Inter, ui-sans-serif, system-ui, sans-serif';
        const context = document.getElementById('revenueChart').getContext('2d');
        const salesFill = context.createLinearGradient(0, 0, 0, 330);
        salesFill.addColorStop(0, 'rgba(8,102,255,.34)');
        salesFill.addColorStop(1, 'rgba(8,102,255,.025)');
        const profitFill = context.createLinearGradient(0, 0, 0, 330);
        profitFill.addColorStop(0, 'rgba(0,165,107,.28)');
        profitFill.addColorStop(1, 'rgba(0,165,107,.025)');
        myChart = new Chart(context, {
            type: 'line',
            data: { labels: [], datasets: [
                { label: 'Sales', data: [], borderColor: '#0866ff', backgroundColor: salesFill, fill: true, tension: .32, borderWidth: 2.5, pointRadius: 3.5, pointBorderColor: '#fff', pointBorderWidth: 1.5 },
                { label: 'Estimated Gross Profit', data: [], borderColor: '#00a56b', backgroundColor: profitFill, fill: true, tension: .32, borderWidth: 2.5, pointRadius: 3.5, pointBorderColor: '#fff', pointBorderWidth: 1.5 },
            ] },
            options: dashboardChartOptions(),
        });
        updateChartData();
        dashboardPeakChart = new Chart(document.getElementById('dashboardPeakChart'), {
            type: 'bar',
            data: { labels: [], datasets: [{ label: 'Sales revenue', data: [], borderRadius: 4, maxBarThickness: 36 }] },
            options: dashboardChartOptions(),
        });
        showDashboardPeak('daily');
    });
</script>
<script id="dashboard-calendar-script">

(() => {
    const trigger = document.getElementById('dashboard-calendar');
    const wrapper = trigger.closest('.dashboard-calendar-wrap');
    const panel = document.getElementById('dashboard-calendar-panel');
    const days = document.getElementById('dashboard-calendar-days');
    const monthLabel = document.getElementById('dashboard-calendar-month');
    const caption = document.getElementById('dashboard-calendar-date');
    const iso = date => [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
    const parse = value => {
        const [year, month, day] = value.split('-').map(Number);
        return new Date(year, month - 1, day, 12);
    };
    const today = new Date();
    let selected = parse(trigger.dataset.date);
    let visible = new Date(selected.getFullYear(), selected.getMonth(), 1, 12);
    const monthFormat = new Intl.DateTimeFormat('en-PH', {month: 'long', year: 'numeric'});
    const dateFormat = new Intl.DateTimeFormat('en-PH', {month: 'short', day: 'numeric', year: 'numeric'});
    const fullFormat = new Intl.DateTimeFormat('en-PH', {weekday: 'long', month: 'long', day: 'numeric', year: 'numeric'});
    function close(restoreFocus = true) {
        panel.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus) trigger.focus();
    }
    function choose(date) {
        selected = date;
        trigger.dataset.date = iso(date);
        caption.textContent = dateFormat.format(date);
        visible = new Date(date.getFullYear(), date.getMonth(), 1, 12);
        render();
        days.querySelector('[aria-pressed="true"]').focus();
    }
    function render() {
        monthLabel.textContent = monthFormat.format(visible);
        days.replaceChildren();
        const first = new Date(visible.getFullYear(), visible.getMonth(), 1 - visible.getDay(), 12);
        const focusDate = selected.getMonth() === visible.getMonth() && selected.getFullYear() === visible.getFullYear() ? iso(selected) : iso(visible);
        for (let index = 0; index < 42; index++) {
            const date = new Date(first.getFullYear(), first.getMonth(), first.getDate() + index, 12);
            const value = iso(date);
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = String(date.getDate());
            button.dataset.date = value;
            button.tabIndex = value === focusDate ? 0 : -1;
            button.setAttribute('aria-label', fullFormat.format(date));
            button.setAttribute('aria-pressed', String(value === iso(selected)));
            if (date.getMonth() !== visible.getMonth()) button.classList.add('is-outside');
            if (value === iso(today)) button.setAttribute('aria-current', 'date');
            button.addEventListener('click', () => choose(date));
            days.appendChild(button);
        }
    }
    trigger.addEventListener('click', () => {
        if (!panel.hidden) { close(); return; }
        visible = new Date(selected.getFullYear(), selected.getMonth(), 1, 12);
        render();
        panel.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        days.querySelector('[tabindex="0"]').focus();
    });
    for (const [id, step] of [['dashboard-calendar-previous', -1], ['dashboard-calendar-next', 1]]) {
        document.getElementById(id).addEventListener('click', () => {
            visible = new Date(visible.getFullYear(), visible.getMonth() + step, 1, 12);
            render();
        });
    }
    wrapper.addEventListener('keydown', event => {
        if (panel.hidden) return;
        if (event.key === 'Escape') { event.preventDefault(); close(); return; }
        if (event.target.parentElement !== days) return;
        const step = {ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7}[event.key];
        if (step === undefined) return;
        event.preventDefault();
        const date = parse(event.target.dataset.date);
        date.setDate(date.getDate() + step);
        visible = new Date(date.getFullYear(), date.getMonth(), 1, 12);
        render();
        const next = [...days.children].find(button => button.dataset.date === iso(date));
        [...days.children].forEach(button => { button.tabIndex = -1; });
        next.tabIndex = 0;
        next.focus();
    });
    document.addEventListener('pointerdown', event => {
        if (!panel.hidden && !wrapper.contains(event.target)) close(false);
    });
})();
</script>
<script id="dashboard-live-clock-script">
(() => {
    const key = '__kensDashboardClock';
    window[key]?.dispose();
    const root = document.getElementById('dashboard-live-clock');
    if (!root) return;
    const time = root.querySelector('time');
    const formatter = new Intl.DateTimeFormat('en-US', {
        timeZone: 'Asia/Manila', hour: '2-digit', minute: '2-digit',
        second: '2-digit', hour12: true,
    });
    let interval = null;
    function update() {
        const now = new Date();
        time.textContent = formatter.format(now);
        time.dateTime = now.toISOString();
    }
    function stop() {
        if (interval !== null) clearInterval(interval);
        interval = null;
    }
    function start() {
        if (!root.isConnected || interval !== null) return;
        update();
        interval = setInterval(update, 1000);
    }
    const observer = new MutationObserver(() => {
        if (!root.isConnected) dispose();
    });
    function dispose() {
        stop();
        observer.disconnect();
        window.removeEventListener('pagehide', stop);
        window.removeEventListener('pageshow', start);
        if (window[key]?.dispose === dispose) delete window[key];
    }
    window[key] = { dispose };
    window.addEventListener('pagehide', stop);
    window.addEventListener('pageshow', start);
    observer.observe(document.documentElement, { childList: true, subtree: true });
    start();
})();
</script>
@endsection
