@php use App\Support\Format; @endphp
<x-layouts.app title="Status Langganan Bengkel">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Langganan']]" />

    <div class="mb-6">
        <h1 class="text-xl font-bold text-slate-900">Informasi Paket & Langganan Cabang</h1>
        <p class="text-sm text-slate-500">Pantau masa berlaku langganan, kuota cabang, dan status aktif per cabang bengkel Anda.</p>
    </div>

    @php $sub = $tenant->currentSubscription; @endphp
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="bms-card p-6 lg:col-span-2">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wider text-indigo-600">Paket Berjalan</div>
                    <h2 class="mt-1 text-lg font-bold text-slate-900">{{ $sub?->plan?->name ?? 'Belum Memiliki Paket' }}</h2>
                </div>
                @if ($sub)
                    <x-ui.badge :variant="$sub->status">{{ strtoupper($sub->status) }}</x-ui.badge>
                @endif
            </div>

            @if ($sub)
                <div class="mt-4 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                    <div>
                        <div class="text-xs text-slate-500">Biaya Paket</div>
                        <div class="font-semibold text-slate-900">{{ Format::rupiah($sub->price_snapshot) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Kuota Cabang</div>
                        <div class="font-semibold text-slate-900">{{ $sub->max_branches_snapshot }} Cabang</div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Tanggal Mulai</div>
                        <div class="font-semibold text-slate-900">{{ Format::tanggal($sub->starts_at) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Tanggal Berakhir</div>
                        <div class="font-semibold text-slate-900">{{ Format::tanggal($sub->ends_at) }}</div>
                    </div>
                </div>
            @endif

            <h3 class="mt-6 mb-3 text-sm font-semibold text-slate-900">Status Langganan per Cabang</h3>
            <div class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead>
                        <tr>
                            <th class="bms-th">Cabang</th>
                            <th class="bms-th">Kode</th>
                            <th class="bms-th">Berlaku Sampai</th>
                            <th class="bms-th">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($sub?->branchItems ?? [] as $item)
                            <tr>
                                <td class="bms-td font-medium">{{ $item->branch?->name ?? '-' }}</td>
                                <td class="bms-td text-xs">{{ $item->branch?->branch_code ?? '-' }}</td>
                                <td class="bms-td text-xs">{{ Format::tanggal($item->ends_at) }}</td>
                                <td class="bms-td"><x-ui.badge :variant="$item->status">{{ strtoupper($item->status) }}</x-ui.badge></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-4 text-xs text-slate-500">Belum ada item cabang tercatat.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bms-card p-6">
            <h3 class="text-sm font-semibold text-slate-900 mb-3">Kebijakan Langganan</h3>
            <p class="text-xs leading-relaxed text-slate-600">
                Aktivasi dan perpanjangan paket langganan dikelola secara terverifikasi bersama tim Administrator Platform.
                Apabila masa berlaku paket telah berakhir, pembuatan transaksi baru dibatasi namun seluruh riwayat pelanggan dan kendaraan Anda tetap aman serta dapat dilihat dan diekspor.
            </p>
        </div>
    </div>
</x-layouts.app>
