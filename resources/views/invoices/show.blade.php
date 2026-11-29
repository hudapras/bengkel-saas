@php use App\Support\Format; @endphp
<x-layouts.app :title="'Invoice: '.$invoice->invoice_number">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Invoice & Kasir', 'url' => route('invoices.index')],
        ['label' => $invoice->invoice_number],
    ]" />

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl font-bold text-slate-900">{{ $invoice->invoice_number }}</h1>
                <x-ui.badge :variant="$invoice->statusEnum()->badgeVariant()">{{ $invoice->statusEnum()->label() }}</x-ui.badge>
                @if ($invoice->replacesInvoice)
                    <span class="text-xs text-slate-500">(Menggantikan {{ $invoice->replacesInvoice->invoice_number }})</span>
                @endif
            </div>
            <p class="mt-1 text-sm text-slate-500">
                Work Order: <a href="{{ route('work-orders.show', $invoice->work_order_id) }}" class="font-semibold text-blue-600 hover:underline">{{ $invoice->workOrder?->wo_number }}</a> •
                {{ $invoice->customer?->name }} ({{ $invoice->vehicle?->plate_number }})
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('invoices.print-a4', $invoice) }}" target="_blank" class="bms-btn-secondary">Cetak A4</a>
            <a href="{{ route('invoices.print-thermal', $invoice) }}" target="_blank" class="bms-btn-secondary">Cetak Struk Termal</a>
            @if ($invoice->status !== 'voided' && auth()->user()?->can('void', $invoice))
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'void-invoice-modal')" class="bms-btn-danger">Void & Terbitkan Ulang</button>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <!-- Rincian Tagihan -->
        <div class="space-y-6 lg:col-span-2">
            <div class="bms-card overflow-hidden">
                <div class="border-b border-white/75 px-6 py-4 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900">Rincian Jasa & Suku Cadang Ditagihkan</h2>
                    <span class="text-xs text-slate-500">Terbit: {{ Format::tanggalWaktu($invoice->issued_at) }}</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-white/70 text-xs">
                        <thead>
                            <tr>
                                <th class="bms-th">Item</th>
                                <th class="bms-th">Qty</th>
                                <th class="bms-th">Harga Satuan</th>
                                <th class="bms-th">Diskon</th>
                                <th class="bms-th">PPN</th>
                                <th class="bms-th text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/50">
                            @foreach ($invoice->items as $it)
                                <tr>
                                    <td class="bms-td">
                                        <div class="font-semibold text-slate-900">{{ $it->item_name }}</div>
                                        <div class="text-[11px] uppercase text-slate-400">{{ $it->item_type }} {{ $it->item_code_snapshot ? '• '.$it->item_code_snapshot : '' }}</div>
                                    </td>
                                    <td class="bms-td">{{ number_format((float) $it->qty, 2, ',', '.') }}</td>
                                    <td class="bms-td">{{ Format::rupiah($it->unit_price) }}</td>
                                    <td class="bms-td">{{ Format::rupiah($it->discount_amount) }}</td>
                                    <td class="bms-td">{{ Format::rupiah($it->tax_amount) }}</td>
                                    <td class="bms-td text-right font-bold">{{ Format::rupiah($it->subtotal) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-white/80 bg-white/45 px-6 py-4 space-y-1.5 text-xs">
                    <div class="flex justify-between"><span>Subtotal Jasa:</span><span>{{ Format::rupiah($invoice->subtotal_services) }}</span></div>
                    <div class="flex justify-between"><span>Subtotal Suku Cadang:</span><span>{{ Format::rupiah($invoice->subtotal_parts) }}</span></div>
                    <div class="flex justify-between"><span>Total PPN:</span><span>{{ Format::rupiah($invoice->tax_amount) }}</span></div>
                    <div class="flex justify-between pt-2 border-t border-slate-200/70 font-bold text-slate-900 text-sm">
                        <span>Grand Total Invoice:</span><span>{{ Format::rupiah($invoice->grand_total) }}</span>
                    </div>
                    <div class="flex justify-between text-blue-700 font-semibold">
                        <span>Alokasi Uang Muka (DP Booking):</span><span>- {{ Format::rupiah($invoice->dp_allocated_amount) }}</span>
                    </div>
                    <div class="flex justify-between text-emerald-700 font-semibold">
                        <span>Pembayaran Diterima:</span><span>- {{ Format::rupiah($invoice->paid_amount) }}</span>
                    </div>
                    @if ((float) $invoice->overpayment_amount > 0)
                        <div class="flex justify-between text-amber-700 font-semibold">
                            <span>Kelebihan Bayar (Dapat Direfund):</span><span>{{ Format::rupiah($invoice->overpayment_amount) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between pt-2 border-t border-slate-200/70 font-extrabold text-base {{ (float) $invoice->balance_due > 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                        <span>Sisa Tagihan (Balance Due):</span><span>{{ Format::rupiah($invoice->balance_due) }}</span>
                    </div>
                </div>
            </div>

            <!-- Riwayat Pembayaran & Refund -->
            <div class="bms-card p-6 space-y-3">
                <h3 class="text-sm font-bold text-slate-900">Riwayat Pembayaran & Alokasi DP</h3>
                @foreach ($invoice->dpAllocations as $al)
                    <div class="flex items-center justify-between rounded-xl border border-blue-200/80 bg-blue-50/60 px-4 py-2.5 text-xs">
                        <div><strong>Alokasi DP {{ $al->bookingPayment?->payment_number }}</strong> ({{ strtoupper($al->status) }})</div>
                        <div class="font-bold text-blue-800">{{ Format::rupiah($al->amount) }}</div>
                    </div>
                @endforeach

                @forelse ($invoice->payments as $pay)
                    <div class="rounded-2xl border border-white/85 bg-white/55 p-4 text-xs space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-bold text-slate-900">{{ $pay->payment_number }}</span> •
                                {{ strtoupper($pay->payment_method) }} • Diterima: <strong>{{ Format::rupiah($pay->amount) }}</strong>
                                @if ((float) $pay->refunded_amount > 0)
                                    (Direfund: {{ Format::rupiah($pay->refunded_amount) }})
                                @endif
                            </div>
                            <x-ui.badge :variant="$pay->status === 'success' ? 'active' : 'warning'">{{ strtoupper($pay->status) }}</x-ui.badge>
                        </div>

                        @if (in_array($pay->status, ['success', 'partially_refunded'], true) && auth()->user()?->can('pay', $invoice))
                            @php $maxRef = max(0, round((float) $pay->amount - (float) $pay->refunded_amount, 2)); @endphp
                            @if ($maxRef > 0)
                                <form method="POST" action="{{ route('invoice-payments.refund', $pay) }}" class="pt-2 border-t border-slate-200/60 grid grid-cols-1 gap-2 sm:grid-cols-4 items-end">
                                    @csrf
                                    <div>
                                        <label class="bms-label">Nominal Refund</label>
                                        <x-ui.number-input name="amount" :value="(float) $pay->overpayment_amount > 0 ? $pay->overpayment_amount : $maxRef" mode="currency" size="sm" :required="true" />
                                    </div>
                                    <input type="hidden" name="refund_method" value="{{ $pay->payment_method === 'payment_gateway' ? 'payment_gateway' : 'cash' }}">
                                    <div class="sm:col-span-2">
                                        <label class="bms-label">Alasan Refund *</label>
                                        <input type="text" name="reason" required placeholder="Kembalian lebih bayar / koreksi..." class="bms-input !py-1.5 !text-xs">
                                    </div>
                                    <button type="submit" class="bms-btn-secondary !py-1.5 !text-xs">Proses Refund</button>
                                </form>
                            @endif
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-slate-500">Belum ada pembayaran kasir langsung pada invoice ini.</p>
                @endforelse
            </div>
        </div>

        <!-- Panel Kasir Pembayaran & Persetujuan Tempo Manager -->
        <div class="space-y-6">
            @if ($invoice->status !== 'voided' && (float) $invoice->balance_due > 0 && auth()->user()?->can('requestOnlinePayment', $invoice))
                <div class="bms-card p-6 space-y-3">
                    <h3 class="text-base font-bold text-slate-900">Pembayaran Online (Payment Gateway)</h3>
                    <p class="text-xs text-slate-500">Buat tautan pembayaran online penuh maupun bertahap (parsial) langsung ke merchant bengkel.</p>
                    <form method="POST" action="{{ route('invoices.online-payments.store', $invoice) }}" class="space-y-3">
                        @csrf
                        <div>
                            <label class="bms-label">Nominal Pembayaran Online (Rp) *</label>
                            <x-ui.number-input name="amount" :value="$invoice->balance_due" mode="currency" :required="true" />
                        </div>
                        <button type="submit" class="bms-btn-primary w-full">Buat Sesi Pembayaran Online</button>
                    </form>
                </div>
            @endif

            @if ($invoice->status !== 'voided' && (float) $invoice->balance_due > 0 && auth()->user()?->can('pay', $invoice))
                <div class="bms-card p-6 space-y-4">
                    <h3 class="text-base font-bold text-slate-900">Terima Pembayaran Pelanggan</h3>
                    <form method="POST" action="{{ route('invoices.payments.store', $invoice) }}" enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        <div>
                            <label class="bms-label">Metode Pembayaran *</label>
                            <select name="payment_method" class="bms-select">
                                <option value="cash">Tunai (Cash)</option>
                                <option value="qris">QRIS</option>
                                <option value="edc_card">Kartu Debit / Kredit (EDC)</option>
                                <option value="manual_transfer">Transfer Bank</option>
                            </select>
                        </div>
                        <div>
                            <label class="bms-label">Nominal Diterima (Rp) *</label>
                            <x-ui.number-input name="amount" :value="$invoice->balance_due" mode="currency" :required="true" />
                        </div>
                        <div>
                            <label class="bms-label">No. Referensi / Bukti (Opsional)</label>
                            <input type="text" name="payment_reference" class="bms-input !text-xs" placeholder="Ref QRIS / mutasi bank...">
                        </div>
                        <button type="submit" class="bms-btn-primary w-full">Simpan Pembayaran</button>
                    </form>
                </div>
            @endif

            @if ($invoice->status !== 'voided' && (float) $invoice->balance_due > 0 && auth()->user()?->can('approveCredit', $invoice))
                <div class="bms-card p-6 space-y-3">
                    <h3 class="text-sm font-bold text-slate-900">Persetujuan Pembayaran Tempo (Khusus Manager/Owner)</h3>
                    <p class="text-xs text-slate-500">Menyetujui piutang tempo mengizinkan kendaraan diserahkan dan Work Order diselesaikan sebelum lunas tunai.</p>
                    <form method="POST" action="{{ route('invoices.approve-credit', $invoice) }}" class="space-y-3">
                        @csrf
                        <div>
                            <label class="bms-label">Tanggal Jatuh Tempo *</label>
                            <input type="date" name="due_date" value="{{ now()->addDays(30)->toDateString() }}" required class="bms-input">
                        </div>
                        <div>
                            <label class="bms-label">Catatan Persetujuan</label>
                            <input type="text" name="notes" class="bms-input !text-xs" placeholder="Tagihan bulanan armada / pelanggan prioritas">
                        </div>
                        <button type="submit" class="bms-btn-secondary w-full">Setujui Tempo Piutang</button>
                    </form>
                </div>
            @endif
        </div>
    </div>

    @if ($invoice->status !== 'voided' && auth()->user()?->can('void', $invoice))
        <x-ui.modal name="void-invoice-modal" title="Batalkan (Void) & Terbitkan Ulang Invoice">
            <form method="POST" action="{{ route('invoices.void', $invoice) }}" class="space-y-4">
                @csrf
                <p class="text-xs text-slate-600">Sesuai aturan akuntansi, invoice terbit tidak pernah dihapus permanen. Alokasi DP akan dikembalikan otomatis dan dapat langsung diterbitkan ulang.</p>
                <div>
                    <label class="bms-label">Alasan Pembatalan Invoice (Wajib) *</label>
                    <textarea name="reason" rows="2" required class="bms-input" placeholder="Contoh: Koreksi diskon / penambahan item pekerjaan..."></textarea>
                </div>
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800">
                    <input type="checkbox" name="reissue" value="1" checked class="rounded border-slate-300 text-blue-600">
                    <span>Langsung terbitkan ulang (Reissue) invoice baru dari item Work Order saat ini</span>
                </label>
                <div class="flex justify-end">
                    <button type="submit" class="bms-btn-danger">Konfirmasi Void Invoice</button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</x-layouts.app>
