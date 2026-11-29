@php
    use App\Support\Format;
@endphp
<x-layouts.app title="Manajemen Perusahaan Armada">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Manajemen Perusahaan Armada (Fleet)</h1>
            <p class="mt-1 text-sm text-slate-500">Kelola profil perusahaan rekanan, batas wewenang persetujuan PIC, limit kredit tempo, dan konsolidasi unit armada.</p>
        </div>
    </div>

    @can('create', \App\Models\FleetCompany::class)
        <div class="bms-card mb-6 p-6">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Daftarkan Perusahaan Armada Baru</h2>
            <form method="POST" action="{{ route('fleet-companies.store') }}" class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                @csrf
                <div>
                    <label class="bms-label">Nama Perusahaan Armada *</label>
                    <input type="text" name="name" required placeholder="PT Logistik Nusantara" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Kode Armada (Opsional)</label>
                    <input type="text" name="code" placeholder="FLT-LOG01" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Nama PIC Utama</label>
                    <input type="text" name="pic_name" placeholder="Bpk. Hendra" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Telepon / WhatsApp PIC</label>
                    <input type="text" name="phone" placeholder="081234567890" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Batas Persetujuan Estimasi PIC</label>
                    <x-ui.number-input name="approval_limit_amount" value="5000000" mode="currency" />
                </div>
                <div>
                    <label class="bms-label">Limit Kredit Tempo Armada</label>
                    <x-ui.number-input name="credit_limit" value="25000000" mode="currency" />
                </div>
                <div>
                    <label class="bms-label">Termin Pembayaran (Hari)</label>
                    <x-ui.number-input name="payment_term_days" value="30" mode="integer" suffix="hari" />
                </div>
                <div>
                    <label class="bms-label">NPWP</label>
                    <input type="text" name="npwp" placeholder="01.234.567.8-901.000" class="bms-input">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="bms-btn-primary w-full">+ Simpan Perusahaan Armada</button>
                </div>
            </form>
        </div>
    @endcan

    <div class="bms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-white/70 text-xs">
                <thead>
                    <tr>
                        <th class="bms-th">Kode & Nama Perusahaan</th>
                        <th class="bms-th">PIC & Kontak</th>
                        <th class="bms-th">Unit Kendaraan</th>
                        <th class="bms-th">Batas Approval PIC</th>
                        <th class="bms-th">Limit Kredit & Termin</th>
                        <th class="bms-th">Status</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/50">
                    @forelse ($companies as $comp)
                        <tr>
                            <td class="bms-td">
                                <div class="font-bold text-slate-900">{{ $comp->name }}</div>
                                <div class="text-[11px] text-slate-500">{{ $comp->code }} {{ $comp->npwp ? '• NPWP '.$comp->npwp : '' }}</div>
                            </td>
                            <td class="bms-td">
                                <div class="font-medium text-slate-800">{{ $comp->pic_name ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500">{{ $comp->phone ?? $comp->email ?? '-' }}</div>
                            </td>
                            <td class="bms-td font-semibold">{{ $comp->vehicles_count }} unit ({{ $comp->work_orders_count }} WO)</td>
                            <td class="bms-td font-semibold text-blue-700">{{ $comp->approval_limit_amount !== null ? Format::rupiah($comp->approval_limit_amount) : 'Tanpa Batas' }}</td>
                            <td class="bms-td">
                                <div class="font-semibold text-slate-900">{{ $comp->credit_limit !== null ? Format::rupiah($comp->credit_limit) : '-' }}</div>
                                <div class="text-[11px] text-slate-500">Termin {{ $comp->payment_term_days }} hari</div>
                            </td>
                            <td class="bms-td"><x-ui.badge :variant="$comp->status === 'active' ? 'active' : 'neutral'">{{ strtoupper($comp->status) }}</x-ui.badge></td>
                            <td class="bms-td text-right">
                                <a href="{{ route('fleet-companies.show', $comp) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Detail & Rekap →</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-8"><x-ui.empty-state title="Belum ada perusahaan armada terdaftar" description="Tambahkan perusahaan rekanan untuk memantau unit kendaraan armada dan rekap piutang gabungan." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($companies->hasPages())
            <div class="border-t border-white/70 p-4">{{ $companies->links() }}</div>
        @endif
    </div>
</x-layouts.app>
