@extends('layouts.app')

@section('title', 'Settings - Ken\'s Marketing')
@section('header_title', 'Application Settings')

@section('content')
<div class="settings-page mx-auto animate-fade-in">
    <div class="settings-banner">
        <span class="settings-banner-icon" aria-hidden="true"><i class="fa-solid fa-gear"></i></span>
        <div><h1>Application Settings</h1><p>Customize your experience and manage application preferences.</p></div>
    </div>
    @if(session('success'))
        <div class="p-4 bg-white border border-green-100 rounded-xl shadow-sm flex items-center gap-3">
            <div class="w-8 h-8 text-green-600 bg-green-50 rounded-lg flex items-center justify-center"><i class="fa-solid fa-check"></i></div>
            <span class="text-sm font-medium text-gray-700">{{ session('success') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="p-4 bg-white border border-red-100 rounded-xl shadow-sm text-sm text-red-600">
            {{ $errors->first() }}
        </div>
    @endif

    <form action="{{ route('settings.update') }}" method="POST" class="settings-form">
        @csrf
        @method('PATCH')

        <section class="settings-card bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="settings-card-heading p-5 border-b border-gray-100 flex items-center gap-3">
                <div class="settings-section-icon w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center"><i class="fa-solid fa-palette"></i></div>
                <div><h2 class="font-bold text-gray-800">Appearance</h2><p class="text-xs text-gray-500">Choose how the application looks on this account.</p></div>
            </div>
            <div class="settings-appearance-options p-5 grid grid-cols-1 sm:grid-cols-3 gap-3" role="radiogroup" aria-label="Color theme">
                @foreach([
                    'light' => ['Light', 'fa-sun', 'Always use the light interface'],
                    'dark' => ['Dark', 'fa-moon', 'Always use the dark interface'],
                    'system' => ['System', 'fa-desktop', 'Follow your device appearance'],
                ] as $value => [$label, $icon, $description])
                    <label class="cursor-pointer">
                        <input type="radio" name="theme" value="{{ $value }}" class="peer sr-only" @checked(old('theme', $preferences['theme']) === $value)>
                        <span class="settings-theme-choice block h-full rounded-xl border border-gray-200 p-4 peer-checked:border-navy-700 peer-checked:ring-2 peer-checked:ring-navy-700/20 hover:bg-gray-50 transition-colors">
                            <span class="settings-choice-icon" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span>
                            <span class="settings-radio-marker" aria-hidden="true"></span>
                            <span class="block text-sm font-bold text-gray-800 mt-3">{{ $label }}</span>
                            <span class="block text-xs text-gray-500 mt-1">{{ $description }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </section>

        <section class="settings-card bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="settings-card-heading p-5 border-b border-gray-100 flex items-center gap-3">
                <div class="settings-section-icon w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fa-solid fa-compass"></i></div>
                <div><h2 class="font-bold text-gray-800">Navigation</h2><p class="text-xs text-gray-500">Control where you start and how navigation opens.</p></div>
            </div>
            <div class="settings-navigation-options p-5 grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label for="landing_page" class="block text-xs font-semibold text-gray-700 mb-1.5">Page shown after sign in</label>
                    <select id="landing_page" name="landing_page" class="w-full px-3 py-2.5 border border-gray-200 rounded-lg text-sm bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-navy-700">
                        @foreach($landingPages as $routeName => $label)
                            <option value="{{ $routeName }}" @selected(old('landing_page', $preferences['landing_page']) === $routeName)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <fieldset>
                    <legend class="block text-xs font-semibold text-gray-700 mb-1.5">Default sidebar</legend>
                    <div class="settings-sidebar-options grid grid-cols-2 gap-2">
                        @foreach(['expanded' => 'Expanded', 'collapsed' => 'Collapsed'] as $value => $label)
                            <label class="cursor-pointer"><input type="radio" name="sidebar_state" value="{{ $value }}" class="peer sr-only" @checked(old('sidebar_state', $preferences['sidebar_state']) === $value)><span class="block text-center px-3 py-2.5 rounded-lg border border-gray-200 text-sm text-gray-600 peer-checked:border-navy-700 peer-checked:bg-blue-50 peer-checked:text-navy-700"><i class="fa-solid {{ $value === 'expanded' ? 'fa-indent' : 'fa-outdent' }}" aria-hidden="true"></i> {{ $label }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
            </div>
        </section>

        <section class="settings-card bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="settings-card-heading p-5 border-b border-gray-100 flex items-center gap-3">
                <div class="settings-section-icon w-10 h-10 rounded-xl bg-green-50 text-green-600 flex items-center justify-center"><i class="fa-solid fa-universal-access"></i></div>
                <div><h2 class="font-bold text-gray-800">Accessibility and Density</h2><p class="text-xs text-gray-500">Adjust motion and spacing in navigation and search.</p></div>
            </div>
            <div class="settings-accessibility-options p-5 space-y-5">
                <label class="flex items-center justify-between gap-4 cursor-pointer">
                    <span><span class="block text-sm font-semibold text-gray-800">Reduce motion</span><span class="block text-xs text-gray-500 mt-1">Disable decorative animations and transitions.</span></span>
                    <input type="hidden" name="reduced_motion" value="0">
                    <input type="checkbox" name="reduced_motion" value="1" class="settings-motion-input peer sr-only" @checked((bool) old('reduced_motion', $preferences['reduced_motion']))>
                    <span class="settings-switch" aria-hidden="true"><span class="settings-switch-track"></span><span class="settings-switch-state"></span></span>
                </label>
            </div>
        </section>

        <div class="settings-autosave-feedback">
            <p id="settings-save-status" role="status" aria-live="polite">Changes save automatically.</p>
            <button id="settings-save-retry" type="button" hidden>Retry saving</button>
        </div>
        <noscript><p>JavaScript is required for automatic saving.</p><button type="submit" class="settings-save">Save Settings</button></noscript>
    </form>
</div>
<script>
(() => {
    const form = document.querySelector('.settings-form');
    if (!form) return;
    const root = document.documentElement;
    const status = document.getElementById('settings-save-status');
    const retry = document.getElementById('settings-save-retry');
    const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const keys = ['theme', 'landing_page', 'sidebar_state', 'reduced_motion'];
    let persisted = @json($preferences);
    let desired = readPreferences();
    let saving = false;
    let transitionTimer;

    function readPreferences() {
        return {
            theme: form.querySelector('[name="theme"]:checked').value,
            landing_page: form.querySelector('[name="landing_page"]').value,
            sidebar_state: form.querySelector('[name="sidebar_state"]:checked').value,
            reduced_motion: form.querySelector('[type="checkbox"][name="reduced_motion"]').checked
        };
    }
    function same(a, b) {
        return keys.every(key => a[key] === b[key]);
    }
    function setStatus(message, failed = false) {
        status.textContent = message;
        status.classList.toggle('is-error', failed);
        retry.hidden = !failed;
    }
    function applyTheme() {
        const dark = root.dataset.themePreference === 'dark'
            || (root.dataset.themePreference === 'system' && systemTheme.matches);
        clearTimeout(transitionTimer);
        root.classList.remove('settings-theme-changing');
        if (root.classList.contains('dark') !== dark && !document.body.classList.contains('reduce-motion') && !motion.matches) {
            root.classList.add('settings-theme-changing');
            // Resolve the starting surfaces before applying their next theme colors.
            void document.body.offsetWidth;
            transitionTimer = setTimeout(() => root.classList.remove('settings-theme-changing'), 280);
        }
        root.classList.toggle('dark', dark);
    }
    function preview(preferences) {
        document.body.classList.toggle('reduce-motion', preferences.reduced_motion);
        root.dataset.themePreference = preferences.theme;
        applyTheme();
        const sidebar = document.getElementById('sidebar');
        const collapsed = preferences.sidebar_state === 'collapsed';
        sidebar.classList.toggle('w-20', collapsed);
        sidebar.classList.toggle('w-64', !collapsed);
        sidebar.querySelectorAll('.sidebar-text').forEach(text => {
            text.classList.toggle('text-collapsed', collapsed);
            text.classList.toggle('text-expanded', !collapsed);
        });
    }
    async function savePreferences() {
        if (saving) return;
        saving = true;
        form.setAttribute('aria-busy', 'true');
        retry.hidden = true;
        try {
            // One request at a time; changes made in flight are saved in the next request.
            while (!same(desired, persisted)) {
                const snapshot = {...desired};
                const data = new FormData();
                data.set('_token', form.querySelector('[name="_token"]').value);
                data.set('_method', 'PATCH');
                keys.forEach(key => data.set(key, key === 'reduced_motion' ? (snapshot[key] ? '1' : '0') : snapshot[key]));
                setStatus('Saving preferences...');
                const response = await fetch(form.action, {
                    method: 'POST', body: data, credentials: 'same-origin', redirect: 'error',
                    headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
                });
                let result;
                try { result = await response.json(); } catch (_) {
                    throw new Error('Could not confirm your preferences were saved. Please retry.');
                }
                if (!response.ok) {
                    const first = Object.values(result.errors || {}).flat().find(value => typeof value === 'string');
                    throw new Error(first || (response.status === 419
                        ? 'Your session expired. Reload the page before trying again.'
                        : 'Could not save preferences. Please retry.'));
                }
                if (!result.preferences || !same(result.preferences, snapshot)) {
                    throw new Error('Could not confirm your preferences were saved. Please retry.');
                }
                persisted = {...snapshot};
            }
            setStatus('All changes saved.');
        } catch (error) {
            setStatus((error instanceof Error ? error.message : 'Could not save preferences.') + ' Changes are not confirmed.', true);
        } finally {
            saving = false;
            form.setAttribute('aria-busy', 'false');
        }
    }
    function changed() {
        desired = readPreferences();
        preview(desired);
        void savePreferences();
    }
    form.addEventListener('change', event => {
        if (keys.includes(event.target.name)) changed();
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        changed();
    });
    retry.addEventListener('click', () => { void savePreferences(); });
    document.addEventListener('sidebar-preference-change', event => {
        if (!['expanded', 'collapsed'].includes(event.detail?.sidebar_state)) return;
        event.preventDefault();
        form.querySelector('[name="sidebar_state"][value="' + event.detail.sidebar_state + '"]').checked = true;
        changed();
    });
    systemTheme.addEventListener('change', applyTheme);
    motion.addEventListener('change', () => {
        if (motion.matches) {
            clearTimeout(transitionTimer);
            root.classList.remove('settings-theme-changing');
        }
    });
})();
</script>
@endsection
