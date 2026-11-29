<x-layouts.app title="Hasil Pencarian">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Pencarian Cepat']]" />

    <div class="mb-6">
        <h1 class="text-xl font-bold text-slate-900">Hasil Pencarian: "{{ $keyword }}"</h1>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="bms-card overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-4 text-sm font-semibold text-slate-900">Kendaraan ({{ $vehicles->count() }})</div>
            <div class="divide-y divide-slate-100">
                @forelse ($vehicles as $v)
                    <a href="{{ route('vehicles.show', $v) }}" class="block px-6 py-3.5 hover:bg-slate-50">
                        <div class="text-sm font-semibold text-slate-900">{{ $v->plate_number }} — {{ $v->brand }} {{ $v->model }}</div>
                        <div class="text-xs text-slate-500">VIN: {{ $v->vin ?? '-' }} • Pemilik: {{ $v->customer?->name }}</div>
                    </a>
                @empty
                    <div class="p-6"><x-ui.empty-state title="Tidak ada kendaraan cocok" /></div>
                @endforelse
            </div>
        </div>

        <div class="bms-card overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-4 text-sm font-semibold text-slate-900">Pelanggan ({{ $customers->count() }})</div>
            <div class="divide-y divide-slate-100">
                @forelse ($customers as $c)
                    <a href="{{ route('customers.show', $c) }}" class="block px-6 py-3.5 hover:bg-slate-50">
                        <div class="text-sm font-semibold text-slate-900">{{ $c->name }} ({{ $c->customer_code }})</div>
                        <div class="text-xs text-slate-500">Telp: {{ $c->phone }} • {{ $c->city ?? '-' }}</div>
                    </a>
                @empty
                    <div class="p-6"><x-ui.empty-state title="Tidak ada pelanggan cocok" /></div>
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.app>
