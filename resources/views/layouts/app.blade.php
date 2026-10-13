@php
    $appPreferences = Auth::check() ? Auth::user()->appPreferences() : [];
    $sidebarCollapsed = ($appPreferences['sidebar_state'] ?? 'expanded') === 'collapsed';
    $sidebarTextClass = $sidebarCollapsed ? 'text-collapsed' : 'text-expanded';
@endphp
<!DOCTYPE html>
<html lang="en" data-theme-preference="{{ $appPreferences['theme'] ?? 'system' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Ken\'s Marketing DSS')</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>
        (() => {
            const preference = @json($appPreferences['theme'] ?? 'system');
            const media = window.matchMedia('(prefers-color-scheme: dark)');
            const applyTheme = () => document.documentElement.classList.toggle('dark', preference === 'dark' || (preference === 'system' && media.matches));
            applyTheme();
            media.addEventListener('change', () => { if (preference === 'system') applyTheme(); });
        })();
    </script>
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        .sidebar-text {
            transition: max-width 0.3s ease-in-out, opacity 0.2s ease-in-out, margin 0.3s ease-in-out;
        }
        .text-expanded {
            max-width: 150px;
            opacity: 1;
            margin-left: 0.75rem; /* ml-3 */
        }
        .text-collapsed {
            max-width: 0px;
            opacity: 0;
            margin-left: 0px;
        }
        
        /* Dashboard Load Animations */
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-in {
            animation: fadeInUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
            opacity: 0; /* Starts hidden */
        }
        /* Stagger delays */
        .delay-100 { animation-delay: 100ms; }
        .delay-200 { animation-delay: 200ms; }
        .delay-300 { animation-delay: 300ms; }

        /* Custom scrollbar for search results */
        #search-results::-webkit-scrollbar { width: 6px; }
        #search-results::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 8px; }
        #search-results::-webkit-scrollbar-thumb { background: #c1c1c1; border-radius: 8px; }
    </style>
