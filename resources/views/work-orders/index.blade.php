@php
    use App\Enums\WorkOrderStatus;
    use App\Support\Format;
@endphp
<x-layouts.app title="Manajemen Work Order">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Work Order']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Daftar Work Order (WO)</h1>
            <p class="text-sm text-slate-500">Pusat kendali seluruh pekerjaan servis, status operasional, dan riwayat kendaraan.</p>
        </div>
        @can('create', App\Models\VehicleCheckin::class)
            <a href="{{ route('checkins.index') }}" class="bms-btn-primary">+ Check-in & Buat WO Baru</a>
        @endcan
    </div>

    <form method="GET" action="{{ route('work-orders.index') }}" class="bms-card mb-5 p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[220px]">
            <label class="bms-label">Pencarian</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nomor WO, plat nomor, atau nama pelanggan..." class="bms-input">
        </div>
        <div class="w-56">
            <label class="bms-label">Filter Status WO</label>
            <select name="status" class="bms-select">
                <option value="">Semua 9 Status</option>
                @foreach (WorkOrderStatus::cases() as $st)
                    <option value="{{ $st->value }}" @selected(request('status') === $st->value)>{{ $st->label() }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="bms-btn-secondary">Filter</button>
    </form>

    <div class="bms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead>
                    <tr>
                        <th class="bms-th">Nomor WO</th>
                        <th class="bms-th">Tanggal Masuk</th>
                        <th class="bms-th">Kendaraan & Pelanggan</th>
                        <th class="bms-th">Cabang / SA</th>
                        <th class="bms-th">Status</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($workOrders as $wo)
                        <tr>
                            <td class="bms-td">
                                <div class="font-bold text-slate-900">{{ $wo->wo_number }}</div>
                                <div class="text-xs text-slate-500">Odometer: {{ number_format($wo->odometer, 0, ',', '.') }} km</div>
                            </td>
                            <td class="bms-td text-xs">{{ Format::tanggalWaktu($wo->entered_at) }}</td>
                            <td class="bms-td text-xs">
                                <div class="font-semibold text-slate-900">{{ $wo->vehicle?->plate_number }} — {{ $wo->vehicle?->brand }} {{ $wo->vehicle?->model }}</div>
                                <div class="text-slate-500">{{ $wo->customer?->name }}</div>
                            </td>
                            <td class="bms-td text-xs">
                                <div>{{ $wo->branch?->name }}</div>
                                <div class="text-slate-400">SA: {{ $wo->serviceAdvisor?->name ?? '-' }}</div>
                            </td>
                            <td class="bms-td">
                                <x-ui.badge :variant="$wo->statusEnum()->badgeVariant()">{{ $wo->statusEnum()->label() }}</x-ui.badge>
                            </td>
                            <td class="bms-td text-right">
                                <a href="{{ route('work-orders.show', $wo) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Buka WO</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6"><x-ui.empty-state title="Belum ada Work Order" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $workOrders->links() }}</div>
    </div>
</x-layouts.app>
