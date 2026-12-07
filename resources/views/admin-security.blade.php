@extends('layouts.app')

@section('title', 'Security Hub - Ken\'s Marketing')
@section('header_title', 'System Security & Audit Hub')

@section('content')
<div class="security-overview space-y-6 animate-fade-in">
    <div class="security-heading">
        <div><h1>System Security &amp; Audit Hub</h1><p>Manage account access and monitor activity across your system.</p></div>
    </div>

    <!-- Toast Notifications -->
    @if(session('success'))
        <div class="p-4 bg-white border {{ session('mail_failed') ? 'border-amber-200' : 'border-green-100' }} rounded-xl shadow-sm flex items-center gap-3 mb-6" role="status">
            <div class="inline-flex items-center justify-center shrink-0 w-8 h-8 {{ session('mail_failed') ? 'text-amber-700 bg-amber-50' : 'text-green-600 bg-green-50' }} rounded-lg">
                <i class="fa-solid {{ session('mail_failed') ? 'fa-triangle-exclamation' : 'fa-check' }}" aria-hidden="true"></i>
            </div>
            <span class="text-sm font-medium text-gray-700">{{ session('success') }}</span>
        </div>
    @endif

    <div class="security-grid">
        
        <!-- LEFT COLUMN: TABBED USER MANAGEMENT -->
        <div class="security-accounts">
            <div class="security-card bg-white">
                <div class="security-card-heading">
                    <div><h2>Account Management</h2><p>Review account requests and manage staff access.</p></div>
                </div>

                <div class="grid grid-cols-3 gap-1 p-2 bg-gray-50 border-b border-gray-100" role="tablist" aria-label="Account lists">
                    <button type="button" class="account-tab rounded-lg px-2 py-2 text-xs font-semibold transition-colors bg-white text-navy-700 shadow-sm" data-tab="pending" role="tab" aria-selected="true" onclick="switchAccountTab('pending')">
                        <span>Pending <strong>{{ $pendingUsers->count() }}</strong></span>
                    </button>
                    <button type="button" class="account-tab rounded-lg px-2 py-2 text-xs font-semibold text-gray-500 transition-colors hover:text-navy-700" data-tab="active" role="tab" aria-selected="false" onclick="switchAccountTab('active')">
                        <span>Active <strong>{{ $approvedStaff->count() }}</strong></span>
                    </button>
                    <button type="button" class="account-tab rounded-lg px-2 py-2 text-xs font-semibold text-gray-500 transition-colors hover:text-navy-700" data-tab="revoked" role="tab" aria-selected="false" onclick="switchAccountTab('revoked')">
                        <span>Revoked <strong>{{ $revokedUsers->count() }}</strong></span>
                    </button>
                </div>

                <div class="account-panel" data-panel="pending" role="tabpanel">
                    <h3 class="security-list-heading">Pending Account Requests <span>{{ $pendingUsers->count() }}</span></h3>
                    @forelse($pendingUsers as $user)
                        <div class="p-4 border-b border-gray-100 hover:bg-gray-50 transition-colors last:border-0 flex items-start gap-3">
                            <div class="w-9 h-9 rounded-full bg-red-50 text-red-600 flex items-center justify-center shrink-0"><i class="fa-solid fa-user-clock"></i></div>
                            <div class="min-w-0 flex-1">
                                <h3 class="text-sm font-bold text-gray-800 truncate">{{ $user->name }}</h3>
                                <p class="text-xs text-gray-500 truncate">{{ $user->email }}</p>
                                <p class="text-[11px] text-gray-400 mt-1">Requested {{ $user->created_at->diffForHumans() }}</p>
                            </div>
                            <details class="action-dropdown relative shrink-0">
                                <summary class="list-none cursor-pointer w-8 h-8 rounded-lg border border-gray-200 text-gray-500 hover:bg-white hover:text-navy-700 flex items-center justify-center"><i class="fa-solid fa-ellipsis-vertical"></i></summary>
                                <div class="absolute right-0 mt-1 w-36 bg-white border border-gray-100 rounded-lg shadow-xl z-20 overflow-hidden">
                                    <form action="{{ route('admin.approve', $user->id) }}" method="POST">@csrf<button type="submit" class="w-full px-3 py-2 text-left text-xs text-green-700 hover:bg-green-50"><i class="fa-solid fa-check w-5"></i> Approve</button></form>
                                    <form action="{{ route('admin.decline', $user->id) }}" method="POST" onsubmit="return confirm('Are you sure you want to decline and remove this request?');">@csrf<button type="submit" class="w-full px-3 py-2 text-left text-xs text-red-600 hover:bg-red-50"><i class="fa-solid fa-xmark w-5"></i> Decline</button></form>
                                </div>
                            </details>
                        </div>
                    @empty
                        <div class="security-empty"><div><i class="fa-solid fa-user-plus" aria-hidden="true"></i></div><h4>No pending requests</h4><p>New staff account requests will appear here for your review and approval.</p></div>
                    @endforelse
                </div>

                <div class="account-panel hidden" data-panel="active" role="tabpanel">
                    <h3 class="security-list-heading">Active Staff Accounts <span>{{ $approvedStaff->count() }}</span></h3>
                    @forelse($approvedStaff as $staff)
                        <div class="p-4 border-b border-gray-100 hover:bg-gray-50 transition-colors last:border-0 flex items-start gap-3">
                            <div class="w-9 h-9 rounded-full bg-blue-50 text-blue-700 flex items-center justify-center shrink-0"><i class="fa-solid fa-user-check"></i></div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2"><h3 class="text-sm font-bold text-gray-800 truncate">{{ $staff->name }}</h3>@if($staff->last_seen && \Carbon\Carbon::parse($staff->last_seen)->diffInMinutes(now()) < 15)<span class="w-2 h-2 bg-green-500 rounded-full animate-pulse" title="Online"></span>@endif</div>
                                <p class="text-xs text-gray-500 truncate">{{ $staff->email }}</p>
                                <p class="text-[11px] text-gray-400 mt-1">Last active {{ $staff->last_seen ? \Carbon\Carbon::parse($staff->last_seen)->diffForHumans() : 'never' }}</p>
                            </div>
                            <details class="action-dropdown relative shrink-0">
                                <summary class="list-none cursor-pointer w-8 h-8 rounded-lg border border-gray-200 text-gray-500 hover:bg-white hover:text-navy-700 flex items-center justify-center"><i class="fa-solid fa-ellipsis-vertical"></i></summary>
                                <div class="absolute right-0 mt-1 w-40 bg-white border border-gray-100 rounded-lg shadow-xl z-20 overflow-hidden">
                                    <button type="button" data-revoke-action="{{ route('admin.revoke', $staff->id) }}" data-staff-name="{{ $staff->name }}" onclick="openRevokeModal(this)" class="w-full px-3 py-2 text-left text-xs text-orange-600 hover:bg-orange-50"><i class="fa-solid fa-ban w-5"></i> Revoke Access</button>
                                </div>
                            </details>
                        </div>
                    @empty
                        <div class="security-empty"><div><i class="fa-solid fa-users" aria-hidden="true"></i></div><h4>No active staff</h4><p>Staff with approved access will appear here.</p></div>
                    @endforelse
                </div>

                <div class="account-panel hidden" data-panel="revoked" role="tabpanel">
                    <h3 class="security-list-heading">Revoked Accounts <span>{{ $revokedUsers->count() }}</span></h3>
                    @forelse($revokedUsers as $user)
                        <div class="p-4 border-b border-gray-100 hover:bg-gray-50 transition-colors last:border-0 flex items-start gap-3">
                            <div class="w-9 h-9 rounded-full bg-orange-50 text-orange-600 flex items-center justify-center shrink-0"><i class="fa-solid fa-user-lock"></i></div>
                            <div class="min-w-0 flex-1">
                                <h3 class="text-sm font-bold text-gray-800 truncate">{{ $user->name }}</h3>
                                <p class="text-xs text-gray-500 truncate">{{ $user->email }}</p>
                                <p class="text-[11px] text-gray-400 mt-1">Revoked {{ $user->revoked_at->diffForHumans() }}</p>
                            </div>
                            <details class="action-dropdown relative shrink-0">
                                <summary class="list-none cursor-pointer w-8 h-8 rounded-lg border border-gray-200 text-gray-500 hover:bg-white hover:text-navy-700 flex items-center justify-center"><i class="fa-solid fa-ellipsis-vertical"></i></summary>
                                <div class="absolute right-0 mt-1 w-40 bg-white border border-gray-100 rounded-lg shadow-xl z-20 overflow-hidden">
                                    <form action="{{ route('admin.restore', $user->id) }}" method="POST">@csrf<button type="button" data-restore-account data-account-name="{{ $user->name }}" class="w-full px-3 py-2 text-left text-xs text-green-700 hover:bg-green-50"><i class="fa-solid fa-rotate-left w-5"></i> Restore Access</button></form>
                                    <form action="{{ route('admin.revoked.delete', $user->id) }}" method="POST">@csrf @method('DELETE')<button type="button" data-delete-account data-account-name="{{ $user->name }}" class="w-full px-3 py-2 text-left text-xs text-red-600 hover:bg-red-50"><i class="fa-solid fa-trash w-5"></i> Delete Account</button></form>
                                </div>
                            </details>
                        </div>
                    @empty
                        <div class="security-empty"><div><i class="fa-solid fa-user-shield" aria-hidden="true"></i></div><h4>No revoked accounts</h4><p>Accounts whose access has been revoked will appear here.</p></div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: SYSTEM LOGS / AUDIT TRAIL -->
        <div class="security-activity">
            <div class="security-card bg-white">
                <div class="security-card-heading security-audit-heading">
                    <i class="fa-solid fa-file-lines security-section-icon" aria-hidden="true"></i>
                    <div><h2>Admin &amp; Staff Activity Trail</h2><p>Review recorded actions across your system.</p></div>
                    <span class="security-action-count">{{ number_format($systemLogs->total()) }} {{ $hasAuditFilters ? 'Matching' : 'Recorded' }} Actions</span>
                </div>

                <form id="auditFilterForm" method="GET" action="{{ route('admin.security') }}" class="p-4 border-b border-gray-100 bg-white" aria-label="Filter security activity">
                    <div class="security-filters">
                        <div class="security-audit-search relative">
                            <label for="audit-search" class="sr-only">Search activity</label>
                            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400"></i>
                            <input id="audit-search" type="search" name="search" value="{{ $auditFilters['search'] }}" placeholder="Action, actor, email, or module" class="w-full h-9 pl-8 pr-14 text-xs border border-gray-200 rounded-lg bg-gray-50 shadow-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-navy-700/20 focus:border-navy-700">
                            <button type="button" id="auditClearSearch" class="security-audit-clear absolute right-10 top-1/2 -translate-y-1/2 text-gray-400 hover:text-red-500 transition-colors p-1" aria-label="Clear activity search" title="Clear search"><i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i></button>
                            <button type="submit" class="absolute right-1 top-1/2 -translate-y-1/2 bg-navy-900 hover:bg-navy-800 text-white px-3 py-1.5 rounded-md transition-colors" aria-label="Search activity" title="Search"><i class="fa-solid fa-arrow-right text-xs" aria-hidden="true"></i></button>
                        </div>

                        <div>
                            <label for="audit-role" class="sr-only">Actor role</label>
                            <select id="audit-role" name="role" class="w-full h-9 px-3 text-xs border border-gray-200 rounded-lg bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-navy-700/20 focus:border-navy-700">
                                <option value="">All actors</option>
                                <option value="admin" @selected($auditFilters['role'] === 'admin')>Admins</option>
                                <option value="staff" @selected($auditFilters['role'] === 'staff')>Staff</option>
                                <option value="system" @selected($auditFilters['role'] === 'system')>System / Guest</option>
                            </select>
                        </div>

                        <div>
                            <label for="audit-module" class="sr-only">System module</label>
                            <select id="audit-module" name="module" class="w-full h-9 px-3 text-xs border border-gray-200 rounded-lg bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-navy-700/20 focus:border-navy-700">
                                <option value="">All modules</option>
                                @foreach($auditModules as $moduleValue => $moduleLabel)
                                    <option value="{{ $moduleValue }}" @selected($auditFilters['module'] === $moduleValue)>{{ $moduleLabel }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="audit-period" class="sr-only">Activity period</label>
                            <select id="audit-period" name="period" class="w-full h-9 px-3 text-xs border border-gray-200 rounded-lg bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-navy-700/20 focus:border-navy-700">
                                <option value="">All time</option>
                                <option value="today" @selected($auditFilters['period'] === 'today')>Today</option>
                                <option value="7_days" @selected($auditFilters['period'] === '7_days')>Last 7 days</option>
                                <option value="30_days" @selected($auditFilters['period'] === '30_days')>Last 30 days</option>
                            </select>
                        </div>
                    </div>

                    <div class="mt-3 flex items-center justify-between gap-2">
                        <p id="auditStatus" role="status" aria-live="polite" class="text-[11px] text-gray-400"><i class="fa-solid fa-bolt mr-1"></i>Filters update automatically.</p>
                            <a id="auditReset" href="{{ route('admin.security') }}" @if(!$hasAuditFilters) hidden @endif class="h-9 px-3 inline-flex items-center gap-1.5 rounded-lg border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-gray-50">
                                <i class="fa-solid fa-rotate-left"></i> Reset
                            </a>
                    </div>
                </form>
                <p id="auditError" class="security-audit-error" role="alert" hidden>Activity could not be updated. Your current records are still shown. <button type="button" id="auditRetry">Try again</button></p>
                <div id="auditResults" class="security-audit-results" aria-busy="false">
                <div class="security-table-wrap" role="region" aria-label="Activity records" tabindex="0">
                    <table class="security-table w-full text-left text-sm text-gray-600">
                        <thead>
                            <tr>
                                <th scope="col" class="px-6 py-4 font-semibold">Timestamp</th>
                                <th scope="col" class="px-6 py-4 font-semibold">Actor</th>
                                <th scope="col" class="px-6 py-4 font-semibold">Module</th>
                                <th scope="col" class="px-6 py-4 font-semibold">Action Detail</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @forelse($systemLogs as $log)
                                @php
                                    $actorName = $log->causer?->name ?? data_get($log->properties, 'actor_name', 'System / Guest');
                                    $actorRole = strtolower(trim((string) ($log->causer?->role ?? data_get($log->properties, 'actor_role', 'system'))));
                                    $module = data_get($log->properties, 'module');
                                    $roleStyles = match ($actorRole) {
                                        'admin' => 'bg-purple-50 text-purple-700 border-purple-100',
                                        'staff' => 'bg-blue-50 text-blue-700 border-blue-100',
                                        default => 'bg-gray-50 text-gray-600 border-gray-200',
                                    };
                                @endphp
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="px-6 py-4 whitespace-nowrap text-xs text-gray-500">
                                        {{ $log->created_at->format('M d, Y') }} <br>
                                        <span class="text-gray-400">{{ $log->created_at->format('h:i A') }}</span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-xs">
                                        <div class="font-medium text-navy-700 security-actor-name" title="{{ $actorName }}">
                                            <i class="fa-solid {{ $actorRole === 'system' ? 'fa-desktop' : 'fa-user-tie' }} mr-1 text-gray-400"></i>
                                            {{ $actorName }}
                                        </div>
                                        <span class="inline-flex mt-1 px-1.5 py-0.5 rounded border text-[10px] font-bold uppercase tracking-wide {{ $roleStyles }}">{{ $actorRole }}</span>
                                    </td>
                                    <td class="security-module-cell">
                                        @if($module)
                                            <span class="security-module bg-navy-50 text-navy-700">{{ $module }}</span>
                                        @else
                                            <span class="security-module bg-gray-50 text-gray-600">General / Legacy</span>
                                        @endif
                                    </td>
                                    <td class="security-action-detail {{ \Illuminate\Support\Str::length($log->description) > 180 ? 'security-action-detail-long' : (\Illuminate\Support\Str::length($log->description) > 70 ? 'security-action-detail-medium' : '') }} px-6 py-4 text-sm text-gray-800 leading-relaxed" title="{{ $log->description }}">
                                        <div class="security-action-text">
                                        @if(str_contains(strtolower($log->description), 'alert') || str_contains(strtolower($log->description), 'blocked') || str_contains(strtolower($log->description), 'failed') || str_contains(strtolower($log->description), 'revoked'))
                                            <span class="text-red-600 font-medium"><i class="fa-solid fa-shield-halved mr-1 text-xs"></i> {{ $log->description }}</span>
                                        @elseif(str_contains(strtolower($log->description), 'request') || str_contains(strtolower($log->description), 'pending'))
                                            <span class="text-orange-600 font-medium"><i class="fa-solid fa-bell mr-1 text-xs"></i> {{ $log->description }}</span>
                                        @else
                                            {{ $log->description }}
                                        @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr class="security-empty-row">
                                    <td colspan="4" class="px-6 py-12 text-center text-gray-400 text-sm font-medium border-t border-gray-50">
                                        {{ $hasAuditFilters ? 'No matching records.' : 'No system logs recorded yet.' }}
                                    </td>
                                </tr>
                            @endforelse
                            @if($systemLogs->count() > 0)
                                @for($slot = $systemLogs->count(); $slot < $systemLogs->perPage(); $slot++)
                                    <tr class="security-placeholder-row" aria-hidden="true"><td colspan="4">&nbsp;</td></tr>
                                @endfor
                            @endif
                        </tbody>
                    </table>
                </div>
                {{ $systemLogs->links('admin.partials.audit-pagination') }}
                </div>
            </div>
        </div>

    </div>
</div>

<!-- REVOKE ACCESS CONFIRMATION CARD -->
<div id="revokeAccessModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center p-4 opacity-0 transition-opacity duration-200" role="dialog" aria-modal="true" aria-labelledby="revokeModalTitle" onclick="handleRevokeBackdrop(event)">
    <div id="revokeModalCard" class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden transform scale-95 transition-transform duration-200">
        <div class="bg-orange-50 border-b border-orange-100 px-6 py-5 flex items-start gap-4">
            <div class="w-11 h-11 rounded-full bg-orange-100 text-orange-600 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-user-lock text-lg"></i>
            </div>
            <div class="flex-1">
                <h2 id="revokeModalTitle" class="text-lg font-bold text-gray-800">Revoke system access?</h2>
                <p class="text-sm text-gray-500 mt-1">This action takes effect immediately.</p>
            </div>
            <button type="button" onclick="closeRevokeModal()" class="text-gray-400 hover:text-gray-600 transition-colors" aria-label="Close confirmation">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        <div class="px-6 py-5">
            <p class="text-sm text-gray-600 leading-relaxed">
                Are you sure you want to revoke system access for <span id="revokeStaffName" class="font-bold text-gray-800"></span>?
                They will be logged out immediately and moved to Revoked Accounts.
            </p>
        </div>

        <div class="px-6 pb-6 flex justify-end gap-3">
            <button type="button" onclick="closeRevokeModal()" class="px-4 py-2.5 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                Cancel
            </button>
            <form id="revokeAccessForm" method="POST">
                @csrf
                <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-orange-600 rounded-lg hover:bg-orange-700 transition-colors flex items-center gap-2 shadow-sm">
                    <i class="fa-solid fa-ban"></i> Revoke Access
                </button>
            </form>
        </div>
    </div>
</div>

<!-- REVOKED ACCOUNT DELETION CONFIRMATION -->
<div id="deleteAccountModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center p-4" role="alertdialog" aria-modal="true" aria-labelledby="deleteAccountTitle" aria-describedby="deleteAccountWarning">
    <div class="bg-white dark:bg-[#1b1d22] rounded-2xl w-full max-w-md shadow-2xl overflow-hidden border border-gray-100 dark:border-gray-700">
        <div class="bg-navy-900 px-6 py-5 flex items-start justify-between gap-4 text-white">
            <div>
                <h2 id="deleteAccountTitle" class="text-lg font-bold">Delete account?</h2>
                <p class="text-sm text-blue-100 mt-1">Confirm permanent removal.</p>
            </div>
            <button type="button" data-close-delete-account class="text-blue-100 hover:text-white" aria-label="Close delete confirmation"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="px-6 py-5">
            <p class="text-sm text-gray-700 dark:text-gray-200">Delete the revoked account for <strong id="deleteAccountName" class="font-bold text-navy-900 dark:text-white"></strong>?</p>
            <p id="deleteAccountWarning" class="mt-3 text-sm text-red-700 dark:text-red-300">This permanently deletes the account and cannot be undone.</p>
        </div>
        <div class="px-6 pb-6 flex justify-end gap-3">
            <button type="button" id="cancelDeleteAccount" data-close-delete-account class="px-4 py-2.5 text-sm font-medium text-gray-600 dark:text-gray-200 bg-gray-100 dark:bg-gray-700 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600">Cancel</button>
            <button type="button" id="confirmDeleteAccount" class="px-4 py-2.5 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700">Delete Account</button>
        </div>
    </div>
</div>

<!-- REVOKED ACCOUNT RESTORATION CONFIRMATION -->
<div id="restoreAccountModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden z-50 flex items-center justify-center p-4" role="alertdialog" aria-modal="true" aria-labelledby="restoreAccountTitle" aria-describedby="restoreAccountMessage">
    <div class="bg-white dark:bg-[#1b1d22] rounded-2xl w-full max-w-md shadow-2xl overflow-hidden border border-gray-100 dark:border-gray-700">
        <div class="bg-navy-900 px-6 py-5 flex items-start justify-between gap-4 text-white">
            <div>
                <h2 id="restoreAccountTitle" class="text-lg font-bold">Restore access?</h2>
                <p class="text-sm text-blue-100 mt-1">Confirm staff access restoration.</p>
            </div>
            <button type="button" data-close-restore-account class="text-blue-100 hover:text-white" aria-label="Close restore confirmation"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="px-6 py-5">
            <p id="restoreAccountMessage" class="text-sm text-gray-700 dark:text-gray-200">Restore system access for <strong id="restoreAccountName" class="font-bold text-navy-900 dark:text-white"></strong>?</p>
            <p class="mt-3 text-sm text-green-700 dark:text-green-300">This account will be able to sign in again.</p>
        </div>
        <div class="px-6 pb-6 flex justify-end gap-3">
            <button type="button" id="cancelRestoreAccount" data-close-restore-account class="px-4 py-2.5 text-sm font-medium text-gray-600 dark:text-gray-200 bg-gray-100 dark:bg-gray-700 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600">Cancel</button>
            <button type="button" id="confirmRestoreAccount" class="px-4 py-2.5 text-sm font-medium text-white bg-green-600 rounded-lg hover:bg-green-700">Restore Access</button>
        </div>
    </div>
</div>

<script>
    function switchAccountTab(tabName) {
        document.querySelectorAll('.account-tab').forEach(tab => {
            const isActive = tab.dataset.tab === tabName;
            tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
            tab.classList.toggle('bg-white', isActive);
            tab.classList.toggle('text-navy-700', isActive);
            tab.classList.toggle('shadow-sm', isActive);
            tab.classList.toggle('text-gray-500', !isActive);
        });

        document.querySelectorAll('.account-panel').forEach(panel => {
            panel.classList.toggle('hidden', panel.dataset.panel !== tabName);
        });

        document.querySelectorAll('.action-dropdown[open]').forEach(menu => menu.removeAttribute('open'));
    }

    const revokeModal = document.getElementById('revokeAccessModal');
    const revokeModalCard = document.getElementById('revokeModalCard');
    const revokeAccessForm = document.getElementById('revokeAccessForm');
    const revokeStaffName = document.getElementById('revokeStaffName');

    function openRevokeModal(button) {
        document.querySelectorAll('.action-dropdown[open]').forEach(menu => menu.removeAttribute('open'));
        revokeAccessForm.action = button.dataset.revokeAction;
        revokeStaffName.textContent = button.dataset.staffName;
        revokeModal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');

        requestAnimationFrame(() => {
            revokeModal.classList.remove('opacity-0');
            revokeModalCard.classList.remove('scale-95');
        });
    }

    function closeRevokeModal() {
        revokeModal.classList.add('opacity-0');
        revokeModalCard.classList.add('scale-95');
        document.body.classList.remove('overflow-hidden');

        setTimeout(() => revokeModal.classList.add('hidden'), 200);
    }

    function handleRevokeBackdrop(event) {
        if (event.target === revokeModal) {
            closeRevokeModal();
        }
    }

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !revokeModal.classList.contains('hidden')) {
            closeRevokeModal();
        }
    });

    const deleteAccountModal = document.getElementById('deleteAccountModal');
    const confirmDeleteAccount = document.getElementById('confirmDeleteAccount');
    let pendingDeleteForm = null;
    let deleteAccountTrigger = null;

    function closeDeleteAccountModal() {
        deleteAccountModal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
        pendingDeleteForm = null;
        confirmDeleteAccount.disabled = false;
        deleteAccountTrigger?.focus({preventScroll: true});
        deleteAccountTrigger = null;
    }

    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-delete-account]');
        if (!trigger) return;
        pendingDeleteForm = trigger.closest('form');
        const dropdown = trigger.closest('.action-dropdown');
        deleteAccountTrigger = dropdown?.querySelector('summary') || trigger;
        document.getElementById('deleteAccountName').textContent = trigger.dataset.accountName;
        dropdown?.removeAttribute('open');
        deleteAccountModal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
        document.getElementById('cancelDeleteAccount').focus({preventScroll: true});
    });
    deleteAccountModal.addEventListener('click', event => {
        if (event.target === deleteAccountModal || event.target.closest('[data-close-delete-account]')) closeDeleteAccountModal();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !deleteAccountModal.classList.contains('hidden')) closeDeleteAccountModal();
    });
    confirmDeleteAccount.addEventListener('click', () => {
        if (!pendingDeleteForm?.isConnected || confirmDeleteAccount.disabled) return;
        confirmDeleteAccount.disabled = true;
        pendingDeleteForm.requestSubmit();
    });

    const restoreAccountModal = document.getElementById('restoreAccountModal');
    const confirmRestoreAccount = document.getElementById('confirmRestoreAccount');
    let pendingRestoreForm = null;
    let restoreAccountTrigger = null;

    function closeRestoreAccountModal() {
        restoreAccountModal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
        pendingRestoreForm = null;
        confirmRestoreAccount.disabled = false;
        restoreAccountTrigger?.focus({preventScroll: true});
        restoreAccountTrigger = null;
    }

    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-restore-account]');
        if (!trigger) return;
        pendingRestoreForm = trigger.closest('form');
        const dropdown = trigger.closest('.action-dropdown');
        restoreAccountTrigger = dropdown?.querySelector('summary') || trigger;
        document.getElementById('restoreAccountName').textContent = trigger.dataset.accountName;
        dropdown?.removeAttribute('open');
        restoreAccountModal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
        document.getElementById('cancelRestoreAccount').focus({preventScroll: true});
    });
    restoreAccountModal.addEventListener('click', event => {
        if (event.target === restoreAccountModal || event.target.closest('[data-close-restore-account]')) closeRestoreAccountModal();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !restoreAccountModal.classList.contains('hidden')) closeRestoreAccountModal();
    });
    confirmRestoreAccount.addEventListener('click', () => {
        if (!pendingRestoreForm?.isConnected || confirmRestoreAccount.disabled) return;
        confirmRestoreAccount.disabled = true;
        pendingRestoreForm.requestSubmit();
    });

    document.addEventListener('click', event => {
        document.querySelectorAll('.action-dropdown[open]').forEach(menu => {
            if (!menu.contains(event.target)) {
                menu.removeAttribute('open');
            }
        });
    });

    const auditFilterForm = document.getElementById('auditFilterForm');

    if (auditFilterForm) {
        let searchTimer;
        let pendingRequest;
        let requestVersion = 0;
        let failedRequest;
        const auditSearch = document.getElementById('audit-search');
        const results = document.getElementById('auditResults');
        const status = document.getElementById('auditStatus');
        const error = document.getElementById('auditError');
        const reset = document.getElementById('auditReset');
        const auditPath = new URL(auditFilterForm.action).pathname;

        function cancelAuditRequest() {
            requestVersion++;
            pendingRequest?.abort();
            pendingRequest = null;
            results.setAttribute('aria-busy', 'false');
            status.textContent = 'Filters update automatically.';
        }

        async function loadAuditPage(target, pushHistory = true, focusDirection = null, syncFilters = false) {
            const url = new URL(target, location.href);
            if (url.origin !== location.origin || url.pathname !== auditPath) return;
            cancelAuditRequest();
            const version = requestVersion;
            const controller = new AbortController();
            pendingRequest = controller;
            failedRequest = {url: url.href, pushHistory, focusDirection, syncFilters};
            results.setAttribute('aria-busy', 'true');
            error.hidden = true;
            status.textContent = 'Loading activity\u2026';
            const timeout = setTimeout(() => controller.abort(), 15000);
            try {
                const response = await fetch(url.href, {
                    credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                    headers: {'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest'},
                });
                if (!response.ok || response.redirected) throw new Error('Activity request failed.');
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                if (version !== requestVersion) return;
                const updated = page.getElementById('auditResults');
                const count = page.querySelector('.security-action-count');
                if (!updated || !count || !updated.querySelector('.security-pagination')) throw new Error('Activity unavailable.');

                // Import only server-rendered records; never execute returned page scripts.
                results.replaceChildren(...Array.from(updated.childNodes, node => document.importNode(node, true)));
                document.querySelector('.security-action-count').textContent = count.textContent;
                reset.hidden = page.getElementById('auditReset').hidden;
                if (pushHistory && url.href !== location.href) history.pushState(null, '', url);
                if (!pushHistory || syncFilters) {
                    for (const field of auditFilterForm.querySelectorAll('[name]')) field.value = url.searchParams.get(field.name) || '';
                }
                status.textContent = results.querySelector('.security-pagination > p').textContent + ' loaded.';
                failedRequest = null;
                if (focusDirection) {
                    const focusTarget = results.querySelector('a[rel="' + focusDirection + '"]') || results.querySelector('.security-pagination');
                    focusTarget.focus({preventScroll: true});
                }
            } catch (failure) {
                if (version !== requestVersion) return;
                error.hidden = false;
                status.textContent = 'Activity update failed.';
            } finally {
                clearTimeout(timeout);
                if (version === requestVersion) {
                    pendingRequest = null;
                    results.setAttribute('aria-busy', 'false');
                }
            }
        }

        results.addEventListener('click', event => {
            const link = event.target.closest('.security-pagination a');
            if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (searchTimer) { auditFilterForm.requestSubmit(); return; }
            loadAuditPage(link.href, true, link.rel);
        });

        auditFilterForm.addEventListener('submit', event => {
            event.preventDefault();
            clearTimeout(searchTimer);
            searchTimer = null;
            const url = new URL(auditFilterForm.action);
            url.search = new URLSearchParams(new FormData(auditFilterForm)).toString();
            loadAuditPage(url);
        });

        reset.addEventListener('click', event => {
            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            clearTimeout(searchTimer);
            searchTimer = null;
            loadAuditPage(reset.href, true, null, true);
        });

        document.getElementById('auditRetry').addEventListener('click', () => {
            if (failedRequest) loadAuditPage(failedRequest.url, failedRequest.pushHistory, failedRequest.focusDirection, failedRequest.syncFilters);
        });

        window.addEventListener('popstate', () => {
            clearTimeout(searchTimer);
            searchTimer = null;
            loadAuditPage(location.href, false);
        });

        auditFilterForm.querySelectorAll('select').forEach(select => {
            select.addEventListener('change', () => auditFilterForm.requestSubmit());
        });

        auditSearch?.addEventListener('input', () => {
            cancelAuditRequest();
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => auditFilterForm.requestSubmit(), 250);
        });
        document.getElementById('auditClearSearch')?.addEventListener('click', () => {
            auditSearch.value = '';
            auditSearch.focus();
            auditFilterForm.requestSubmit();
        });
    }
</script>
@endsection
