@php use App\Support\Format; @endphp
<x-layouts.app :title="'Detail Tenant: '.$tenant->name">
    <x-ui.breadcrumb :items="[
        ['label' => 'Platform', 'url' => route('platform.dashboard')],
        ['label' => 'Kelola Tenant', 'url' => route('platform.tenants.index')],
        ['label' => $tenant->name],
    ]" />

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex items-center gap-3">
                <h1 class="text-xl font-bold text-slate-900">{{ $tenant->name }}</h1>
                <x-ui.badge :variant="$tenant->status">{{ $tenant->statusEnum()->label() }}</x-ui.badge>
            </div>
            <p class="mt-1 text-sm text-slate-500">{{ $tenant->business_name }} • Kode: {{ $tenant->code }} • Slug: {{ $tenant->slug }}</p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($tenant->status !== 'active')
                <form method="POST" action="{{ route('platform.tenants.activate', $tenant) }}" class="flex items-center gap-2">
                    @csrf
                    <input type="hidden" name="purpose" value="Aktivasi operasional tenant oleh Super Admin">
                    <button type="submit" class="bms-btn-primary">Aktifkan Tenant</button>
                </form>
            @endif

            @if ($tenant->status !== 'suspended')
                <form method="POST" action="{{ route('platform.tenants.suspend', $tenant) }}" data-confirm="Tangguhkan (suspend) akses tenant ini?">
                    @csrf
                    <input type="hidden" name="purpose" value="Penangguhan sementara akses tenant oleh Super Admin">
                    <button type="submit" class="bms-btn-danger">Suspend Tenant</button>
                </form>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-4 mb-6">
        <x-ui.stat-card label="Jumlah Cabang" :value="$tenant->branches->count()" tone="indigo" />
        <x-ui.stat-card label="Total Pengguna" :value="$tenant->users_count" tone="sky" />
        <x-ui.stat-card label="Agregat Pelanggan" :value="$tenant->customers_count" tone="emerald" hint="Hanya angka agregat (data terisolasi)" />
        <x-ui.stat-card label="Agregat Kendaraan" :value="$tenant->vehicles_count" tone="amber" hint="Hanya angka agregat (data terisolasi)" />
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <!-- Subscription Management -->
        <div class="bms-card p-6 lg:col-span-2 space-y-5">
            <h2 class="text-base font-semibold text-slate-900">Aktivasi & Pengelolaan Subscription Manual</h2>

            @if ($tenant->currentSubscription)
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs space-y-1">
                    <div class="flex items-center justify-between">
                        <span class="font-semibold text-slate-900">Paket Saat Ini: {{ $tenant->currentSubscription->plan?->name }}</span>
                        <x-ui.badge :variant="$tenant->currentSubscription->status">{{ strtoupper($tenant->currentSubscription->status) }}</x-ui.badge>
                    </div>
                    <div class="text-slate-600">Batas Cabang: {{ $tenant->currentSubscription->max_branches_snapshot }} cabang • Harga: {{ Format::rupiah($tenant->currentSubscription->price_snapshot) }}</div>
                    <div class="text-slate-600">Periode: {{ Format::tanggal($tenant->currentSubscription->starts_at) }} s.d. {{ Format::tanggal($tenant->currentSubscription->ends_at) }}</div>
                </div>
            @endif

            <form method="POST" action="{{ route('platform.tenants.subscriptions.update', $tenant) }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="bms-label">Pilih Paket Langganan *</label>
                        <select name="subscription_plan_id" class="bms-select">
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}" @selected($tenant->currentSubscription?->subscription_plan_id === $plan->id)>
                                    {{ $plan->name }} ({{ Format::rupiah($plan->price) }} / {{ $plan->max_branches }} cabang)
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Status Langganan *</label>
                        <select name="status" class="bms-select">
                            @foreach (['active' => 'Aktif (Lunas Manual)', 'trial' => 'Masa Trial', 'past_due' => 'Menunggak (Past Due)', 'expired' => 'Kedaluwarsa (Read-Only)', 'cancelled' => 'Dibatalkan'] as $st => $label)
                                <option value="{{ $st }}" @selected($tenant->currentSubscription?->status === $st)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Durasi Aktivasi (Bulan)</label>
                        <x-ui.number-input name="duration_months" value="1" suffix="bulan" />
                    </div>
                    <div>
                        <label class="bms-label">Override Kuota Cabang (Opsional)</label>
                        <x-ui.number-input name="max_branches_override" :value="$tenant->currentSubscription?->max_branches_snapshot" suffix="cabang" />
                    </div>
                </div>
                <div>
                    <label class="bms-label">Alasan / Tujuan Audit Platform *</label>
                    <input type="text" name="purpose" required value="Verifikasi pembayaran manual & pembaruan status langganan" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Catatan Internal</label>
                    <input type="text" name="notes" class="bms-input" placeholder="Nomor referensi bukti transfer / catatan aktivasi">
                </div>
                <button type="submit" class="bms-btn-primary">Simpan & Perbarui Subscription</button>
            </form>
        </div>

        <!-- Daftar Cabang Tenant -->
        <div class="bms-card p-6">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Daftar Cabang & Status Item</h2>
            <div class="space-y-3">
                @foreach ($tenant->branches as $br)
                    <div class="rounded-lg border border-slate-200 p-3 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-900">{{ $br->name }}</span>
                            <x-ui.badge :variant="$br->status">{{ strtoupper($br->status) }}</x-ui.badge>
                        </div>
                        <div class="mt-1 text-slate-500">{{ $br->branch_code }} • {{ $br->city ?? '-' }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</x-layouts.app>
