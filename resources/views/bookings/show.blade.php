@php
    use App\Enums\BookingStatus;
    use App\Support\Format;
@endphp
<x-layouts.app :title="'Booking: '.$booking->booking_number">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Booking', 'url' => route('bookings.index')],
        ['label' => $booking->booking_number],
    ]" />

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-xl font-bold text-slate-900">{{ $booking->booking_number }}</h1>
                <x-ui.badge :variant="$booking->statusEnum()->badgeVariant()">{{ $booking->statusEnum()->label() }}</x-ui.badge>
                @if ($booking->is_walk_in)
                    <x-ui.badge variant="info">Walk-in</x-ui.badge>
                @endif
            </div>
            <p class="mt-1 text-sm text-slate-500">
                Cabang: {{ $booking->branch?->name }} • Jadwal: {{ Format::tanggal($booking->booking_date) }} jam {{ substr((string) $booking->booking_time, 0, 5) }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($booking->workOrder)
                <a href="{{ route('work-orders.show', $booking->workOrder) }}" class="bms-btn-primary">Buka Work Order ({{ $booking->workOrder->wo_number }})</a>
            @elseif ($booking->status === BookingStatus::Confirmed->value && auth()->user()?->can('create', App\Models\VehicleCheckin::class))
                <a href="{{ route('checkins.index', ['booking_id' => $booking->id]) }}" class="bms-btn-primary">Proses Check-in & Buat WO →</a>
            @endif

            @if ($booking->status === BookingStatus::WaitingConfirmation->value && auth()->user()?->hasPermissionTo('bookings.update'))
                <form method="POST" action="{{ route('bookings.confirm', $booking) }}">
                    @csrf
                    <button type="submit" class="bms-btn-primary">Konfirmasi Booking</button>
                </form>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <!-- Rincian Booking & Layanan -->
        <div class="space-y-6 lg:col-span-2">
            <div class="bms-card p-6">
                <h2 class="text-base font-semibold text-slate-900 mb-4">Informasi Kendaraan, Keluhan & Layanan</h2>
                <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <div class="text-xs text-slate-500">Pelanggan</div>
                        <div class="font-semibold text-slate-900">{{ $booking->customer?->name }} ({{ $booking->customer?->phone }})</div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Kendaraan</div>
                        <div class="font-semibold text-slate-900">{{ $booking->vehicle?->plate_number }} — {{ $booking->vehicle?->brand }} {{ $booking->vehicle?->model }}</div>
                    </div>
                    <div class="sm:col-span-2">
                        <div class="text-xs text-slate-500">Keluhan Utama</div>
                        <div class="mt-0.5 rounded-lg bg-slate-50 p-3 text-xs text-slate-800">{{ $booking->complaint }}</div>
                    </div>
                </div>

                <h3 class="mt-5 mb-2 text-xs font-bold uppercase tracking-wider text-slate-500">Layanan Terpilih (Snapshot)</h3>
                <div class="overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead>
                            <tr>
                                <th class="bms-th">Layanan</th>
                                <th class="bms-th">Durasi</th>
                                <th class="bms-th text-right">Harga Snapshot</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($booking->services as $svc)
                                <tr>
                                    <td class="bms-td font-medium">{{ $svc->service_name }}</td>
                                    <td class="bms-td">{{ $svc->estimated_duration_minutes }} menit</td>
                                    <td class="bms-td text-right font-semibold">{{ Format::rupiah($svc->subtotal_snapshot) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="p-3 text-slate-500">Pemeriksaan umum / sesuai keluhan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Bagian Pembayaran DP -->
            <div class="bms-card p-6">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Uang Muka (DP) Booking</h2>
                        <p class="text-xs text-slate-500">
                            DP Wajib: <strong>{{ Format::rupiah($booking->dp_required_amount) }}</strong> •
                            Terbayar Sah: <strong class="text-emerald-700">{{ Format::rupiah($booking->dp_paid_amount) }}</strong>
                        </p>
                    </div>
                    <x-ui.badge :variant="$booking->dp_status === 'paid' ? 'active' : 'warning'">{{ strtoupper($booking->dp_status) }}</x-ui.badge>
                </div>

                @if (!in_array($booking->status, ['cancelled', 'expired', 'completed'], true))
                    <form method="POST" action="{{ route('bookings.payments.store', $booking) }}" enctype="multipart/form-data" class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3 mb-5">
                        @csrf
                        <div class="text-xs font-bold text-slate-800">Catat Pembayaran DP / Unggah Bukti Transfer Manual</div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label class="bms-label">Metode Pembayaran *</label>
                                <select name="payment_method" class="bms-select !text-xs">
                                    <option value="manual_transfer">Transfer Bank Manual (Upload Bukti)</option>
                                    @if (!auth()->user()?->isCustomer() && !auth()->user()?->isFleetManager())
                                        <option value="cash">Tunai di Kasir / Bengkel</option>
                                    @endif
                                </select>
                            </div>
                            <div>
                                <label class="bms-label">Nominal DP (Rp) *</label>
                                <x-ui.number-input name="amount" :value="max(50000, (int) $booking->dp_required_amount)" mode="currency" size="sm" :required="true" />
                            </div>
                            <div>
                                <label class="bms-label">Bukti Transfer (Wajib jika Transfer)</label>
                                <input type="file" name="proof_file" accept=".jpg,.jpeg,.png,.webp,.pdf" class="text-xs text-slate-600">
                            </div>
                        </div>
                        <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">Kirim Pembayaran DP</button>
                    </form>
                @endif

                <div class="space-y-3">
                    @forelse ($booking->payments as $pay)
                        <div class="rounded-lg border border-slate-200 p-3.5 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="font-bold text-slate-900">{{ $pay->payment_number }}</span>
                                    • {{ strtoupper($pay->payment_method) }} • <strong>{{ Format::rupiah($pay->amount) }}</strong>
                                </div>
                                <x-ui.badge :variant="$pay->statusEnum()->badgeVariant()">{{ $pay->statusEnum()->label() }}</x-ui.badge>
                            </div>

                            @if ($pay->proofFile)
                                <div class="mt-2">
                                    <a href="{{ route('tenant.files.stream', $pay->proofFile->uuid) }}" target="_blank" class="text-indigo-600 underline font-medium">Lihat Bukti Transfer Privat</a>
                                </div>
                            @endif

                            @if ($pay->status === 'waiting_verification' && auth()->user()?->can('verify', $pay))
                                <div class="mt-3 flex gap-2 border-t border-slate-100 pt-3">
                                    <form method="POST" action="{{ route('booking-payments.verify', $pay) }}">
                                        @csrf
                                        <input type="hidden" name="decision" value="approve">
                                        <button type="submit" class="bms-btn-primary !py-1 !px-3 !text-xs">Setujui & Konfirmasi DP</button>
                                    </form>
                                    <form method="POST" action="{{ route('booking-payments.verify', $pay) }}">
                                        @csrf
                                        <input type="hidden" name="decision" value="reject">
                                        <input type="hidden" name="notes" value="Bukti transfer tidak terbaca / belum masuk mutasi">
                                        <button type="submit" class="bms-btn-danger !py-1 !px-3 !text-xs">Tolak Bukti</button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="text-xs text-slate-500">Belum ada catatan pembayaran DP.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Ubah Jadwal, Batalkan, & Riwayat Status -->
        <div class="space-y-6">
            @if (!in_array($booking->status, ['checked_in', 'completed', 'cancelled', 'expired'], true))
                @can('update', $booking)
                    <div class="bms-card p-5">
                        <h3 class="text-sm font-semibold text-slate-900 mb-3">Ubah Jadwal (Reschedule)</h3>
                        <form method="POST" action="{{ route('bookings.reschedule', $booking) }}" class="space-y-3">
                            @csrf
                            @method('PATCH')
                            <div>
                                <label class="bms-label">Tanggal Baru *</label>
                                <input type="date" name="booking_date" value="{{ $booking->booking_date?->toDateString() }}" required class="bms-input">
                            </div>
                            <div>
                                <label class="bms-label">Jam Slot Baru *</label>
                                <select name="booking_time" class="bms-select">
                                    @foreach (['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'] as $tm)
                                        <option value="{{ $tm }}" @selected(substr((string) $booking->booking_time, 0, 5) === $tm)>{{ $tm }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="bms-btn-secondary w-full">Simpan Jadwal Baru</button>
                        </form>
                    </div>
                @endcan

                @can('cancel', $booking)
                    <div class="bms-card p-5">
                        <h3 class="text-sm font-semibold text-rose-700 mb-3">Batalkan Booking</h3>
                        <form method="POST" action="{{ route('bookings.cancel', $booking) }}" data-confirm="Batalkan jadwal booking ini?" class="space-y-3">
                            @csrf
                            <div>
                                <label class="bms-label">Alasan Pembatalan *</label>
                                <input type="text" name="reason" required class="bms-input" placeholder="Alasan pembatalan...">
                            </div>
                            <button type="submit" class="bms-btn-danger w-full">Batalkan Booking</button>
                        </form>
                    </div>
                @endcan
            @endif

            <div class="bms-card p-5">
                <h3 class="text-sm font-semibold text-slate-900 mb-3">Riwayat Status Booking</h3>
                <div class="space-y-3 text-xs">
                    @foreach ($booking->statusHistories as $hist)
                        <div class="border-l-2 border-indigo-500 pl-3">
                            <div class="font-semibold text-slate-900">{{ $hist->to_status }}</div>
                            <div class="text-slate-600">{{ $hist->notes }}</div>
                            <div class="text-[11px] text-slate-400">{{ Format::tanggalWaktu($hist->created_at) }} • {{ $hist->changer?->name ?? 'Sistem' }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
