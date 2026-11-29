@php use App\Support\Format; @endphp
<x-layouts.app title="Manajemen DP & Verifikasi Transfer">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'DP & Verifikasi Bayar']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Verifikasi Pembayaran DP & Pengaturan Kebijakan DP</h1>
            <p class="text-sm text-slate-500">Kelola verifikasi bukti transfer pelanggan, pengembalian dana, serta aturan DP bengkel.</p>
        </div>
        @if (auth()->user()?->hasPermissionTo('dp_settings.manage'))
            <button type="button" x-data x-on:click="$dispatch('open-modal', 'dp-settings-modal')" class="bms-btn-primary">Pengaturan Kebijakan DP</button>
        @endif
    </div>

    <div class="bms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead>
                    <tr>
                        <th class="bms-th">No. Pembayaran</th>
                        <th class="bms-th">Booking & Pelanggan</th>
                        <th class="bms-th">Metode & Nominal</th>
                        <th class="bms-th">Bukti</th>
                        <th class="bms-th">Status</th>
                        <th class="bms-th text-right">Aksi Verifikasi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($payments as $pay)
                        <tr>
                            <td class="bms-td">
                                <div class="font-bold text-slate-900">{{ $pay->payment_number }}</div>
                                <div class="text-xs text-slate-400">{{ Format::tanggalWaktu($pay->created_at) }}</div>
                            </td>
                            <td class="bms-td text-xs">
                                @if ($pay->booking)
                                    <a href="{{ route('bookings.show', $pay->booking) }}" class="font-semibold text-indigo-600 hover:underline">{{ $pay->booking->booking_number }}</a>
                                    <div class="text-slate-500">{{ $pay->booking->customer?->name }} ({{ $pay->booking->vehicle?->plate_number }})</div>
                                @endif
                            </td>
                            <td class="bms-td text-xs">
                                <div class="font-semibold text-slate-900">{{ Format::rupiah($pay->amount) }}</div>
                                <div class="text-slate-500">{{ strtoupper($pay->payment_method) }}</div>
                            </td>
                            <td class="bms-td text-xs">
                                @if ($pay->proofFile)
                                    <a href="{{ route('tenant.files.stream', $pay->proofFile->uuid) }}" target="_blank" class="text-indigo-600 underline">Buka Bukti</a>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="bms-td">
                                <x-ui.badge :variant="$pay->statusEnum()->badgeVariant()">{{ $pay->statusEnum()->label() }}</x-ui.badge>
                            </td>
                            <td class="bms-td text-right">
                                @if ($pay->status === 'waiting_verification' && auth()->user()?->can('verify', $pay))
                                    <div class="inline-flex gap-1.5">
                                        <form method="POST" action="{{ route('booking-payments.verify', $pay) }}">
                                            @csrf
                                            <input type="hidden" name="decision" value="approve">
                                            <button type="submit" class="bms-btn-primary !py-1 !px-2.5 !text-xs">Terima</button>
                                        </form>
                                        <form method="POST" action="{{ route('booking-payments.verify', $pay) }}">
                                            @csrf
                                            <input type="hidden" name="decision" value="reject">
                                            <button type="submit" class="bms-btn-danger !py-1 !px-2.5 !text-xs">Tolak</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="text-xs text-slate-400">{{ $pay->verifier?->name ?? '-' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6"><x-ui.empty-state title="Belum ada transaksi pembayaran DP" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $payments->links() }}</div>
    </div>

    @if (auth()->user()?->hasPermissionTo('dp_settings.manage'))
        <x-ui.modal name="dp-settings-modal" title="Pengaturan Kebijakan DP Booking Bengkel" maxWidth="max-w-xl">
            <form method="POST" action="{{ route('dp-settings.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="bms-label">Mode Kebijakan DP *</label>
                        <select name="dp_mode" class="bms-select">
                            <option value="none" @selected($dpSetting->dp_mode === 'none')>Tanpa DP</option>
                            <option value="optional" @selected($dpSetting->dp_mode === 'optional')>DP Opsional</option>
                            <option value="mandatory" @selected($dpSetting->dp_mode === 'mandatory')>DP Wajib</option>
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Cara Perhitungan *</label>
                        <select name="calculation_type" class="bms-select">
                            <option value="fixed" @selected($dpSetting->calculation_type === 'fixed')>Nominal Tetap (Rp)</option>
                            <option value="percentage" @selected($dpSetting->calculation_type === 'percentage')>Persentase Estimasi (%)</option>
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Nominal Tetap (Rp) *</label>
                        <x-ui.number-input name="fixed_amount" :value="$dpSetting->fixed_amount" mode="currency" :required="true" />
                    </div>
                    <div>
                        <label class="bms-label">Persentase (%) *</label>
                        <x-ui.number-input name="percentage_value" :value="$dpSetting->percentage_value" mode="decimal" suffix="%" :required="true" />
                    </div>
                    <div>
                        <label class="bms-label">Batas Waktu Bayar (Menit) *</label>
                        <x-ui.number-input name="payment_deadline_minutes" :value="$dpSetting->payment_deadline_minutes" suffix="menit" :required="true" />
                    </div>
                    <div>
                        <label class="bms-label">Batas Refund Gratis (Jam) *</label>
                        <x-ui.number-input name="refundable_before_hours" :value="$dpSetting->refundable_before_hours" suffix="jam" :required="true" />
                    </div>
                </div>
                <div>
                    <label class="bms-label">Catatan Kebijakan Pengembalian Dana</label>
                    <textarea name="refund_policy_notes" rows="2" class="bms-input">{{ $dpSetting->refund_policy_notes }}</textarea>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="submit" class="bms-btn-primary">Simpan Pengaturan DP</button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</x-layouts.app>
