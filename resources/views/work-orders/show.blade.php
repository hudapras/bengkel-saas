@php
    use App\Models\Estimate;
    use App\Models\MechanicAssignment;
    use App\Support\Format;

    $canSeeFinancials = auth()->user()?->hasPermissionTo('estimates.view') || auth()->user()?->isCustomer() || auth()->user()?->isFleetManager();
    $initialTab = request()->query('tab', 'overview');
    $estimate = $workOrder->estimate;
    $currentEstimateVersion = $estimate?->versions->firstWhere('id', $estimate->current_version_id) ?? $estimate?->versions->first();
@endphp
<x-layouts.app :title="'Work Order: '.$workOrder->wo_number">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Work Order', 'url' => route('work-orders.index')],
        ['label' => $workOrder->wo_number],
    ]" />

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl font-bold text-slate-900">{{ $workOrder->wo_number }}</h1>
                <x-ui.badge :variant="$workOrder->statusEnum()->badgeVariant()">{{ $workOrder->statusEnum()->label() }}</x-ui.badge>
                <span class="rounded bg-slate-900 px-2.5 py-0.5 text-xs font-bold text-white">{{ $workOrder->vehicle?->plate_number }}</span>
            </div>
            <p class="mt-1 text-sm text-slate-500">
                {{ $workOrder->customer?->name }} • {{ $workOrder->vehicle?->brand }} {{ $workOrder->vehicle?->model }} •
                Cabang: {{ $workOrder->branch?->name }} • Masuk: {{ Format::tanggalWaktu($workOrder->entered_at) }}
            </p>
        </div>

        <!-- Kontrol Transisi Status Terkendali -->
        @if ($allowedNextStatuses !== [] && auth()->user()?->can('transition', $workOrder))
            <form method="POST" action="{{ route('work-orders.transition', $workOrder) }}" class="ios-segmented-bar flex flex-wrap items-center gap-2 rounded-2xl p-2">
                @csrf
                <select name="status" class="bms-select !py-1.5 !text-xs !w-48">
                    @foreach ($allowedNextStatuses as $nextSt)
                        <option value="{{ $nextSt->value }}">Ubah ke: {{ $nextSt->label() }}</option>
                    @endforeach
                </select>
                <input type="text" name="notes" placeholder="Catatan / alasan status..." class="bms-input !py-1.5 !text-xs !w-52">
                <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">Terapkan Status</button>
            </form>
        @endif
    </div>

    <!-- Pusat Kendali Service Advisor 12 Tab (iOS Segmented Liquid Glass Bar) -->
    <div x-data="{ tab: @js($initialTab) }" class="space-y-5">
        <div class="ios-segmented-bar flex overflow-x-auto rounded-2xl p-1.5 gap-1 text-xs font-semibold">
            @foreach ([
                'overview' => 'Overview',
                'customer_vehicle' => 'Customer & Vehicle',
                'checkin' => 'Check-in',
                'estimasi' => 'Estimasi',
                'approval' => 'Approval',
                'pekerjaan' => 'Pekerjaan ('.count($workOrder->items).')',
                'mekanik' => 'Mekanik',
                'sparepart' => 'Sparepart',
                'qc' => 'QC',
                'invoice' => 'Invoice',
                'payment' => 'Payment',
                'history' => 'Activity History ('.count($workOrder->statusHistories).')',
            ] as $key => $label)
                <button
                    type="button"
                    x-on:click="tab = '{{ $key }}'"
                    :class="tab === '{{ $key }}' ? 'bg-gradient-to-b from-blue-500 to-indigo-600 text-white shadow-[0_4px_14px_-2px_rgba(37,99,235,0.42),inset_0_1px_0_rgba(255,255,255,0.35)]' : 'text-slate-600 hover:bg-white/75 hover:text-slate-900'"
                    class="whitespace-nowrap rounded-xl px-3.5 py-2 transition-all cursor-pointer"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <!-- TAB 1: OVERVIEW -->
        <div x-show="tab === 'overview'" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="bms-card p-6 lg:col-span-2 space-y-4">
                <h2 class="text-base font-semibold text-slate-900">Ringkasan Work Order</h2>
                <div class="grid grid-cols-2 gap-4 text-xs sm:grid-cols-3">
                    <div>
                        <div class="text-slate-500">Service Advisor</div>
                        <div class="font-semibold text-slate-900">{{ $workOrder->serviceAdvisor?->name ?? '-' }}</div>
                    </div>
                    <div>
                        <div class="text-slate-500">Odometer Masuk</div>
                        <div class="font-semibold text-slate-900">{{ number_format($workOrder->odometer, 0, ',', '.') }} km</div>
                    </div>
                    <div>
                        <div class="text-slate-500">Referensi Booking</div>
                        <div class="font-semibold text-slate-900">{{ $workOrder->booking?->booking_number ?? 'Walk-in / Langsung' }}</div>
                    </div>
                </div>
                <div>
                    <div class="text-xs font-semibold text-slate-700">Keluhan Pelanggan</div>
                    <div class="mt-1 rounded-lg bg-slate-50 p-3 text-xs text-slate-800">{{ $workOrder->complaint }}</div>
                </div>
                @if ($workOrder->advisor_notes)
                    <div>
                        <div class="text-xs font-semibold text-slate-700">Catatan Service Advisor</div>
                        <div class="mt-1 rounded-lg bg-slate-50 p-3 text-xs text-slate-800">{{ $workOrder->advisor_notes }}</div>
                    </div>
                @endif
            </div>

            <div class="bms-card p-6 space-y-3 text-xs">
                <h2 class="text-base font-semibold text-slate-900">Status Gate Operasional</h2>
                <div class="flex items-center justify-between">
                    <span>Persetujuan Estimasi:</span>
                    <x-ui.badge :variant="$workOrder->has_approved_estimate ? 'active' : 'warning'">
                        {{ $workOrder->has_approved_estimate ? 'Disetujui' : 'Belum Disetujui' }}
                    </x-ui.badge>
                </div>
                <div class="flex items-center justify-between">
                    <span>Mekanik Ditugaskan:</span>
                    <span class="font-semibold text-slate-900">{{ $workOrder->mechanicAssignments->count() }} orang</span>
                </div>
                <div class="flex items-center justify-between">
                    <span>Quality Control (QC):</span>
                    <x-ui.badge :variant="$workOrder->qc_passed ? 'active' : 'neutral'">
                        {{ $workOrder->qc_passed ? 'Lulus QC' : 'Belum QC' }}
                    </x-ui.badge>
                </div>
                <div class="flex items-center justify-between">
                    <span>Pelunasan / Tempo:</span>
                    <x-ui.badge :variant="$workOrder->invoice_settled_or_credit_approved ? 'active' : 'warning'">
                        {{ $workOrder->invoice_settled_or_credit_approved ? 'Memenuhi Syarat' : 'Belum Lunas' }}
                    </x-ui.badge>
                </div>
                <div class="flex items-center justify-between">
                    <span>Serah Terima:</span>
                    <x-ui.badge :variant="$workOrder->handover_at ? 'active' : 'neutral'">
                        {{ $workOrder->handover_at ? Format::tanggalWaktu($workOrder->handover_at) : 'Belum Diserahkan' }}
                    </x-ui.badge>
                </div>
                @if ($canSeeFinancials)
                    <div class="pt-3 border-t border-slate-100">
                        <div class="text-slate-500">Total Akumulasi Item Aktif</div>
                        <div class="mt-1 text-lg font-bold text-slate-900">
                            {{ Format::rupiah($workOrder->items->where('work_status', '!=', 'cancelled')->sum('subtotal')) }}
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <!-- TAB 2: CUSTOMER & VEHICLE -->
        <div x-show="tab === 'customer_vehicle'" x-cloak class="bms-card p-6 grid grid-cols-1 gap-6 sm:grid-cols-2 text-xs">
            <div>
                <h3 class="text-sm font-bold text-slate-900 mb-2">Data Pelanggan</h3>
                <div>Nama: <strong>{{ $workOrder->customer?->name }}</strong> ({{ $workOrder->customer?->customer_code }})</div>
                <div>Telepon: <strong>{{ $workOrder->customer?->phone }}</strong></div>
                <div>Email: {{ $workOrder->customer?->email ?? '-' }}</div>
            </div>
            <div>
                <h3 class="text-sm font-bold text-slate-900 mb-2">Data Kendaraan</h3>
                <div>Plat Nomor: <strong>{{ $workOrder->vehicle?->plate_number }}</strong></div>
                <div>Merek / Model: <strong>{{ $workOrder->vehicle?->brand }} {{ $workOrder->vehicle?->model }} ({{ $workOrder->vehicle?->production_year ?? '-' }})</strong></div>
                <div>VIN: {{ $workOrder->vehicle?->vin ?? '-' }}</div>
            </div>
        </div>

        <!-- TAB 3: CHECK-IN -->
        <div x-show="tab === 'checkin'" x-cloak class="bms-card p-6">
            @if ($workOrder->checkin)
                <h3 class="text-sm font-bold text-slate-900 mb-3">Dokumen Check-in {{ $workOrder->checkin->checkin_number }}</h3>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 text-xs mb-4">
                    @foreach ($workOrder->checkin->inspection?->items ?? [] as $item)
                        <div class="flex items-center justify-between rounded border border-slate-200 px-3 py-2">
                            <span>{{ $item->item_name }}</span>
                            <x-ui.badge :variant="$item->result_status === 'good' ? 'active' : 'warning'">{{ $item->result_status }}</x-ui.badge>
                        </div>
                    @endforeach
                </div>
            @else
                <x-ui.empty-state title="Work Order dibuat tanpa dokumen check-in terpisah" />
            @endif
        </div>

        <!-- TAB 4: ESTIMASI BER-VERSI (PHASE 2B) -->
        <div x-show="tab === 'estimasi'" x-cloak class="space-y-5">
            @if (! $canSeeFinancials)
                <div class="bms-card p-6">
                    <x-ui.empty-state title="Akses informasi harga dibatasi" description="Peran Anda hanya menampilkan rincian teknis pengerjaan tanpa rincian finansial estimasi." />
                </div>
            @else
                @can('createForWorkOrder', [Estimate::class, $workOrder])
                    <div class="bms-card p-6">
                        <h3 class="text-base font-semibold text-slate-900">
                            {{ $estimate ? 'Terbitkan Revisi Estimasi Baru (V'.($estimate->current_version_number + 1).')' : 'Susun Estimasi Awal (V1) dari Item Work Order' }}
                        </h3>
                        <p class="mt-1 text-xs text-slate-500">
                            Setiap pembuatan versi baru menyimpan snapshot utuh tanpa menghapus versi sebelumnya. Jika ada item tambahan/kenaikan biaya, WO otomatis terkunci pada status Menunggu Persetujuan.
                        </p>
                        <form method="POST" action="{{ route('work-orders.estimates.store', $workOrder) }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3 items-end">
                            @csrf
                            <div>
                                <label class="bms-label">Alasan Revisi / Catatan Versi</label>
                                <input type="text" name="revision_reason" class="bms-input !text-xs" placeholder="Contoh: Estimasi servis berkala / tambahan kampas rem">
                            </div>
                            <div>
                                <label class="bms-label">Pesan untuk Pelanggan</label>
                                <input type="text" name="customer_notes" class="bms-input !text-xs" placeholder="Catatan garansi / estimasi pengerjaan">
                            </div>
                            <div class="flex items-center gap-3">
                                <input type="hidden" name="send_now" value="1">
                                <button type="submit" class="bms-btn-primary !py-2 !text-xs">
                                    {{ $estimate ? 'Simpan & Kirim Revisi V'.($estimate->current_version_number + 1) : 'Buat & Kirim Estimasi V1' }}
                                </button>
                            </div>
                        </form>
                    </div>
                @endcan

                @if ($estimate)
                    @foreach ($estimate->versions as $ver)
                        <div class="bms-card overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-6 py-3.5">
                                <div class="flex items-center gap-2.5 text-xs">
                                    <span class="rounded bg-indigo-600 px-2 py-0.5 font-bold text-white">{{ $ver->version_code }}</span>
                                    <span class="font-bold text-slate-900">{{ $estimate->estimate_number }}</span>
                                    <x-ui.badge :variant="$ver->status === 'approved' ? 'active' : ($ver->status === 'rejected' ? 'danger' : ($ver->status === 'sent' ? 'warning' : 'neutral'))">
                                        {{ strtoupper($ver->status) }}
                                    </x-ui.badge>
                                    @if ($ver->revision_reason)
                                        <span class="text-slate-500">• {{ $ver->revision_reason }}</span>
                                    @endif
                                </div>
                                <div class="text-sm font-bold text-slate-900">{{ Format::rupiah($ver->grand_total) }}</div>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-slate-200 text-xs">
                                    <thead>
                                        <tr>
                                            <th class="bms-th">Tipe</th>
                                            <th class="bms-th">Rincian Item</th>
                                            <th class="bms-th">Qty</th>
                                            <th class="bms-th">Harga Satuan</th>
                                            <th class="bms-th">PPN</th>
                                            <th class="bms-th">Subtotal</th>
                                            <th class="bms-th">Status Item</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($ver->items as $eItem)
                                            <tr>
                                                <td class="bms-td uppercase">{{ $eItem->item_type }}</td>
                                                <td class="bms-td font-medium">
                                                    {{ $eItem->item_name }}
                                                    @if ($eItem->is_additional)
                                                        <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">Tambahan</span>
                                                    @endif
                                                </td>
                                                <td class="bms-td">{{ $eItem->qty }}</td>
                                                <td class="bms-td">{{ Format::rupiah($eItem->unit_price) }}</td>
                                                <td class="bms-td">{{ Format::rupiah($eItem->tax_amount) }}</td>
                                                <td class="bms-td font-semibold">{{ Format::rupiah($eItem->subtotal) }}</td>
                                                <td class="bms-td">{{ strtoupper($eItem->approval_status) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endforeach
                @else
                    <div class="bms-card p-6">
                        <x-ui.empty-state title="Belum ada dokumen estimasi pada Work Order ini" description="Tambahkan rincian jasa/suku cadang di tab Pekerjaan lalu terbitkan Estimasi V1." />
                    </div>
                @endif
            @endif
        </div>

        <!-- TAB 5: MULTI-CHANNEL APPROVAL & OTP LINK (PHASE 2B) -->
        <div x-show="tab === 'approval'" x-cloak class="space-y-5">
            @if (session('otp_approval_link'))
                <div class="rounded-xl border border-indigo-200 bg-indigo-50 p-5 text-xs space-y-2">
                    <div class="font-bold text-indigo-950 text-sm">Tautan Sementara & Kode OTP Berhasil Diterbitkan (Hanya Ditampilkan Sekali!)</div>
                    <div>URL Persetujuan: <a href="{{ session('otp_approval_link') }}" target="_blank" class="font-semibold text-indigo-700 underline">{{ session('otp_approval_link') }}</a></div>
                    <div>Kode OTP 6 Digit: <span class="rounded bg-white px-2.5 py-1 font-mono text-sm font-bold tracking-widest text-slate-900 border border-indigo-200">{{ session('otp_approval_code') }}</span></div>
                    @if (session('otp_whatsapp_url'))
                        <div class="pt-1">
                            <a href="{{ session('otp_whatsapp_url') }}" target="_blank" class="bms-btn-primary !py-1.5 !px-3 !text-xs">Kirim Tautan & OTP via WhatsApp Manual</a>
                        </div>
                    @endif
                </div>
            @endif

            @if ($estimate && $currentEstimateVersion)
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <!-- Panel Aksi Persetujuan Portal (Pelanggan / PIC Fleet) & Tautan OTP SA -->
                    <div class="bms-card p-6 space-y-4">
                        <h3 class="text-base font-semibold text-slate-900">Status Persetujuan Versi Aktif ({{ $currentEstimateVersion->version_code }})</h3>
                        <div class="rounded-lg bg-slate-50 p-3.5 text-xs space-y-1">
                            <div>Status Versi: <strong>{{ strtoupper($currentEstimateVersion->status) }}</strong></div>
                            @if ($canSeeFinancials)
                                <div>Nilai Estimasi: <strong>{{ Format::rupiah($currentEstimateVersion->grand_total) }}</strong></div>
                            @endif
                            @if ($workOrder->fleet_company_id)
                                <div class="text-indigo-700 font-medium">Kendaraan Armada Perusahaan — Wewenang Persetujuan: PIC Fleet Manager</div>
                            @endif
                        </div>

                        @if ($currentEstimateVersion->status === 'sent' && auth()->user()?->can('decidePortal', $estimate))
                            <form method="POST" action="{{ route('estimate-versions.decide', $currentEstimateVersion) }}" class="space-y-3 border-t border-slate-100 pt-3">
                                @csrf
                                <label class="bms-label">Catatan Persetujuan / Alasan Penolakan</label>
                                <textarea name="notes" rows="2" class="bms-input !text-xs" placeholder="Catatan opsional (wajib jika menolak)..."></textarea>
                                <div class="flex flex-wrap gap-2">
                                    <button type="submit" name="decision" value="approved" class="bms-btn-primary !py-2 !text-xs">Setujui Estimasi {{ $currentEstimateVersion->version_code }}</button>
                                    <button type="submit" name="decision" value="rejected" class="rounded-lg border border-rose-300 bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700">Tolak Estimasi</button>
                                </div>
                            </form>
                        @endif

                        @can('send', $estimate)
                            @if ($currentEstimateVersion->status === 'sent' || $currentEstimateVersion->status === 'draft')
                                <form method="POST" action="{{ route('estimate-versions.otp-link', $currentEstimateVersion) }}" class="space-y-3 border-t border-slate-100 pt-3">
                                    @csrf
                                    <div class="text-xs font-semibold text-slate-800">Buat Tautan Sementara Berpengaman OTP (Untuk Pelanggan / PIC)</div>
                                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                        <input type="text" name="recipient_name" value="{{ $workOrder->customer?->name }}" class="bms-input !text-xs" placeholder="Nama penerima">
                                        <input type="text" name="recipient_contact" value="{{ $workOrder->customer?->phone }}" class="bms-input !text-xs" placeholder="No. WA / Email">
                                    </div>
                                    <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">Terbitkan Link & Kode OTP Baru</button>
                                </form>
                            @endif
                        @endcan
                    </div>

                    <!-- Panel Konfirmasi Manual SA -->
                    @can('recordManualDecision', $estimate)
                        @if ($currentEstimateVersion->status === 'sent')
                            <div class="bms-card p-6 space-y-3">
                                <h3 class="text-base font-semibold text-slate-900">Catat Konfirmasi Manual Service Advisor</h3>
                                <p class="text-xs text-slate-500">Gunakan apabila pelanggan menyetujui/menolak secara tatap muka di konter atau melalui telepon resmi yang tercatat.</p>
                                <form method="POST" action="{{ route('estimate-versions.manual-decision', $currentEstimateVersion) }}" class="space-y-3">
                                    @csrf
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="bms-label">Keputusan *</label>
                                            <select name="decision" class="bms-select !text-xs">
                                                <option value="approved">Disetujui Pelanggan</option>
                                                <option value="rejected">Ditolak Pelanggan</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="bms-label">Media Konfirmasi *</label>
                                            <select name="confirmation_media" class="bms-select !text-xs">
                                                <option value="in_person">Tatap Muka di Bengkel</option>
                                                <option value="phone_call">Sambungan Telepon</option>
                                                <option value="whatsapp_reply">Balasan Pesan Tertulis</option>
                                            </select>
                                        </div>
                                    </div>
                                    <input type="text" name="approver_name" value="{{ $workOrder->customer?->name }}" required class="bms-input !text-xs" placeholder="Nama pemberi persetujuan *">
                                    <textarea name="notes" rows="2" required class="bms-input !text-xs" placeholder=" Bukti / ringkasan pembicaraan persetujuan (wajib diisi) *"></textarea>
                                    <button type="submit" class="bms-btn-primary !py-2 !text-xs">Simpan Bukti Konfirmasi Manual</button>
                                </form>
                            </div>
                        @endif
                    @endcan
                </div>

                <!-- Riwayat Rekaman Keputusan Approval -->
                <div class="bms-card p-6">
                    <h3 class="text-sm font-bold text-slate-900 mb-3">Jejak Audit Persetujuan / Penolakan Estimasi</h3>
                    <div class="space-y-2.5 text-xs">
                        @forelse ($estimate->approvals as $ap)
                            <div class="flex flex-wrap items-center justify-between rounded-lg border border-slate-200 px-4 py-2.5">
                                <div>
                                    <span class="font-bold {{ $ap->decision === 'approved' ? 'text-emerald-700' : 'text-rose-700' }}">{{ strtoupper($ap->decision) }}</span> •
                                    Oleh <strong>{{ $ap->approver_name }}</strong> ({{ $ap->approver_role_label }}) via <code>{{ $ap->channel }}</code>
                                    @if ($ap->notes)
                                        <div class="text-slate-600 mt-0.5">Catatan: {{ $ap->notes }}</div>
                                    @endif
                                </div>
                                <div class="text-slate-500">{{ Format::tanggalWaktu($ap->decided_at) }}</div>
                            </div>
                        @empty
                            <p class="text-slate-500">Belum ada keputusan persetujuan yang tercatat.</p>
                        @endforelse
                    </div>
                </div>
            @else
                <div class="bms-card p-6">
                    <x-ui.empty-state title="Belum ada estimasi yang dikirim untuk persetujuan" description="Susun dan kirim estimasi pada tab Estimasi terlebih dahulu." />
                </div>
            @endif
        </div>

        <!-- TAB 6: PEKERJAAN (WORK ORDER ITEMS SNAPSHOT) -->
        <div x-show="tab === 'pekerjaan'" x-cloak class="bms-card p-6 space-y-5">
            <div class="flex items-center justify-between">
                <h3 class="text-base font-semibold text-slate-900">Daftar Item Pekerjaan & Suku Cadang (Snapshot)</h3>
            </div>

            @can('update', $workOrder)
                <form method="POST" action="{{ route('work-orders.items.store', $workOrder) }}" class="rounded-2xl border border-white/85 bg-white/55 backdrop-blur-md p-4 grid grid-cols-1 gap-3 sm:grid-cols-6 items-end">
                    @csrf
                    <div>
                        <label class="bms-label">Jenis Item *</label>
                        <select name="item_type" class="bms-select !py-1.5 !text-xs">
                            <option value="service">Jasa Servis</option>
                            <option value="sparepart">Suku Cadang</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="bms-label">Nama Pekerjaan / Barang *</label>
                        <input type="text" name="item_name" required class="bms-input !py-1.5 !text-xs" placeholder="Contoh: Ganti Oli Sintetis / Tune Up">
                    </div>
                    <div>
                        <label class="bms-label">Jumlah (Qty) *</label>
                        <x-ui.number-input name="qty" value="1" mode="decimal" size="sm" :required="true" />
                    </div>
                    <div>
                        <label class="bms-label">Harga Satuan (Rp) *</label>
                        <x-ui.number-input name="unit_price" value="150000" mode="currency" size="sm" :required="true" />
                    </div>
                    <button type="submit" class="bms-btn-primary !py-2 !text-xs">+ Tambah Item</button>
                </form>
            @endcan

            <div class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead>
                        <tr>
                            <th class="bms-th">Jenis</th>
                            <th class="bms-th">Nama Item</th>
                            <th class="bms-th">Qty</th>
                            @if ($canSeeFinancials)
                                <th class="bms-th">Harga Snapshot</th>
                                <th class="bms-th">PPN</th>
                                <th class="bms-th">Subtotal</th>
                            @endif
                            <th class="bms-th">Approval</th>
                            <th class="bms-th">Status Kerja</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($workOrder->items as $item)
                            <tr>
                                <td class="bms-td uppercase">{{ $item->item_type }}</td>
                                <td class="bms-td font-medium">
                                    {{ $item->item_name }}
                                    @if ($item->is_additional)
                                        <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">Tambahan</span>
                                    @endif
                                </td>
                                <td class="bms-td">{{ $item->qty }}</td>
                                @if ($canSeeFinancials)
                                    <td class="bms-td">{{ Format::rupiah($item->unit_price) }}</td>
                                    <td class="bms-td">{{ Format::rupiah($item->tax_amount) }}</td>
                                    <td class="bms-td font-semibold">{{ Format::rupiah($item->subtotal) }}</td>
                                @endif
                                <td class="bms-td">
                                    <x-ui.badge :variant="$item->is_approved ? 'active' : 'warning'">
                                        {{ $item->is_approved ? 'Disetujui' : 'Belum Disetujui' }}
                                    </x-ui.badge>
                                </td>
                                <td class="bms-td"><x-ui.badge variant="neutral">{{ $item->work_status }}</x-ui.badge></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="p-6"><x-ui.empty-state title="Belum ada rincian pekerjaan pada WO ini" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 7: PENUGASAN & WORK LOG MEKANIK (PHASE 2B) -->
        <div x-show="tab === 'mekanik'" x-cloak class="space-y-5">
            @can('assign', [MechanicAssignment::class, $workOrder])
                <div class="bms-card p-6">
                    <h3 class="text-base font-semibold text-slate-900 mb-3">Tugaskan Mekanik Cabang</h3>
                    <form method="POST" action="{{ route('work-orders.mechanics.assign', $workOrder) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-4 items-end">
                        @csrf
                        <div>
                            <label class="bms-label">Pilih Mekanik *</label>
                            <select name="mechanic_id" required class="bms-select !text-xs">
                                @foreach ($availableMechanics ?? [] as $mech)
                                    <option value="{{ $mech->id }}">{{ $mech->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="bms-label">Peran Penugasan</label>
                            <select name="assignment_role" class="bms-select !text-xs">
                                <option value="lead">Mekanik Utama (Lead)</option>
                                <option value="assistant">Asisten Mekanik</option>
                                <option value="specialist">Spesialis Item</option>
                            </select>
                        </div>
                        <div>
                            <label class="bms-label">Target Durasi (Menit)</label>
                            <x-ui.number-input name="estimated_minutes" value="60" suffix="menit" size="sm" />
                        </div>
                        <button type="submit" class="bms-btn-primary !py-2 !text-xs">+ Tugaskan Mekanik</button>
                    </form>
                </div>
            @endcan

            <!-- Daftar Mekanik Ditugaskan & Tombol Kerja -->
            <div class="bms-card p-6 space-y-4">
                <h3 class="text-base font-semibold text-slate-900">Mekanik yang Bertugas pada WO Ini</h3>
                @forelse ($workOrder->mechanicAssignments as $asg)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-4 text-xs">
                        <div>
                            <div class="font-bold text-slate-900">{{ $asg->mechanic?->name }} <span class="uppercase text-slate-500">({{ $asg->assignment_role }})</span></div>
                            <div class="text-slate-500 mt-0.5">
                                Status: <strong>{{ $asg->statusEnum()->label() }}</strong> • Durasi Aktual: {{ $asg->actual_minutes }} menit
                            </div>
                        </div>
                        @if (auth()->user()?->can('execute', $asg))
                            <div class="flex flex-wrap gap-2">
                                @if ($asg->status === 'assigned')
                                    <form method="POST" action="{{ route('work-orders.mechanic-logs.store', $workOrder) }}">
                                        @csrf
                                        <input type="hidden" name="mechanic_assignment_id" value="{{ $asg->id }}">
                                        <input type="hidden" name="log_type" value="start">
                                        <button type="submit" class="bms-btn-primary !py-1.5 !px-3 !text-xs">Mulai Kerja</button>
                                    </form>
                                @elseif ($asg->status === 'in_progress')
                                    <form method="POST" action="{{ route('work-orders.mechanic-logs.store', $workOrder) }}">
                                        @csrf
                                        <input type="hidden" name="mechanic_assignment_id" value="{{ $asg->id }}">
                                        <input type="hidden" name="log_type" value="pause">
                                        <button type="submit" class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 font-semibold text-amber-800">Jeda</button>
                                    </form>
                                    <form method="POST" action="{{ route('work-orders.mechanic-logs.store', $workOrder) }}">
                                        @csrf
                                        <input type="hidden" name="mechanic_assignment_id" value="{{ $asg->id }}">
                                        <input type="hidden" name="log_type" value="complete">
                                        <button type="submit" class="bms-btn-primary !py-1.5 !px-3 !text-xs">Selesai Kerja</button>
                                    </form>
                                @elseif ($asg->status === 'paused')
                                    <form method="POST" action="{{ route('work-orders.mechanic-logs.store', $workOrder) }}">
                                        @csrf
                                        <input type="hidden" name="mechanic_assignment_id" value="{{ $asg->id }}">
                                        <input type="hidden" name="log_type" value="resume">
                                        <button type="submit" class="bms-btn-primary !py-1.5 !px-3 !text-xs">Lanjutkan</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-slate-500">Belum ada mekanik yang ditugaskan pada Work Order ini.</p>
                @endforelse
            </div>

            <!-- Form Catatan Teknis, Foto Pekerjaan, & Pengajuan Temuan Tambahan oleh Mekanik -->
            @if (auth()->user()?->hasPermissionTo('mechanic_tasks.execute'))
                <div class="bms-card p-6 space-y-3">
                    <h3 class="text-base font-semibold text-slate-900">Catat Progres Teknis / Laporkan Temuan Pekerjaan Tambahan</h3>
                    <form method="POST" action="{{ route('work-orders.mechanic-logs.store', $workOrder) }}" enctype="multipart/form-data" class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        @csrf
                        <div>
                            <label class="bms-label">Jenis Catatan *</label>
                            <select name="log_type" class="bms-select !text-xs">
                                <option value="progress_note">Catatan Progres Pengerjaan</option>
                                <option value="additional_finding">Temuan Kerusakan / Pekerjaan Tambahan</option>
                                <option value="part_request">Permintaan Suku Cadang</option>
                            </select>
                        </div>
                        <div>
                            <label class="bms-label">Usulan Item Tambahan (Bila Ada)</label>
                            <input type="text" name="finding_item_name" class="bms-input !text-xs" placeholder="Contoh: Ganti Kampas Rem Depan">
                            <input type="hidden" name="finding_item_type" value="sparepart">
                            <input type="hidden" name="finding_qty" value="1">
                        </div>
                        <div>
                            <label class="bms-label">Foto Bukti Teknis (Opsional)</label>
                            <input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" class="bms-input !text-xs">
                        </div>
                        <div class="sm:col-span-2">
                            <input type="text" name="notes" required class="bms-input !text-xs" placeholder="Jelaskan hasil pemeriksaan / alasan butuh pekerjaan tambahan *">
                        </div>
                        <button type="submit" class="bms-btn-primary !py-2 !text-xs">Simpan Catatan Mekanik</button>
                    </form>
                </div>
            @endif

            <!-- Riwayat Work Log Mekanik + Konversi Temuan ke Estimasi Revisi oleh SA -->
            <div class="bms-card p-6 space-y-3">
                <h3 class="text-sm font-bold text-slate-900">Riwayat Aktivitas & Temuan Mekanik</h3>
                @forelse ($workOrder->mechanicWorkLogs as $wLog)
                    <div class="rounded-xl border border-slate-200 p-4 text-xs space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-bold uppercase text-indigo-700">{{ $wLog->log_type }}</span> •
                                Oleh <strong>{{ $wLog->mechanic?->name }}</strong>
                                @if ($wLog->duration_minutes > 0)
                                    • Durasi: {{ $wLog->duration_minutes }} menit
                                @endif
                            </div>
                            <div class="text-slate-400">{{ Format::tanggalWaktu($wLog->logged_at) }}</div>
                        </div>
                        @if ($wLog->notes)
                            <div class="text-slate-700">{{ $wLog->notes }}</div>
                        @endif
                        @if ($wLog->photoFile)
                            <div>
                                <a href="{{ route('tenant.files.stream', $wLog->photoFile->uuid) }}" target="_blank" class="text-indigo-600 underline font-medium">Lihat Foto Bukti Mekanik</a>
                            </div>
                        @endif

                        @if ($wLog->log_type === 'additional_finding' && $wLog->followup_status === 'pending_sa_review')
                            @can('createForWorkOrder', [Estimate::class, $workOrder])
                                <form method="POST" action="{{ route('mechanic-logs.convert-estimate', $wLog) }}" class="mt-2 rounded-2xl bg-amber-50/85 backdrop-blur-md p-3.5 grid grid-cols-1 gap-2.5 sm:grid-cols-6 items-end border border-amber-200/90">
                                    @csrf
                                    <div>
                                        <label class="bms-label">Tipe *</label>
                                        <select name="item_type" class="bms-select !py-1.5 !text-xs">
                                            <option value="sparepart">Suku Cadang</option>
                                            <option value="service">Jasa Servis</option>
                                        </select>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="bms-label">Nama Item Revisi Estimasi *</label>
                                        <input type="text" name="item_name" value="{{ $wLog->requested_items_payload[0]['item_name'] ?? '' }}" required class="bms-input !py-1.5 !text-xs">
                                    </div>
                                    <div>
                                        <label class="bms-label">Jumlah (Qty) *</label>
                                        <x-ui.number-input name="qty" :value="$wLog->requested_items_payload[0]['qty'] ?? 1" mode="decimal" size="sm" :required="true" />
                                    </div>
                                    <div>
                                        <label class="bms-label">Harga Satuan (Rp) *</label>
                                        <x-ui.number-input name="unit_price" :value="$wLog->requested_items_payload[0]['unit_price'] ?? 250000" mode="currency" size="sm" :required="true" />
                                    </div>
                                    <button type="submit" class="bms-btn-primary !py-2 !text-xs">Buat Revisi Estimasi</button>
                                </form>
                            @endcan
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-slate-500">Belum ada log pengerjaan mekanik tercatat.</p>
                @endforelse
            </div>
        </div>

        <!-- TAB 8: RESERVASI, PEMAKAIAN & RETUR SUKU CADANG (PHASE 2C) -->
        <div x-show="tab === 'sparepart'" x-cloak class="space-y-5">
            @can('update', $workOrder)
                <div class="bms-card p-6">
                    <h3 class="text-base font-semibold text-slate-900 mb-1">Tambahkan Suku Cadang Katalog Gudang ke Work Order</h3>
                    <p class="text-xs text-slate-500 mb-4">Harga jual dan HPP tersimpan sebagai snapshot; begitu estimasi disetujui pelanggan, stok cabang akan otomatis dikunci (direservasi).</p>
                    <form method="POST" action="{{ route('work-orders.spareparts.store', $workOrder) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-4 items-end">
                        @csrf
                        <div class="sm:col-span-2">
                            <label class="bms-label">Pilih Suku Cadang Gudang *</label>
                            <select name="sparepart_id" required class="bms-select !py-1.5 !text-xs">
                                @foreach ($availableSpareparts ?? [] as $sp)
                                    @php $bInv = $sp->branchInventories->first(); @endphp
                                    <option value="{{ $sp->id }}">
                                        {{ $sp->sku }} — {{ $sp->name }} (Tersedia: {{ $bInv ? number_format($bInv->availableQty(), 0, ',', '.') : '0' }} {{ $sp->unit }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="bms-label">Jumlah (Qty) *</label>
                            <x-ui.number-input name="qty" value="1" mode="decimal" size="sm" :required="true" />
                        </div>
                        <button type="submit" class="bms-btn-primary !py-2 !text-xs">+ Tambah ke WO</button>
                    </form>
                </div>
            @endcan

            <div class="bms-card p-6 space-y-4">
                <h3 class="text-base font-semibold text-slate-900">Daftar Reservasi, Pengeluaran & Retur Suku Cadang WO</h3>
                <div class="overflow-x-auto rounded-2xl border border-white/80">
                    <table class="min-w-full divide-y divide-white/70 text-xs">
                        <thead>
                            <tr>
                                <th class="bms-th">SKU & Suku Cadang</th>
                                <th class="bms-th">Diminta</th>
                                <th class="bms-th">Direservasi</th>
                                <th class="bms-th">Dipakai Fisik</th>
                                <th class="bms-th">Diretur</th>
                                <th class="bms-th">Status</th>
                                <th class="bms-th text-right">Aksi Gudang</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/50">
                            @forelse ($workOrder->stockReservations as $res)
                                <tr>
                                    <td class="bms-td font-semibold text-slate-900">{{ $res->sparepart?->sku }} — {{ $res->sparepart?->name }}</td>
                                    <td class="bms-td">{{ number_format((float) $res->qty_requested, 2, ',', '.') }}</td>
                                    <td class="bms-td text-amber-700 font-semibold">{{ number_format((float) $res->qty_reserved, 2, ',', '.') }}</td>
                                    <td class="bms-td text-emerald-700 font-bold">{{ number_format((float) $res->qty_consumed, 2, ',', '.') }}</td>
                                    <td class="bms-td">{{ number_format((float) $res->qty_returned, 2, ',', '.') }}</td>
                                    <td class="bms-td"><x-ui.badge variant="info">{{ strtoupper($res->status) }}</x-ui.badge></td>
                                    <td class="bms-td text-right">
                                        @if (auth()->user()?->can('mutateInventory', [\App\Models\Sparepart::class, $workOrder->branch_id]))
                                            @php $remainingConsume = max(0, round((float) $res->qty_requested - (float) $res->qty_consumed, 2)); @endphp
                                            <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                                @if ($remainingConsume > 0 && $res->status !== 'released')
                                                    <form method="POST" action="{{ route('work-orders.stock-consumptions.store', $workOrder) }}">
                                                        @csrf
                                                        <input type="hidden" name="stock_reservation_id" value="{{ $res->id }}">
                                                        <input type="hidden" name="qty" value="{{ $remainingConsume }}">
                                                        <button type="submit" class="bms-btn-primary !py-1 !px-2.5 !text-xs">Pakai ({{ $remainingConsume }})</button>
                                                    </form>
                                                @endif
                                                @if ((float) $res->qty_consumed > (float) $res->qty_returned)
                                                    <form method="POST" action="{{ route('stock-reservations.return', $res) }}">
                                                        @csrf
                                                        <input type="hidden" name="qty" value="1">
                                                        <button type="submit" class="bms-btn-secondary !py-1 !px-2.5 !text-xs">Retur 1</button>
                                                    </form>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="p-6"><x-ui.empty-state title="Belum ada reservasi suku cadang pada Work Order ini" description="Tambahkan suku cadang gudang dan setujui estimasi agar stok otomatis direservasi." /></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 9: QUALITY CONTROL GATE & SERAH TERIMA KENDARAAN (PHASE 2E) -->
        <div x-show="tab === 'qc'" x-cloak class="space-y-5">
            @if ($workOrder->status === 'qc' && auth()->user()?->hasPermissionTo('qc.execute'))
                <div class="bms-card p-6">
                    <h3 class="text-base font-semibold text-slate-900 mb-1">Formulir Pemeriksaan Quality Control (QC)</h3>
                    <p class="text-xs text-slate-500 mb-4">Kendaraan wajib lulus seluruh poin kritis QC sebelum diizinkan masuk status Siap Diambil. Jika ditemukan kekurangan, pilih Rework agar WO dikembalikan ke mekanik.</p>

                    <form method="POST" action="{{ route('work-orders.qc.store', $workOrder) }}" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                        <div class="space-y-2">
                            @foreach (($qcChecklistTemplate ?? [
                                'Kesesuaian hasil pengerjaan dengan item Work Order yang disetujui',
                                'Pemeriksaan kebocoran fluida & kekencangan baut pengikat',
                                'Pemeriksaan indikator panel instrumen & kelistrikan dasar',
                                'Kebersihan ruang mesin, eksterior, dan kabin kendaraan',
                                'Uji fungsi pengereman, kemudi, dan kelayakan jalan',
                            ]) as $idx => $qcLabel)
                                <div class="grid grid-cols-1 gap-2 rounded-2xl border border-white/85 bg-white/60 p-3 sm:grid-cols-12 items-center text-xs">
                                    <div class="sm:col-span-5 font-medium text-slate-800">
                                        <input type="hidden" name="items[{{ $idx }}][item_name]" value="{{ $qcLabel }}">
                                        {{ $idx + 1 }}. {{ $qcLabel }}
                                    </div>
                                    <div class="sm:col-span-2">
                                        <select name="items[{{ $idx }}][status]" class="bms-select !py-1.5 !text-xs">
                                            <option value="pass">Lulus (Pass)</option>
                                            <option value="fail">Gagal / Temuan (Fail)</option>
                                            <option value="na">Tidak Berlaku (N/A)</option>
                                        </select>
                                    </div>
                                    <div class="sm:col-span-3">
                                        <input type="text" name="items[{{ $idx }}][notes]" placeholder="Catatan item..." class="bms-input !py-1.5 !text-xs">
                                    </div>
                                    <div class="sm:col-span-2">
                                        <input type="file" name="items[{{ $idx }}][photo]" accept=".jpg,.jpeg,.png,.webp" class="bms-input !py-1 !text-[11px]">
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-4 pt-2">
                            <div>
                                <label class="bms-label">Keputusan Akhir QC *</label>
                                <select name="result" class="bms-select">
                                    <option value="passed">Lulus QC → Otomatis Siap Diambil</option>
                                    <option value="failed_rework">Gagal QC → Kembalikan ke Mekanik (Rework)</option>
                                </select>
                            </div>
                            <div>
                                <label class="bms-label">Odometer Setelah Uji Jalan (km)</label>
                                <x-ui.number-input name="odometer_out" :value="$workOrder->odometer_out ?? $workOrder->odometer" mode="integer" suffix="km" />
                            </div>
                            <div>
                                <label class="bms-label">Foto Bukti QC Keseluruhan</label>
                                <input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" class="bms-input !py-1.5 !text-xs">
                            </div>
                            <div class="flex items-end pb-2">
                                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                                    <input type="checkbox" name="road_test_done" value="1" checked class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                    <span>Telah dilakukan Uji Jalan (Road Test)</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <label class="bms-label">Catatan Pemeriksa QC (Wajib diisi jika Rework)</label>
                            <textarea name="notes" rows="2" class="bms-input" placeholder="Tuliskan hasil uji jalan atau instruksi perbaikan ulang..."></textarea>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="bms-btn-primary">Simpan Hasil Quality Control</button>
                        </div>
                    </form>
                </div>
            @endif

            @if ($workOrder->status === 'ready_for_pickup' && auth()->user()?->hasPermissionTo('work_orders.handover'))
                <div class="bms-card p-6 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">Serah Terima Kendaraan & Penyelesaian Work Order</h3>
                            <p class="text-xs text-slate-500">Mencatat penerima kendaraan, memperbarui odometer keluar, dan menutup Work Order menjadi Selesai.</p>
                        </div>
                        <x-ui.badge :variant="$workOrder->invoice_settled_or_credit_approved ? 'active' : 'danger'">
                            {{ $workOrder->invoice_settled_or_credit_approved ? 'Tagihan Lunas / Tempo Disetujui' : 'Menunggu Pelunasan Invoice' }}
                        </x-ui.badge>
                    </div>

                    @if (! $workOrder->invoice_settled_or_credit_approved)
                        <div class="rounded-2xl border border-amber-200 bg-amber-50/85 p-3.5 text-xs text-amber-900">
                            <strong>Gate Finansial Aktif:</strong> Kendaraan tidak dapat diserahkan sebelum Invoice dilunasi pada tab <strong>Invoice / Kasir</strong> atau pembayaran tempo disetujui oleh Manager/Owner.
                        </div>
                    @else
                        <form method="POST" action="{{ route('work-orders.handover.store', $workOrder) }}" class="grid grid-cols-1 gap-4 sm:grid-cols-4 items-end">
                            @csrf
                            <div>
                                <label class="bms-label">Nama Penerima Kendaraan *</label>
                                <input type="text" name="receiver_name" value="{{ $workOrder->customer?->name }}" required class="bms-input">
                            </div>
                            <div>
                                <label class="bms-label">Odometer Keluar (km) *</label>
                                <x-ui.number-input name="odometer_out" :value="$workOrder->odometer_out ?? $workOrder->odometer" mode="integer" suffix="km" :required="true" />
                            </div>
                            <div>
                                <label class="bms-label">Catatan Penyerahan</label>
                                <input type="text" name="notes" placeholder="Barang bawaan & kunci lengkap" class="bms-input">
                            </div>
                            <button type="submit" class="bms-btn-primary">Serahkan Kendaraan & Selesaikan WO</button>
                        </form>
                    @endif
                </div>
            @endif

            <div class="bms-card p-6 space-y-4">
                <h3 class="text-base font-semibold text-slate-900">Riwayat Pemeriksaan Quality Control</h3>
                @forelse ($workOrder->qualityControls as $qcDoc)
                    <div class="rounded-2xl border border-white/85 bg-white/65 p-4 space-y-3 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-slate-900">{{ $qcDoc->qc_number }} (Siklus #{{ $qcDoc->attempt_number ?? 1 }})</span>
                                <x-ui.badge :variant="$qcDoc->result === 'passed' ? 'active' : 'danger'">
                                    {{ $qcDoc->result === 'passed' ? 'LULUS QC' : 'GAGAL / REWORK' }}
                                </x-ui.badge>
                                @if ($qcDoc->road_test_done)
                                    <x-ui.badge variant="info">Road Test Selesai</x-ui.badge>
                                @endif
                                @if ($qcDoc->photoFile)
                                    <a href="{{ route('tenant.files.stream', $qcDoc->photoFile->uuid) }}" target="_blank" class="text-blue-600 underline font-semibold">Lihat Foto QC</a>
                                @endif
                            </div>
                            <div class="text-slate-500">
                                Pemeriksa: <strong>{{ $qcDoc->inspector?->name ?? '-' }}</strong> • {{ Format::tanggalWaktu($qcDoc->inspected_at) }}
                                @if ($qcDoc->odometer_out)
                                    • Odometer: <strong>{{ number_format($qcDoc->odometer_out, 0, ',', '.') }} km</strong>
                                @endif
                            </div>
                        </div>
                        @if ($qcDoc->notes)
                            <div class="rounded-xl bg-slate-50/90 p-2.5 text-slate-700">{{ $qcDoc->notes }}</div>
                        @endif
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            @foreach ($qcDoc->items as $qItem)
                                <div class="flex items-center justify-between rounded-xl border border-slate-200/70 bg-white/80 px-3 py-1.5">
                                    <span>{{ $qItem->item_name }}</span>
                                    <x-ui.badge :variant="$qItem->status === 'pass' ? 'active' : ($qItem->status === 'fail' ? 'danger' : 'neutral')">
                                        {{ strtoupper($qItem->status) }}
                                    </x-ui.badge>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <x-ui.empty-state title="Belum ada catatan pemeriksaan Quality Control" description="Ubah status Work Order ke Quality Control (QC) setelah pengerjaan mekanik selesai untuk mulai mengisi checklist QC." />
                @endforelse
            </div>
        </div>

        <!-- TAB 10: INVOICE RESMI WO (PHASE 2D) -->
        <div x-show="tab === 'invoice'" x-cloak class="space-y-5">
            @if ($workOrder->activeInvoice)
                @php $actInv = $workOrder->activeInvoice; @endphp
                <div class="bms-card p-6 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-base font-bold text-slate-900">{{ $actInv->invoice_number }}</span>
                            <x-ui.badge :variant="$actInv->statusEnum()->badgeVariant()">{{ $actInv->statusEnum()->label() }}</x-ui.badge>
                        </div>
                        <div class="mt-1 text-xs text-slate-600">
                            Grand Total: <strong>{{ Format::rupiah($actInv->grand_total) }}</strong> •
                            Alokasi DP: <strong>{{ Format::rupiah($actInv->dp_allocated_amount) }}</strong> •
                            Sisa Tagihan: <strong class="text-rose-700">{{ Format::rupiah($actInv->balance_due) }}</strong>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('invoices.print-a4', $actInv) }}" target="_blank" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Cetak A4</a>
                        <a href="{{ route('invoices.print-thermal', $actInv) }}" target="_blank" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Struk Termal</a>
                        <a href="{{ route('invoices.show', $actInv) }}" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">Buka Detail Invoice & Kasir</a>
                    </div>
                </div>
            @else
                <div class="bms-card p-6 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Terbitkan Invoice dari Work Order</h3>
                        <p class="text-xs text-slate-500">Mengambil seluruh item WO yang telah disetujui dan mengalokasikan uang muka (DP Booking) secara otomatis.</p>
                    </div>
                    @can('createForWorkOrder', [\App\Models\Invoice::class, $workOrder])
                        <form method="POST" action="{{ route('work-orders.invoices.store', $workOrder) }}">
                            @csrf
                            <button type="submit" class="bms-btn-primary">Terbitkan Invoice Resmi</button>
                        </form>
                    @endcan
                </div>
            @endif
        </div>

        <!-- TAB 11: PEMBAYARAN & PELUNASAN (PHASE 2D) -->
        <div x-show="tab === 'payment'" x-cloak class="space-y-5">
            @if ($workOrder->activeInvoice)
                @php $actInv = $workOrder->activeInvoice; @endphp
                <div class="bms-card p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-slate-900">Status Pembayaran {{ $actInv->invoice_number }}</h3>
                        <a href="{{ route('invoices.show', $actInv) }}" class="text-xs font-semibold text-blue-600 hover:underline">Kelola di Halaman Kasir →</a>
                    </div>
                    <div class="grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
                        <div class="rounded-xl bg-white/60 p-3 border border-white">Total: <strong>{{ Format::rupiah($actInv->grand_total) }}</strong></div>
                        <div class="rounded-xl bg-white/60 p-3 border border-white">DP Dialokasikan: <strong class="text-blue-700">{{ Format::rupiah($actInv->dp_allocated_amount) }}</strong></div>
                        <div class="rounded-xl bg-white/60 p-3 border border-white">Bayar Kasir: <strong class="text-emerald-700">{{ Format::rupiah($actInv->paid_amount) }}</strong></div>
                        <div class="rounded-xl bg-white/60 p-3 border border-white">Sisa: <strong class="text-rose-700">{{ Format::rupiah($actInv->balance_due) }}</strong></div>
                    </div>
                </div>
            @else
                <div class="bms-card p-6">
                    <x-ui.empty-state title="Invoice belum diterbitkan" description="Terbitkan Invoice pada tab Invoice terlebih dahulu untuk mencatat pelunasan atau persetujuan tempo." />
                </div>
            @endif
        </div>

        <!-- TAB 12: ACTIVITY HISTORY -->
        <div x-show="tab === 'history'" x-cloak class="bms-card p-6">
            <h3 class="text-base font-semibold text-slate-900 mb-4">Riwayat Perubahan Status Work Order</h3>
            <div class="space-y-3 text-xs">
                @foreach ($workOrder->statusHistories as $hist)
                    <div class="border-l-2 border-indigo-600 pl-3.5 py-0.5">
                        <div class="font-bold text-slate-900">
                            {{ $hist->previous_status ? $hist->previous_status.' → ' : '' }}{{ $hist->new_status }}
                        </div>
                        @if ($hist->notes)
                            <div class="text-slate-600">{{ $hist->notes }}</div>
                        @endif
                        <div class="text-[11px] text-slate-400">
                            {{ Format::tanggalWaktu($hist->changed_at) }} • Oleh {{ $hist->changer?->name ?? 'Sistem' }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</x-layouts.app>
