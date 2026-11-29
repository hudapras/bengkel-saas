@php
    use App\Support\Format;
    $user = auth()->user();
    $isStaff = $user && ! $user->isCustomer() && ! $user->isFleetManager();
    $canManagePolicy = $user && ($user->isOwner() || $user->hasRole('manager'));
@endphp
<x-layouts.app title="Garansi Servis & Klaim Rework">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Garansi Servis'],
    ]" />

    <div class="mb-6">
        <h1 class="text-xl font-bold text-slate-900">Garansi Servis & Klaim Perbaikan Ulang (F-15)</h1>
        <p class="mt-1 text-sm text-slate-500">
            Kelola masa garansi pekerjaan & suku cadang, pemeriksaan klaim, serta Work Order Rework yang tercatat terpisah dari pendapatan penjualan.
        </p>
    </div>

    @if ($summary)
        <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.stat-card label="Garansi Aktif" :value="(string) $summary['active_warranties_count']" subtext="Dalam periode perlindungan" />
            <x-ui.stat-card label="Total Klaim Masuk" :value="(string) $summary['total_claims_count']" subtext="Pengajuan klaim pelanggan" />
            <x-ui.stat-card label="Disetujui / Selesai" :value="(string) $summary['approved_or_resolved_claims_count']" :subtext="$summary['rejected_claims_count'].' klaim ditolak'" />
            <x-ui.stat-card label="Beban Rework Internal" :value="Format::rupiah($summary['total_internal_rework_cost'])" subtext="Terpisah dari pendapatan invoice" />
        </div>
    @endif

    @if ($isStaff)
        <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
            @if ($canManagePolicy)
                <div class="bms-card p-6 space-y-4">
                    <h2 class="text-base font-semibold text-slate-900">Kebijakan Garansi Bengkel</h2>
                    <form method="POST" action="{{ route('warranties.settings.update') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @csrf
                        @method('PUT')
                        <div>
                            <label class="bms-label">Durasi Default (Hari) *</label>
                            <x-ui.number-input name="default_duration_days" :value="$settings->default_duration_days" mode="integer" :min="1" :max="730" size="sm" />
                        </div>
                        <div>
                            <label class="bms-label">Batas Kilometer Default</label>
                            <x-ui.number-input name="default_km_limit" :value="$settings->default_km_limit ?? 1000" mode="integer" :min="1" size="sm" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="bms-label">Syarat & Cakupan Resmi Bengkel (Disetujui Manajemen)</label>
                            <textarea name="coverage_terms" rows="2" placeholder="Tulis syarat cakupan resmi bengkel..." class="bms-input !text-xs">{{ $settings->coverage_terms }}</textarea>
                        </div>
                        <div class="sm:col-span-2 flex flex-wrap items-center justify-between gap-2">
                            <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                                <input type="checkbox" name="auto_issue_on_wo_complete" value="1" @checked($settings->auto_issue_on_wo_complete) class="rounded border-slate-300">
                                Terbitkan otomatis saat Work Order selesai
                            </label>
                            <input type="hidden" name="is_enabled" value="1">
                            <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">Simpan Kebijakan</button>
                        </div>
                    </form>
                </div>
            @endif

            <div class="bms-card p-6 space-y-4">
                <h2 class="text-base font-semibold text-slate-900">Terbitkan Sertifikat Garansi atas Work Order</h2>
                <form method="POST" action="{{ route('warranties.store') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 items-end">
                    @csrf
                    <div class="sm:col-span-2">
                        <label class="bms-label">Pilih Work Order *</label>
                        <select name="work_order_id" required class="bms-select !py-1.5 !text-xs">
                            @foreach ($eligibleWorkOrders as $ewo)
                                <option value="{{ $ewo->id }}">{{ $ewo->wo_number }} — {{ $ewo->complaint }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Durasi (Hari)</label>
                        <x-ui.number-input name="duration_days" :value="$settings->default_duration_days" mode="integer" :min="1" size="sm" />
                    </div>
                    <div>
                        <label class="bms-label">Batas Kilometer</label>
                        <x-ui.number-input name="km_limit" :value="$settings->default_km_limit ?? 1000" mode="integer" :min="1" size="sm" />
                    </div>
                    <div class="sm:col-span-2 flex justify-end">
                        <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">+ Terbitkan Garansi</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Daftar Sertifikat Garansi & Klaim -->
    <div class="space-y-4">
        @forelse ($warranties as $w)
            <div class="bms-card p-6 space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-bold text-slate-900">{{ $w->warranty_number }}</span>
                            <x-ui.badge :variant="$w->isCurrentlyActive() ? 'active' : 'neutral'">{{ strtoupper($w->status) }}</x-ui.badge>
                        </div>
                        <div class="mt-1 text-xs text-slate-600">
                            WO Asal: <a href="{{ route('work-orders.show', $w->work_order_id) }}" class="font-semibold text-blue-600 hover:underline">{{ $w->workOrder?->wo_number }}</a>
                            • Kendaraan: <strong>{{ $w->vehicle?->plate_number }}</strong> ({{ $w->customer?->name }})
                            • Masa Aktif: {{ $w->start_date?->format('d/m/Y') }} s/d <strong>{{ $w->end_date?->format('d/m/Y') }}</strong>
                            @if ($w->max_odometer)
                                • Maks Odometer: <strong>{{ number_format($w->max_odometer, 0, ',', '.') }} km</strong>
                            @endif
                        </div>
                    </div>

                    @if ($w->isCurrentlyActive())
                        <form method="POST" action="{{ route('warranties.claims.store', $w) }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <div>
                                <label class="bms-label">Keluhan Klaim *</label>
                                <input type="text" name="customer_complaint" required placeholder="Keluhan pasca servis..." class="bms-input !py-1 !text-xs !w-52">
                            </div>
                            <div class="w-32">
                                <label class="bms-label">Odometer Klaim</label>
                                <x-ui.number-input name="claimed_odometer" :value="$w->start_odometer ?? 0" mode="integer" :min="0" size="sm" />
                            </div>
                            <button type="submit" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Ajukan Klaim</button>
                        </form>
                    @endif
                </div>

                @if ($w->claims->isNotEmpty())
                    <div class="border-t border-slate-200/60 pt-3 space-y-2 text-xs">
                        @foreach ($w->claims as $cl)
                            <div class="rounded-2xl bg-white/70 p-3.5 space-y-2">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <span class="font-bold text-slate-900">{{ $cl->claim_number }}</span> — {{ $cl->customer_complaint }}
                                        @if ($cl->reworkWorkOrder)
                                            • Rework WO: <a href="{{ route('work-orders.show', $cl->reworkWorkOrder) }}" class="font-bold text-blue-700 hover:underline">{{ $cl->reworkWorkOrder->wo_number }}</a>
                                            (Beban Internal: {{ Format::rupiah($cl->internal_rework_cost) }})
                                        @endif
                                    </div>
                                    <x-ui.badge :variant="in_array($cl->status, ['approved', 'resolved']) ? 'active' : ($cl->status === 'rejected' ? 'danger' : 'warning')">{{ strtoupper($cl->status) }}</x-ui.badge>
                                </div>

                                @if ($cl->rejection_reason)
                                    <div class="text-rose-700">Alasan Penolakan: {{ $cl->rejection_reason }}</div>
                                @endif

                                @if ($isStaff && in_array($cl->status, ['submitted', 'under_inspection']))
                                    <div class="flex flex-wrap gap-2 pt-1">
                                        <form method="POST" action="{{ route('warranty-claims.inspect', $cl) }}" class="flex items-center gap-1.5">
                                            @csrf
                                            <input type="text" name="inspection_notes" required placeholder="Hasil inspeksi teknis..." class="bms-input !py-1 !text-xs !w-52">
                                            <button type="submit" class="bms-btn-secondary !py-1 !px-2.5 !text-xs">Simpan Inspeksi</button>
                                        </form>

                                        @if ($canManagePolicy)
                                            <form method="POST" action="{{ route('warranty-claims.decide', $cl) }}" class="flex items-center gap-1.5">
                                                @csrf
                                                <select name="decision" class="bms-select !py-1 !text-xs !w-32">
                                                    <option value="approved">Setujui Klaim</option>
                                                    <option value="rejected">Tolak Klaim</option>
                                                </select>
                                                <input type="text" name="rejection_reason" placeholder="Alasan wajib jika ditolak..." class="bms-input !py-1 !text-xs !w-52">
                                                <button type="submit" class="bms-btn-primary !py-1 !px-2.5 !text-xs">Putuskan</button>
                                            </form>
                                        @endif
                                    </div>
                                @endif

                                @if ($isStaff && $cl->status === 'approved' && ! $cl->rework_work_order_id)
                                    <form method="POST" action="{{ route('warranty-claims.rework', $cl) }}" class="flex items-end gap-2 pt-1">
                                        @csrf
                                        <div class="w-44">
                                            <label class="bms-label">Estimasi Beban Jasa Internal</label>
                                            <x-ui.number-input name="internal_labor_cost" :value="150000" mode="currency" size="sm" />
                                        </div>
                                        <button type="submit" class="bms-btn-primary !py-1.5 !px-3 !text-xs">+ Buat Work Order Rework (Rp 0 Pelanggan)</button>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @empty
            <div class="bms-card p-8 text-center text-sm text-slate-500">Belum ada sertifikat garansi servis yang diterbitkan.</div>
        @endforelse

        {{ $warranties->links() }}
    </div>
</x-layouts.app>
