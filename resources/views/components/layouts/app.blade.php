@php
    use App\Models\Branch;
    use App\Models\Vehicle;
    use App\Models\WorkshopNotification;
    use App\Support\TenantContext;
    use Illuminate\Support\Facades\Schema;

    $ctx = app(TenantContext::class);
    $currentUser = auth()->user();
    $currentTenant = $ctx->tenant();
    $activeBranch = $ctx->branch();
    $isSuperAdmin = $currentUser?->isSuperAdmin() ?? false;

    $accessibleBranches = collect();
    $odometerWarningCount = 0;
    $unreadNotificationCount = 0;

    if ($currentUser && !$isSuperAdmin && $currentTenant) {
        $accessibleBranches = $currentUser->isOwner()
            ? Branch::query()->where('status', 'active')->orderByDesc('is_default')->orderBy('name')->get()
            : $currentUser->branches()->where('branches.tenant_id', $currentTenant->id)->where('branches.status', 'active')->orderBy('branches.name')->get();

        if ($currentUser->hasPermissionTo('vehicles.view')) {
            $odometerWarningCount = Vehicle::query()->where('odometer_needs_verification', true)->count();
        }

        if ($currentUser->hasPermissionTo('notifications.view') && Schema::hasTable('notifications')) {
            $notifQ = WorkshopNotification::query()->whereNull('read_at');
            if ($currentUser->isCustomer()) {
                $notifQ->where(function ($q) use ($currentUser): void {
                    $q->where('recipient_user_id', $currentUser->id);
                    if ($currentUser->customer_id) {
                        $q->orWhere('customer_id', $currentUser->customer_id);
                    }
                });
            } elseif ($currentUser->isFleetManager()) {
                $notifQ->where('recipient_user_id', $currentUser->id);
            }
            $unreadNotificationCount = $notifQ->count();
        }
    }
