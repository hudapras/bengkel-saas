@php use App\Support\Format; @endphp
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Persetujuan Estimasi {{ $estimate->estimate_number }} — {{ $estimate->tenant?->name }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ios-mesh-bg min-h-full py-8 px-4 font-sans text-slate-900 antialiased">
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="bms-card p-6 border-t-4 border-t-indigo-600">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wider text-indigo-600">{{ $estimate->tenant?->name }} • {{ $estimate->branch?->name }}</div>
                    <h1 class="mt-1 text-xl font-bold text-slate-900">Persetujuan Estimasi Biaya Servis</h1>
                    <p class="mt-1 text-xs text-slate-500">
                        No. Estimasi: <strong>{{ $estimate->estimate_number }} ({{ $version->version_code }})</strong> •
                        Work Order: <strong>{{ $estimate->workOrder?->wo_number }}</strong>
                    </p>
                </div>
                <x-ui.badge :variant="$version->status === 'approved' ? 'active' : ($version->status === 'rejected' ? 'danger' : 'warning')">
                    {{ strtoupper($version->status) }}
                </x-ui.badge>
            </div>

            <div class="mt-4 grid grid-cols-1 gap-3 rounded-xl bg-slate-50 p-4 text-xs sm:grid-cols-3">
                <div>
                    <div class="text-slate-500">Penerima Persetujuan</div>
                    <div class="font-semibold text-slate-900">{{ $tokenModel->recipient_name }}</div>
                </div>
                <div>
                    <div class="text-slate-500">Kendaraan</div>
                    <div class="font-semibold text-slate-900">{{ $estimate->vehicle?->plate_number }} — {{ $estimate->vehicle?->brand }} {{ $estimate->vehicle?->model }}</div>
                </div>
                <div>
                    <div class="text-slate-500">Batas Waktu Tautan</div>
                    <div class="font-semibold text-slate-900">{{ Format::tanggalWaktu($tokenModel->expires_at) }}</div>
                </div>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <ul class="list-disc pl-5 text-xs space-y-0.5">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Rincian Item Estimasi -->
        <div class="bms-card overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-4 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">Rincian Pekerjaan & Suku Cadang ({{ $version->version_code }})</h2>
                <span class="text-sm font-bold text-indigo-700">{{ Format::rupiah($version->grand_total) }}</span>
            </div>

            @if ($version->revision_reason)
                <div class="bg-amber-50 border-b border-amber-100 px-6 py-2.5 text-xs text-amber-900">
                    <strong>Alasan Revisi {{ $version->version_code }}:</strong> {{ $version->revision_reason }}
                </div>
            @endif

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead>
                        <tr>
                            <th class="bms-th">Item</th>
                            <th class="bms-th">Qty</th>
                            <th class="bms-th">Harga Satuan</th>
                            <th class="bms-th">PPN</th>
                            <th class="bms-th text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($version->items as $it)
                            <tr>
                                <td class="bms-td">
                                    <div class="font-semibold text-slate-900">
                                        {{ $it->item_name }}
                                        @if ($it->is_additional)
                                            <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">Tambahan</span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] uppercase text-slate-400">{{ $it->item_type }}</div>
                                </td>
                                <td class="bms-td">{{ $it->qty }}</td>
                                <td class="bms-td">{{ Format::rupiah($it->unit_price) }}</td>
                                <td class="bms-td">{{ Format::rupiah($it->tax_amount) }}</td>
                                <td class="bms-td text-right font-semibold">{{ Format::rupiah($it->subtotal) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-slate-200 bg-slate-50 px-6 py-4 space-y-1.5 text-xs">
                <div class="flex justify-between"><span>Subtotal Jasa:</span><span>{{ Format::rupiah($version->subtotal_services) }}</span></div>
                <div class="flex justify-between"><span>Subtotal Suku Cadang:</span><span>{{ Format::rupiah($version->subtotal_parts) }}</span></div>
                <div class="flex justify-between"><span>Total PPN:</span><span>{{ Format::rupiah($version->tax_amount) }}</span></div>
                <div class="flex justify-between pt-2 border-t border-slate-200 text-sm font-bold text-slate-900">
                    <span>Total Estimasi ({{ $version->version_code }}):</span>
                    <span>{{ Format::rupiah($version->grand_total) }}</span>
                </div>
            </div>
        </div>

        <!-- Panel Verifikasi OTP & Keputusan -->
        <div class="bms-card p-6">
            @if (! $tokenModel->isUsable() || $version->status !== 'sent')
                <div class="rounded-lg bg-slate-100 p-4 text-center text-xs text-slate-700">
                    @if ($tokenModel->used_at || in_array($version->status, ['approved', 'rejected'], true))
                        Keputusan untuk estimasi versi ini telah tercatat (Status: <strong>{{ strtoupper($version->status) }}</strong>).
                    @elseif ($tokenModel->revoked_at)
                        Tautan ini sudah digantikan oleh versi estimasi yang lebih baru.
                    @elseif ($tokenModel->isExpired())
                        Masa berlaku tautan persetujuan ini telah berakhir. Silakan hubungi Service Advisor bengkel.
                    @else
                        Tautan ini tidak dapat digunakan karena telah melewati batas percobaan OTP.
                    @endif
                </div>
            @elseif ($tokenModel->otp_verified_at === null)
                <h3 class="text-sm font-bold text-slate-900">Langkah 1: Verifikasi Kode Keamanan OTP</h3>
                <p class="mt-1 text-xs text-slate-500">Masukkan 6 digit kode OTP yang dikirimkan oleh Service Advisor bengkel untuk membuka tombol persetujuan.</p>
                <form method="POST" action="{{ route('public.estimate-approval.verify-otp', $plainToken) }}" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <label class="bms-label">Kode OTP (6 Digit) *</label>
                        <input type="text" name="otp_code" maxlength="6" required class="bms-input !w-44 tracking-widest font-bold text-center" placeholder="000000">
                    </div>
                    <button type="submit" class="bms-btn-primary">Verifikasi OTP</button>
                </form>
            @else
                <h3 class="text-sm font-bold text-emerald-800">OTP Terverifikasi — Langkah 2: Konfirmasi Keputusan Anda</h3>
                <p class="mt-1 text-xs text-slate-500">Pekerjaan bengkel hanya akan dimulai apabila Anda menyetujui rincian estimasi di atas.</p>
                <form method="POST" action="{{ route('public.estimate-approval.decide', $plainToken) }}" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label class="bms-label">Catatan Tambahan / Alasan (Wajib diisi bila menolak)</label>
                        <textarea name="notes" rows="2" class="bms-input !text-xs" placeholder="Contoh: Setuju dikerjakan sesuai estimasi..."></textarea>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <button type="submit" name="decision" value="approved" class="bms-btn-primary">
                            Setujui Estimasi ({{ Format::rupiah($version->grand_total) }})
                        </button>
                        <button type="submit" name="decision" value="rejected" class="rounded-lg border border-rose-300 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer">
                            Tolak Estimasi
                        </button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</body>
</html>
