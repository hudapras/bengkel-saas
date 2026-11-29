@php use App\Support\Format; @endphp
<x-layouts.app :title="'Check-in: '.$checkin->checkin_number">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Check-in', 'url' => route('checkins.index')],
        ['label' => $checkin->checkin_number],
    ]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Dokumen Check-in {{ $checkin->checkin_number }}</h1>
            <p class="text-sm text-slate-500">Waktu Penerimaan: {{ Format::tanggalWaktu($checkin->checked_in_at) }} oleh {{ $checkin->receiver?->name }}</p>
        </div>
        @if ($checkin->workOrder)
            <a href="{{ route('work-orders.show', $checkin->workOrder) }}" class="bms-btn-primary">Buka Work Order ({{ $checkin->workOrder->wo_number }}) →</a>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="bms-card p-6 lg:col-span-2 space-y-5">
            <h2 class="text-base font-semibold text-slate-900">Hasil Checklist Inspeksi (Snapshot)</h2>
            <div class="divide-y divide-slate-100 rounded-lg border border-slate-200">
                @foreach ($checkin->inspection?->items ?? [] as $item)
                    <div class="flex items-center justify-between px-4 py-3 text-xs">
                        <div>
                            <div class="font-semibold text-slate-900">{{ $item->item_name }}</div>
                            @if ($item->notes)
                                <div class="text-slate-500">{{ $item->notes }}</div>
                            @endif
                        </div>
                        <x-ui.badge :variant="$item->result_status === 'good' ? 'active' : ($item->result_status === 'damaged' ? 'danger' : 'warning')">
                            {{ strtoupper($item->result_status) }}
                        </x-ui.badge>
                    </div>
                @endforeach
            </div>

            <h2 class="text-base font-semibold text-slate-900 pt-2">Foto Kendaraan ({{ $checkin->photos->count() }})</h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @forelse ($checkin->photos as $p)
                    <div class="rounded-lg border border-slate-200 p-2 text-xs">
                        <div class="font-semibold uppercase text-slate-600 mb-1">{{ $p->photo_type }}</div>
                        @if ($p->tenantFile)
                            <a href="{{ route('tenant.files.stream', $p->tenantFile->uuid) }}" target="_blank" class="text-indigo-600 underline">Lihat Foto Privat</a>
                        @endif
                    </div>
                @empty
                    <div class="col-span-full text-xs text-slate-500">Tidak ada foto terlampir pada saat check-in.</div>
                @endforelse
            </div>
        </div>

        <div class="bms-card p-6 space-y-3 text-xs">
            <h2 class="text-base font-semibold text-slate-900">Ringkasan Kendaraan & Odometer</h2>
            <div>Pelanggan: <strong>{{ $checkin->customer?->name }}</strong></div>
            <div>Kendaraan: <strong>{{ $checkin->vehicle?->plate_number }} ({{ $checkin->vehicle?->brand }} {{ $checkin->vehicle?->model }})</strong></div>
            <div>Odometer Tercatat: <strong>{{ number_format($checkin->odometer_value, 0, ',', '.') }} {{ $checkin->odometer_unit }}</strong></div>
            <div>Bahan Bakar: <strong>{{ $checkin->fuel_level ?? '-' }}</strong></div>
            @if ($checkin->odometerReading)
                <div>Status Verifikasi Odometer: <x-ui.badge :variant="$checkin->odometerReading->verification_status === 'verified' ? 'active' : 'warning'">{{ $checkin->odometerReading->verification_status }}</x-ui.badge></div>
                <div>Sinkronisasi Aplikasi Kendaraan: <strong>{{ $checkin->odometerReading->sync_status }}</strong></div>
            @endif
            <div class="pt-2 border-t border-slate-100">
                <div class="font-semibold text-slate-800">Keluhan Pelanggan:</div>
                <p class="mt-1 text-slate-600">{{ $checkin->customer_complaint }}</p>
            </div>
        </div>
    </div>
</x-layouts.app>