</head>
<body class="bg-gray-50 text-gray-800 font-sans antialiased flex h-screen overflow-hidden {{ ($appPreferences['reduced_motion'] ?? false) ? 'reduce-motion' : '' }}">

    <aside id="sidebar" class="bg-navy-900 text-white {{ $sidebarCollapsed ? 'w-20' : 'w-64' }} flex flex-col transition-all duration-300 ease-in-out z-20 shrink-0 relative">
        <div class="h-16 flex items-center justify-center px-4 border-b border-navy-700/50 overflow-hidden">
            <img src="{{ asset('images/logo.png') }}" alt="Logo" class="h-8 w-auto object-contain sidebar-logo transition-transform duration-300 shrink-0">
            <span class="font-semibold text-lg tracking-wide sidebar-text {{ $sidebarTextClass }} whitespace-nowrap overflow-hidden">Ken's Marketing</span>
        </div>

        <nav class="flex-1 py-6 px-3 space-y-2 overflow-y-auto overflow-x-hidden">
            <a href="/dashboard" class="flex items-center px-3 py-3 rounded-lg transition-colors duration-200 group {{ request()->is('dashboard') ? 'bg-navy-700 text-white' : 'text-gray-300 hover:bg-navy-700/50 hover:text-white' }}" title="Dashboard">
                <i class="fa-solid fa-chart-pie w-6 text-center text-lg shrink-0"></i>
                <span class="font-medium sidebar-text {{ $sidebarTextClass }} whitespace-nowrap overflow-hidden">Dashboard</span>
            </a>
            
            <a href="/sales" class="flex items-center px-3 py-3 rounded-lg transition-colors duration-200 group {{ request()->is('sales') ? 'bg-navy-700 text-white' : 'text-gray-300 hover:bg-navy-700/50 hover:text-white' }}" title="Sales Module">
                <i class="fa-solid fa-cart-shopping w-6 text-center text-lg shrink-0"></i>
                <span class="font-medium sidebar-text {{ $sidebarTextClass }} whitespace-nowrap overflow-hidden">Sales Module</span>
            </a>
            
            <a href="/inventory" class="flex items-center px-3 py-3 rounded-lg transition-colors duration-200 group {{ request()->is('inventory') ? 'bg-navy-700 text-white' : 'text-gray-300 hover:bg-navy-700/50 hover:text-white' }}" title="Inventory">
                <i class="fa-solid fa-boxes-stacked w-6 text-center text-lg shrink-0"></i>
                <span class="font-medium sidebar-text {{ $sidebarTextClass }} whitespace-nowrap overflow-hidden">Inventory</span>
            </a>
            
            <a href="/reports" class="flex items-center px-3 py-3 rounded-lg transition-colors duration-200 group {{ request()->is('reports') ? 'bg-navy-700 text-white' : 'text-gray-300 hover:bg-navy-700/50 hover:text-white' }}" title="Reports">
                <i class="fa-solid fa-file-invoice w-6 text-center text-lg shrink-0"></i>
                <span class="font-medium sidebar-text {{ $sidebarTextClass }} whitespace-nowrap overflow-hidden">Reports</span>
            </a>
            
            <a href="/dss-insights" class="flex items-center px-3 py-3 rounded-lg transition-colors duration-200 group {{ request()->is('dss-insights') ? 'bg-navy-700 text-white' : 'text-gray-300 hover:bg-navy-700/50 hover:text-white' }}" title="DSS Insights">
                <i class="fa-solid fa-lightbulb w-6 text-center text-lg shrink-0"></i>
                <span class="font-medium sidebar-text {{ $sidebarTextClass }} whitespace-nowrap overflow-hidden">DSS Insights</span>
            </a>

            <!-- ADMIN SECURITY HUB LINK (BULLETPROOF CHECK APPLIED) -->
            @if(Auth::check() && strtolower(trim(Auth::user()->role)) === 'admin')
            <a href="{{ route('admin.security') }}" class="flex items-center px-3 py-3 rounded-lg transition-colors duration-200 group {{ request()->routeIs('admin.security') ? 'bg-navy-700 text-white' : 'text-gray-300 hover:bg-navy-700/50 hover:text-white' }}" title="Security Hub">
                <i class="fa-solid fa-shield-halved w-6 text-center text-lg shrink-0"></i>
                <span class="font-medium sidebar-text {{ $sidebarTextClass }} whitespace-nowrap overflow-hidden">Security Hub</span>
            </a>
            @endif
        </nav>

        <form id="logout-form" action="{{ route('logout') }}" method="POST" class="hidden" style="display: none;">
            @csrf
        </form>
    </aside>

    <main class="flex-1 flex flex-col h-screen overflow-hidden">
        <header class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6 z-50 shrink-0">
            <div class="flex items-center gap-4">
                <button onclick="toggleSidebar()" class="text-gray-500 hover:text-navy-900 transition-colors focus:outline-none p-2 rounded-lg hover:bg-gray-100">
                    <i class="fa-solid fa-bars text-xl"></i>
                </button>
                <h1 class="text-xl font-semibold text-gray-800">@yield('header_title', 'Dashboard')</h1>
            </div>
            
            <div class="flex items-center gap-6">
                <!-- LIVE GLOBAL SEARCH BAR (Option 1 - Hybrid) -->
                <div class="relative hidden md:block">
                    <div class="relative">
                        <i class="fa-solid fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                        <input type="text" id="global-search-input" placeholder="Search system globally..." autocomplete="off" class="pl-10 pr-4 py-2 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 focus:bg-white w-72 transition-all">
                    </div>

                    <!-- Dropdown Results Container -->
                    <div id="search-results-container" class="absolute top-full left-0 mt-2 w-80 bg-white border border-gray-100 rounded-xl shadow-xl overflow-hidden hidden transform transition-all z-50 origin-top">
                        <div id="search-results" class="max-h-96 overflow-y-auto p-2 space-y-1">
                            <!-- Results injected here via JS -->
                        </div>
                    </div>
                </div>
                <!-- / LIVE GLOBAL SEARCH BAR -->

                <!-- USER PROFILE DROPDOWN -->
                @if(Auth::check())
                <div class="relative border-l border-gray-200 pl-6 ml-2" id="profile-dropdown">
                    <button type="button" id="profile-dropdown-button" onclick="toggleProfileDropdown(event)" class="flex items-center gap-3 rounded-lg p-1.5 hover:bg-gray-50 transition-colors focus:outline-none focus:ring-2 focus:ring-navy-700/20" aria-haspopup="true" aria-expanded="false">
                        <div class="w-9 h-9 bg-navy-900 text-white rounded-full flex items-center justify-center text-sm font-bold shadow-sm uppercase overflow-hidden">
                            @if(Auth::user()->profile_photo_path)
                                <img src="{{ route('profile.photo') }}" alt="{{ Auth::user()->name }} profile photo" class="w-full h-full object-cover">
                            @else
                                {{ substr(Auth::user()->name, 0, 2) }}
                            @endif
                        </div>
                        <div class="hidden md:flex flex-col text-sm text-left max-w-36">
                            <span class="font-semibold text-gray-800 leading-tight truncate">{{ Auth::user()->name }}</span>
                            <span class="text-[11px] text-gray-500 capitalize leading-tight font-medium">{{ strtolower(trim(Auth::user()->role)) }}</span>
                        </div>
                        <i id="profile-dropdown-chevron" class="fa-solid fa-chevron-down text-[10px] text-gray-400 transition-transform"></i>
                    </button>

                    <div id="profile-dropdown-menu" class="absolute right-0 top-full mt-2 w-64 bg-white border border-gray-100 rounded-xl shadow-xl overflow-hidden hidden z-50" role="menu">
                        <div class="p-4 bg-gray-50 border-b border-gray-100">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 bg-navy-900 text-white rounded-full flex items-center justify-center text-sm font-bold uppercase shrink-0 overflow-hidden">
                                    @if(Auth::user()->profile_photo_path)
                                        <img src="{{ route('profile.photo') }}" alt="{{ Auth::user()->name }} profile photo" class="w-full h-full object-cover">
                                    @else
                                        {{ substr(Auth::user()->name, 0, 2) }}
                                    @endif
                                </div>
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-gray-800 truncate">{{ Auth::user()->name }}</p>
                                    <p class="text-xs text-gray-500 truncate">{{ Auth::user()->email }}</p>
                                </div>
                            </div>
                            <span class="inline-flex mt-3 px-2 py-1 rounded-md bg-blue-50 text-blue-700 text-[10px] font-bold uppercase tracking-wide">
                                {{ strtolower(trim(Auth::user()->role)) }} account
                            </span>
                        </div>

                        <div class="p-2">
                            <a href="{{ route('profile') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm text-gray-700 hover:bg-gray-50 hover:text-navy-700 transition-colors" role="menuitem">
                                <i class="fa-solid fa-user w-4 text-center text-gray-400"></i> Profile
                            </a>
                            <a href="{{ route('settings') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm text-gray-700 hover:bg-gray-50 hover:text-navy-700 transition-colors" role="menuitem">
                                <i class="fa-solid fa-gear w-4 text-center text-gray-400"></i> Settings
                            </a>
                            <button type="button" onclick="document.getElementById('logout-form').submit()" class="w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm text-red-600 hover:bg-red-50 transition-colors" role="menuitem">
                                <i class="fa-solid fa-right-from-bracket w-4 text-center"></i> Sign Out
                            </button>
                        </div>
                    </div>
                </div>
                @endif
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 bg-[#F9FAFB] scroll-smooth" id="main-content" onclick="closeSearch()">
            @yield('content')
        </div>
    </main>

    <script>
        function toggleProfileDropdown(event) {
            event.stopPropagation();
            const menu = document.getElementById('profile-dropdown-menu');
            const button = document.getElementById('profile-dropdown-button');
            const chevron = document.getElementById('profile-dropdown-chevron');
            const willOpen = menu.classList.contains('hidden');

            menu.classList.toggle('hidden', !willOpen);
            chevron.classList.toggle('rotate-180', willOpen);
            button.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        }

        function closeProfileDropdown() {
            const menu = document.getElementById('profile-dropdown-menu');
            const button = document.getElementById('profile-dropdown-button');
            const chevron = document.getElementById('profile-dropdown-chevron');

            if (!menu) return;
            menu.classList.add('hidden');
            chevron.classList.remove('rotate-180');
            button.setAttribute('aria-expanded', 'false');
        }

        document.addEventListener('click', event => {
            const dropdown = document.getElementById('profile-dropdown');
            if (dropdown && !dropdown.contains(event.target)) closeProfileDropdown();
        });

        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') closeProfileDropdown();
        });

        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const texts = document.querySelectorAll('.sidebar-text');
            let sidebarState;
            
            if (sidebar.classList.contains('w-64')) {
                sidebar.classList.remove('w-64');
                sidebar.classList.add('w-20');
                
                texts.forEach(text => {
                    text.classList.remove('text-expanded');
                    text.classList.add('text-collapsed');
                });
                sidebarState = 'collapsed';
            } else {
                sidebar.classList.remove('w-20');
                sidebar.classList.add('w-64');
                
                texts.forEach(text => {
                    text.classList.remove('text-collapsed');
                    text.classList.add('text-expanded');
                });
                sidebarState = 'expanded';
            }

            fetch('{{ route('settings.sidebar.update') }}', {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ sidebar_state: sidebarState }),
            }).catch(error => console.error('Could not save sidebar preference:', error));
        }

        // ==========================================
        // REAL-TIME HYBRID GLOBAL SEARCH ENGINE
        // ==========================================
        const searchInput = document.getElementById('global-search-input');
        const resultsContainer = document.getElementById('search-results-container');
        const resultsBox = document.getElementById('search-results');
        let searchTimeout = null;

        searchInput.addEventListener('input', function() {
            const query = this.value.trim();
            
            if (query.length < 2) {
                resultsContainer.classList.add('hidden');
                return;
            }

            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                fetch(`/global-search?query=${encodeURIComponent(query)}`)
                    .then(response => response.json())
                    .then(data => {
                        renderResults(data, query);
                        resultsContainer.classList.remove('hidden');
                    })
                    .catch(error => {
                        console.error('Search error:', error);
                    });
            }, 300);
        });

        function renderResults(data, query) {
            resultsBox.replaceChildren();
            let hasResults = false;
            const q = query.toLowerCase();

            // Build trusted markup separately from the text returned by search.
            const createElement = (tag, className, text) => {
                const element = document.createElement(tag);
                element.className = className;
                if (text !== undefined) element.textContent = text;
                return element;
            };

            const appendHeading = (text, spacing) => {
                resultsBox.appendChild(createElement('div', 'px-3 py-1.5 text-[10px] font-bold text-gray-400 uppercase tracking-wider bg-gray-50/50 ' + spacing + ' rounded', text));
            };

            const appendResult = (options) => {
                const link = createElement('a', options.linkClass);
                link.href = options.href;
                if (options.newTab) link.target = '_blank';

                const iconContainer = createElement('div', options.iconContainerClass);
                iconContainer.appendChild(createElement('i', options.iconClass));

                const content = createElement('div', options.contentClass ?? '');
                content.appendChild(createElement('h4', options.titleClass, options.title));
                if (options.detail !== undefined) {
                    content.appendChild(createElement('p', options.detailClass ?? 'text-xs text-gray-500', options.detail));
                }

                link.append(iconContainer, content);
                resultsBox.appendChild(link);
            };

            // 1. RENDER SYSTEM MODULES (The Smart Router part)
            const modules = [
                { name: 'Dashboard', url: '/dashboard', icon: 'fa-chart-pie', keys: ['dash', 'home', 'trend'] },
                { name: 'Sales Module', url: '/sales', icon: 'fa-cart-shopping', keys: ['sale', 'pos', 'peak', 'forecast', 'ledger', 'transaction'] },
                { name: 'Inventory Management', url: '/inventory', icon: 'fa-boxes-stacked', keys: ['inv', 'stock', 'product', 'sku'] },
                { name: 'Report Center', url: '/reports', icon: 'fa-file-invoice', keys: ['report', 'summary', 'audit', 'margin', 'archive'] },
                { name: 'DSS Insights', url: '/dss-insights', icon: 'fa-lightbulb', keys: ['dss', 'insight', 'pattern'] },
                @if(Auth::check() && strtolower(trim(Auth::user()->role)) === 'admin')
                { name: 'Security Hub', url: {{ \Illuminate\Support\Js::from(route('admin.security')) }}, icon: 'fa-shield-halved', keys: ['security', 'admin', 'audit', 'staff', 'approval', 'pending', 'revoked', 'access'] }
                @endif
            ];

            let matchedModules = modules.filter(m => m.keys.some(k => q.includes(k)) || m.name.toLowerCase().includes(q));

            if (matchedModules.length > 0) {
                hasResults = true;
                appendHeading('System Pages', 'mt-1 first:mt-0');
                matchedModules.forEach(mod => {
                    appendResult({
                        href: mod.url,
                        linkClass: 'flex items-center gap-3 p-2.5 hover:bg-gray-100 rounded-lg transition-colors group cursor-pointer',
                        iconContainerClass: 'bg-navy-900 text-white p-1.5 rounded-md shadow-sm',
                        iconClass: 'fa-solid ' + mod.icon + ' text-xs w-3 text-center',
                        title: mod.name,
                        titleClass: 'text-sm font-semibold text-gray-800 group-hover:text-navy-900',
                        detail: 'Navigate to module',
                        detailClass: 'text-[10px] text-gray-500 uppercase tracking-wide',
                    });
                });
            }

            // 2. RENDER PRODUCTS
            if (data.products.length > 0) {
                hasResults = true;
                appendHeading('Inventory Items', 'mt-2');
                data.products.forEach(product => {
                    const name = String(product.product_name ?? '');
                    appendResult({
                        href: '/inventory?search=' + encodeURIComponent(name),
                        linkClass: 'flex items-center gap-3 p-2.5 hover:bg-blue-50 rounded-lg transition-colors group cursor-pointer',
                        iconContainerClass: 'bg-blue-100 text-blue-600 p-1.5 rounded-md',
                        iconClass: 'fa-solid fa-box text-xs w-3 text-center',
                        title: name,
                        titleClass: 'text-sm font-semibold text-gray-800 group-hover:text-blue-700',
                        detail: 'SKU: ' + product.sku + ' • Stock: ' + product.in_stock,
                    });
                });
            }

            // 3. RENDER SALES
            if (data.sales.length > 0) {
                hasResults = true;
                appendHeading('Sales & Receipts', 'mt-2');
                data.sales.forEach(sale => {
                    let rcNum = 'RC-' + String(sale.id).padStart(5, '0');
                    appendResult({
                        href: '/sales',
                        linkClass: 'flex items-center gap-3 p-2.5 hover:bg-green-50 rounded-lg transition-colors group cursor-pointer',
                        iconContainerClass: 'bg-green-100 text-green-600 p-1.5 rounded-md',
                        iconClass: 'fa-solid fa-receipt text-xs w-3 text-center',
                        title: '#' + rcNum,
                        titleClass: 'text-sm font-semibold text-gray-800 group-hover:text-green-700',
                        detail: 'Sold: ' + sale.quantity_sold + 'x ' + (sale.product ? sale.product.product_name : 'Item'),
                    });
                });
            }

            // 4. RENDER REPORTS
            if (data.reports.length > 0) {
                hasResults = true;
                appendHeading('Archived Reports', 'mt-2');
                data.reports.forEach(report => {
                    const isPdf = report.format === 'pdf';
                    const id = encodeURIComponent(String(report.id));
                    appendResult({
                        href: '/reports/archive/' + id + (isPdf ? '/view' : '/download'),
                        newTab: true,
                        linkClass: 'flex items-center gap-3 p-2.5 hover:bg-red-50 rounded-lg transition-colors group cursor-pointer',
                        iconContainerClass: 'bg-gray-100 p-1.5 rounded-md',
                        iconClass: 'fa-solid ' + (isPdf ? 'fa-file-pdf text-red-500' : 'fa-file-excel text-green-600') + ' text-xs w-3 text-center',
                        contentClass: 'overflow-hidden',
                        title: report.report_name,
                        titleClass: 'text-sm font-semibold text-gray-800 group-hover:text-red-700 truncate',
                    });
                });
            }

            // If completely empty
            if (!hasResults) {
                const empty = createElement('div', 'p-6 text-center text-gray-500');
                empty.append(
                    createElement('i', 'fa-solid fa-magnifying-glass text-2xl mb-2 text-gray-300'),
                    createElement('p', 'text-sm font-medium', 'No results found for "' + query + '"'),
                );
                resultsBox.appendChild(empty);
            }
        }

        function closeSearch() {
            resultsContainer.classList.add('hidden');
        }
        
        searchInput.addEventListener('click', function(e) {
            e.stopPropagation();
            if(this.value.trim().length >= 2) resultsContainer.classList.remove('hidden');
        });
    </script>
    
    <!-- ========================================== -->
    <!-- GLOBAL SPAM-CLICK FAILSAFE                 -->
    <!-- Protects all forms from double-submissions -->
    <!-- ========================================== -->
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            // Find every form on the website
            const forms = document.querySelectorAll('form');
            
            forms.forEach(form => {
                form.addEventListener('submit', function(e) {
                    // A confirmation or validation handler may have cancelled submission.
                    // Do not leave the button locked in the processing state when it has.
                    if (e.defaultPrevented) {
                        return;
                    }

                    // Find the submit button inside the form
                    const submitBtn = this.querySelector('button[type="submit"]');
                    
                    if (submitBtn) {
                        // If the button is already processing, block any extra clicks
                        if (submitBtn.classList.contains('is-processing')) {
                            e.preventDefault();
                            return false;
                        }
                        
                        // 1. Lock the button
                        submitBtn.classList.add('is-processing');
                        submitBtn.style.pointerEvents = 'none';
                        submitBtn.style.opacity = '0.7';
                        
                        // 2. Change the button text to show a loading spinner
                        // Note: Requires FontAwesome (which you already use for your icons)
                        if (!submitBtn.dataset.originalText) {
                            submitBtn.dataset.originalText = submitBtn.innerHTML;
                        }
                        submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Processing...';
                    }
                });
            });
        });
    </script>
</body>
</html>