@endphp
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Ruang Kerja' }} — {{ $currentTenant?->name ?? config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak]{display:none !important;}</style>
</head>
<body class="ios-mesh-bg min-h-full font-sans text-slate-900 antialiased" x-data="{ sidebarOpen: false }">
    <div class="flex min-h-screen">
        <!-- Mobile Frosted Backdrop -->
        <div x-show="sidebarOpen" x-cloak x-on:click="sidebarOpen = false" class="fixed inset-0 z-30 bg-slate-900/25 backdrop-blur-sm lg:hidden"></div>

        <!-- Sidebar Navigation: iPhone / iPadOS Liquid Glass -->
        <aside
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
            class="ios-glass-sidebar fixed inset-y-0 left-0 z-40 flex w-64 flex-col text-slate-700 transition-transform duration-200 lg:static lg:inset-auto"
        >
            <div class="flex h-16 items-center gap-3 border-b border-white/75 px-5">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 font-bold text-white shadow-[0_6px_16px_rgba(37,99,235,0.35),inset_0_1px_0_rgba(255,255,255,0.45)]">
                    BM
                </div>
                <div class="min-w-0">
                    <div class="truncate text-sm font-bold tracking-tight text-slate-900">
                        {{ $isSuperAdmin ? 'BMS Platform Admin' : ($currentTenant?->name ?? 'Bengkel SaaS') }}
                    </div>
                    <div class="truncate text-[11px] font-medium text-slate-500">
                        {{ $currentUser?->primaryRole()?->name ?? 'Pengguna' }}
                    </div>
                </div>
            </div>

            <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4 text-sm">
                @php
                    $navLinkClass = fn (bool $active) => $active
                        ? 'flex items-center gap-2.5 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-3.5 py-2 font-semibold text-white shadow-[0_6px_18px_-4px_rgba(37,99,235,0.45),inset_0_1px_0_rgba(255,255,255,0.35)]'
                        : 'flex items-center gap-2.5 rounded-xl px-3.5 py-2 font-medium text-slate-700 hover:bg-white/70 hover:text-slate-950 transition-all';
                @endphp

                @if ($isSuperAdmin)
                    <div class="px-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Platform SaaS</div>
                    <a href="{{ route('platform.dashboard') }}" class="{{ $navLinkClass(request()->routeIs('platform.dashboard')) }}">
                        <span>Dashboard Platform</span>
                    </a>
                    <a href="{{ route('platform.tenants.index') }}" class="{{ $navLinkClass(request()->routeIs('platform.tenants.*')) }}">
                        <span>Kelola Tenant</span>
                    </a>
                    <a href="{{ route('platform.plans.index') }}" class="{{ $navLinkClass(request()->routeIs('platform.plans.*')) }}">
                        <span>Paket Langganan</span>
                    </a>
                    <a href="{{ route('platform.audit-logs.index') }}" class="{{ $navLinkClass(request()->routeIs('platform.audit-logs.*')) }}">
                        <span>Audit Log Platform</span>
                    </a>
                    <a href="{{ route('platform.monitoring.index') }}" class="{{ $navLinkClass(request()->routeIs('platform.monitoring.*')) }}">
                        <span>Monitoring & Kesehatan</span>
                    </a>
                @else
                    <div class="px-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Operasional Harian</div>
                    <a href="{{ route('dashboard') }}" class="{{ $navLinkClass(request()->routeIs('dashboard')) }}">
                        <span>Dashboard</span>
                    </a>

                    @if ($currentUser->hasPermissionTo('bookings.view') || $currentUser->isCustomer() || $currentUser->isFleetManager())
                        <a href="{{ route('bookings.index') }}" class="{{ $navLinkClass(request()->routeIs('bookings.*')) }}">
                            <span>Booking</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('booking_payments.view'))
                        <a href="{{ route('booking-payments.index') }}" class="{{ $navLinkClass(request()->routeIs('booking-payments.*')) }}">
                            <span>DP & Verifikasi Bayar</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('checkins.view'))
                        <a href="{{ route('checkins.index') }}" class="{{ $navLinkClass(request()->routeIs('checkins.*')) }}">
                            <span>Check-in Kendaraan</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('work_orders.view') || $currentUser->isCustomer() || $currentUser->isFleetManager())
                        <a href="{{ route('work-orders.index') }}" class="{{ $navLinkClass(request()->routeIs('work-orders.*')) }}">
                            <span>Work Order</span>
                        </a>
                        <a href="{{ route('warranties.index') }}" class="{{ $navLinkClass(request()->routeIs('warranties.*') || request()->routeIs('warranty-claims.*')) }}">
                            <span>Garansi Servis</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('mechanic_tasks.view'))
                        <a href="{{ route('mechanic-tasks.index') }}" class="{{ $navLinkClass(request()->routeIs('mechanic-tasks.*')) }}">
                            <span>Tugas Mekanik</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('spareparts.view'))
                        <a href="{{ route('inventory.index') }}" class="{{ $navLinkClass(request()->routeIs('inventory.*')) }}">
                            <span>Suku Cadang & Stok</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('purchasing.view'))
                        <a href="{{ route('purchasing.index') }}" class="{{ $navLinkClass(request()->routeIs('purchasing.*')) }}">
                            <span>Pembelian (PO & GRN)</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('invoices.view') || $currentUser->isCustomer() || $currentUser->isFleetManager())
                        <a href="{{ route('invoices.index') }}" class="{{ $navLinkClass(request()->routeIs('invoices.*')) }}">
                            <span>Invoice & Kasir</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('notifications.view'))
                        <a href="{{ route('notifications.index') }}" class="justify-between {{ $navLinkClass(request()->routeIs('notifications.*')) }}">
                            <span>Notifikasi & WA</span>
                            @if ($unreadNotificationCount > 0)
                                <span class="rounded-full bg-blue-600 px-2 py-0.5 text-[10px] font-bold text-white shadow-xs">{{ $unreadNotificationCount }}</span>
                            @endif
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('reports.view'))
                        <a href="{{ route('reports.index') }}" class="{{ $navLinkClass(request()->routeIs('reports.*')) }}">
                            <span>Laporan Operasional</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('tenant_profile.view') || $currentUser->hasPermissionTo('branches.view') || $currentUser->hasPermissionTo('users.view') || $currentUser->hasPermissionTo('roles.view'))
                        <div class="mt-4 px-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Manajemen Bengkel</div>
                    @endif

                    @if ($currentUser->hasPermissionTo('tenant_profile.view'))
                        <a href="{{ route('workshop.profile') }}" class="{{ $navLinkClass(request()->routeIs('workshop.profile*')) }}">
                            <span>Data Bengkel</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('branches.view'))
                        <a href="{{ route('branches.index') }}" class="{{ $navLinkClass(request()->routeIs('branches.*')) }}">
                            <span>Cabang</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('users.view'))
                        <a href="{{ route('users.index') }}" class="{{ $navLinkClass(request()->routeIs('users.*')) }}">
                            <span>Pengguna</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('roles.view'))
                        <a href="{{ route('roles.index') }}" class="{{ $navLinkClass(request()->routeIs('roles.*')) }}">
                            <span>Role & Permission</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('customers.view') || $currentUser->isCustomer() || $currentUser->isFleetManager())
                        <div class="mt-4 px-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Master Operasional</div>
                    @endif

                    @if ($currentUser->hasPermissionTo('customers.view'))
                        <a href="{{ route('customers.index') }}" class="{{ $navLinkClass(request()->routeIs('customers.*')) }}">
                            <span>Pelanggan</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('fleet.view') || $currentUser->isFleetManager())
                        <a href="{{ route('fleet-companies.index') }}" class="{{ $navLinkClass(request()->routeIs('fleet-companies.*')) }}">
                            <span>Perusahaan Armada</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('vehicles.view') || $currentUser->isCustomer() || $currentUser->isFleetManager())
                        <a href="{{ route('vehicles.index') }}" class="justify-between {{ $navLinkClass(request()->routeIs('vehicles.*')) }}">
                            <span>Kendaraan</span>
                            @if ($odometerWarningCount > 0)
                                <span class="rounded-full bg-amber-400 px-2 py-0.5 text-[10px] font-bold text-slate-950 shadow-xs">{{ $odometerWarningCount }}</span>
                            @endif
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('vehicle_types.view'))
                        <a href="{{ route('vehicle-types.index') }}" class="{{ $navLinkClass(request()->routeIs('vehicle_types.*') || request()->routeIs('vehicle-types.*')) }}">
                            <span>Jenis Kendaraan</span>
                        </a>
                    @endif

                    <div class="mt-4 px-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Sistem & Keamanan</div>

                    @if ($currentUser->hasPermissionTo('integrations.view'))
                        <a href="{{ route('integrations.index') }}" class="{{ $navLinkClass(request()->routeIs('integrations.*')) }}">
                            <span>Monitoring Integrasi</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('subscriptions.view'))
                        <a href="{{ route('subscription.show') }}" class="{{ $navLinkClass(request()->routeIs('subscription.*')) }}">
                            <span>Langganan</span>
                        </a>
                    @endif

                    @if ($currentUser->hasPermissionTo('audit_logs.view'))
                        <a href="{{ route('audit-logs.index') }}" class="{{ $navLinkClass(request()->routeIs('audit-logs.*')) }}">
                            <span>Audit Log</span>
                        </a>
                    @endif
                @endif

                <a href="{{ route('account.settings') }}" class="{{ $navLinkClass(request()->routeIs('account.*')) }}">
                    <span>Pengaturan</span>
                </a>
            </nav>

            <div class="m-3 rounded-2xl border border-white/80 bg-white/60 p-3.5 text-xs backdrop-blur-md shadow-xs">
                <div class="truncate font-semibold text-slate-900">{{ $currentUser?->name }}</div>
                <div class="truncate text-slate-500">{{ $currentUser?->email }}</div>
            </div>
        </aside>

        <!-- Main Workspace Column -->
        <div class="flex flex-1 flex-col min-w-0">
            <!-- Topbar: Translucent iOS Navigation Bar -->
            <header class="ios-glass-topbar sticky top-0 z-20 flex h-16 items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <div class="flex items-center gap-3 flex-1">
                    <button type="button" x-on:click="sidebarOpen = true" class="bms-btn-secondary !p-2 lg:hidden">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>

                    @if (!$isSuperAdmin)
                        <form action="{{ route('global.search') }}" method="GET" class="w-full max-w-md">
                            <input
                                type="search"
                                name="q"
                                value="{{ request()->routeIs('global.search') ? request('q') : '' }}"
                                placeholder="Cari plat nomor, VIN, nama, atau telepon..."
                                class="w-full rounded-full border border-white/90 bg-white/75 px-4 py-1.5 text-sm text-slate-800 placeholder:text-slate-400 backdrop-blur-md shadow-[inset_0_1px_2px_rgba(15,23,42,0.05),0_0_0_1px_rgba(15,23,42,0.05)] focus:border-blue-500 focus:bg-white/95 focus:outline-none focus:ring-4 focus:ring-blue-500/15"
                            >
                        </form>
                    @else
                        <span class="inline-flex items-center rounded-full border border-blue-200/80 bg-blue-50/80 px-3 py-1 text-xs font-semibold text-blue-700 backdrop-blur-md">
                            Mode Super Admin Platform (Global Scope)
                        </span>
                    @endif
                </div>

                <div class="flex items-center gap-3">
                    @if (!$isSuperAdmin && $currentTenant)
                        <div class="hidden md:flex items-center gap-2 border-r border-slate-200/70 pr-3">
                            <span class="text-xs font-semibold text-slate-600">{{ $currentTenant->code }}</span>
                            <x-ui.badge :variant="$currentTenant->currentSubscription?->status ?? $currentTenant->status">
                                {{ strtoupper($currentTenant->currentSubscription?->status ?? $currentTenant->status) }}
                            </x-ui.badge>
                        </div>

                        @if ($accessibleBranches->isNotEmpty())
                            <form action="{{ route('active-branch.switch') }}" method="POST" class="flex items-center">
                                @csrf
                                <select
                                    name="branch_id"
                                    onchange="this.form.submit()"
                                    aria-label="Pilih cabang aktif"
                                    class="rounded-full border border-white/90 bg-white/78 px-3.5 py-1.5 text-xs font-semibold text-slate-700 backdrop-blur-md shadow-[0_2px_8px_-2px_rgba(15,23,42,0.06),0_0_0_1px_rgba(15,23,42,0.05)] focus:border-blue-500 focus:outline-none"
                                >
                                    @foreach ($accessibleBranches as $branchOption)
                                        <option value="{{ $branchOption->id }}" @selected($activeBranch && $activeBranch->id === $branchOption->id)>
                                            Cabang: {{ $branchOption->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </form>
                        @endif

                        <!-- Notification Indicator -->
                        @php $totalTopBadge = $unreadNotificationCount + $odometerWarningCount; @endphp
                        <a href="{{ $currentUser->hasPermissionTo('notifications.view') ? route('notifications.index') : route('vehicles.index') }}" title="Pusat Notifikasi & Peringatan Sistem" class="relative rounded-full border border-white/90 bg-white/78 p-2 text-slate-600 backdrop-blur-md shadow-xs hover:bg-white">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                            </svg>
                            @if ($totalTopBadge > 0)
                                <span class="absolute -right-1 -top-1 flex h-4 w-4 items-center justify-center rounded-full bg-blue-600 text-[10px] font-bold text-white">{{ $totalTopBadge }}</span>
                            @endif
                        </a>
                    @endif

                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="rounded-full border border-white/90 bg-white/78 px-3.5 py-1.5 text-xs font-semibold text-slate-700 backdrop-blur-md shadow-xs hover:bg-rose-50/90 hover:text-rose-700 hover:border-rose-200 transition-colors cursor-pointer">
                            Keluar
                        </button>
                    </form>
                </div>
            </header>

            @if (!$isSuperAdmin && $currentTenant && !$currentTenant->allowsWriteOperations())
                <div class="border-b border-amber-200/80 bg-amber-50/85 px-4 py-2.5 text-xs font-medium text-amber-900 backdrop-blur-md sm:px-6 lg:px-8">
                    Perhatian: Masa langganan atau trial bengkel Anda telah berakhir/belum aktif. Penambahan atau perubahan data baru dibatasi (Mode Baca & Ekspor Data Historis Aktif).
                </div>
            @endif

            <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
                @if (session('status'))
                    <div class="mb-5 rounded-2xl border border-emerald-200/90 bg-emerald-50/80 px-4 py-3 text-sm font-medium text-emerald-900 backdrop-blur-xl shadow-xs">
                        {{ session('status') }}
                        @if (session('invitation_link'))
                            <div class="mt-1.5 text-xs font-normal text-emerald-900">
                                Tautan Undangan (Mode Pengembangan): <a href="{{ session('invitation_link') }}" class="underline font-semibold">{{ session('invitation_link') }}</a>
                            </div>
                        @endif
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-5 rounded-2xl border border-rose-200/90 bg-rose-50/80 px-4 py-3 text-sm text-rose-900 backdrop-blur-xl shadow-xs">
                        <div class="font-semibold">Terdapat kesalahan validasi:</div>
                        <ul class="mt-1 list-disc pl-5 text-xs space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{ $slot }}
            </main>
        </div>
    </div>
</body>
</html>
