@php
    use App\Support\Format;
@endphp
<x-layouts.app title="Pusat Notifikasi & Pesan WhatsApp">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Pusat Notifikasi & Pengiriman WhatsApp</h1>
            <p class="mt-1 text-sm text-slate-500">Pantau pemberitahuan status servis 6 momen penting dan kirim pesan WhatsApp dinamis sekali klik ke pelanggan atau PIC armada.</p>
        </div>
    </div>

    @if (auth()->user()?->isOwner() || auth()->user()?->hasRole('manager'))
        <div class="bms-card mb-6 p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Adapter WhatsApp Business API Otomatis (Phase 4E)</h2>
                    <p class="text-xs text-slate-500">Kredensial tersimpan terenkripsi di server dan pengiriman diproses melalui antrean (Queue) ber-idempotency.</p>
                </div>
                <x-ui.badge :variant="$waSettings->is_enabled ? 'active' : 'neutral'">
                    {{ $waSettings->is_enabled ? strtoupper($waSettings->provider).' AKTIF' : 'MODE MANUAL / NONAKTIF' }}
                </x-ui.badge>
            </div>
            <form method="POST" action="{{ route('notifications.whatsapp-settings.update') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-4 items-end">
                @csrf
                @method('PUT')
                <div>
                    <label class="bms-label">Provider Adapter</label>
                    <select name="provider" class="bms-select !py-1.5 !text-xs">
                        <option value="sandbox" @selected($waSettings->provider === 'sandbox')>Sandbox / Mock (Dev & Staging)</option>
                        <option value="whatsapp_cloud" @selected($waSettings->provider === 'whatsapp_cloud')>WhatsApp Cloud API Resmi</option>
                    </select>
                </div>
                <div>
                    <label class="bms-label">Nomor Pengirim</label>
                    <input type="text" name="sender_phone_number" value="{{ $waSettings->sender_phone_number }}" placeholder="62811xxxxxxx" class="bms-input !py-1.5 !text-xs">
                </div>
                <div>
                    <label class="bms-label">Batas Retry Queue</label>
                    <x-ui.number-input name="default_max_attempts" :value="$waSettings->default_max_attempts" mode="integer" :min="1" :max="5" size="sm" />
                </div>
                <div class="flex items-center justify-between gap-2">
                    <label class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-700">
                        <input type="checkbox" name="is_enabled" value="1" @checked($waSettings->is_enabled) class="rounded border-slate-300">
                        Aktifkan Otomatis
                    </label>
                    <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">Simpan Adapter</button>
                </div>
            </form>
        </div>
    @endif

    @if (auth()->user()?->hasPermissionTo('notifications.manage'))
        <div class="bms-card mb-6 p-6">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Buat Pesan Notifikasi & Tautan WhatsApp Pelanggan</h2>
            <form method="POST" action="{{ route('notifications.store') }}" class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                @csrf
                <div>
                    <label class="bms-label">Momen Operasional *</label>
                    <select name="event_type" class="bms-select">
                        <option value="booking_confirmed">1. Konfirmasi Booking</option>
                        <option value="dp_verified">2. DP Booking Terverifikasi</option>
                        <option value="estimate_sent">3. Pengiriman Estimasi Biaya</option>
                        <option value="additional_work_requested">4. Persetujuan Pekerjaan Tambahan</option>
                        <option value="ready_for_pickup">5. Kendaraan Lulus QC & Siap Diambil</option>
                        <option value="invoice_issued">6. Penerbitan Invoice & Tagihan</option>
                    </select>
                </div>
                <div>
                    <label class="bms-label">Kaitkan Work Order (Opsional)</label>
                    <select name="work_order_id" class="bms-select">
                        <option value="">-- Tanpa WO Spesifik --</option>
                        @foreach ($recentWorkOrders as $woOpt)
                            <option value="{{ $woOpt->id }}">{{ $woOpt->wo_number }} — {{ $woOpt->vehicle?->plate_number }} ({{ $woOpt->customer?->name }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="bms-label">Pelanggan (Opsional)</label>
                    <select name="customer_id" class="bms-select">
                        <option value="">-- Pilih Pelanggan --</option>
                        @foreach ($customers as $custOpt)
                            <option value="{{ $custOpt->id }}">{{ $custOpt->name }} ({{ $custOpt->phone }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="bms-label">Nama Penerima</label>
                    <input type="text" name="recipient_name" placeholder="Nama Pelanggan / PIC" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Nomor WhatsApp Penerima</label>
                    <input type="text" name="recipient_contact" placeholder="0812xxxxxxxx" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Judul Singkat *</label>
                    <input type="text" name="title" required placeholder="Kendaraan B 1234 XYZ Siap Diambil" class="bms-input">
                </div>
                <div class="sm:col-span-3">
                    <label class="bms-label">Isi Pesan Bahasa Indonesia *</label>
                    <textarea name="message" rows="2" required placeholder="Halo Bpk/Ibu, kendaraan Anda telah selesai diservis dan lulus pemeriksaan QC..." class="bms-input"></textarea>
                </div>
                <div class="sm:col-span-3 flex justify-end">
                    <button type="submit" class="bms-btn-primary">Simpan & Hasilkan Tautan WhatsApp</button>
                </div>
            </form>
        </div>
    @endif

    <div class="space-y-3">
        @forelse ($notifications as $notif)
            <div class="bms-card p-5 flex flex-wrap items-start justify-between gap-4 {{ $notif->read_at ? 'opacity-80' : 'ring-1 ring-blue-400/40' }}">
                <div class="space-y-1 max-w-3xl text-xs">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm font-bold text-slate-900">{{ $notif->title }}</span>
                        <x-ui.badge :variant="$notif->read_at ? 'neutral' : 'info'">{{ $notif->read_at ? 'Sudah Dibaca' : 'Baru' }}</x-ui.badge>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">{{ $notif->event_type }}</span>
                    </div>
                    <p class="whitespace-pre-line text-slate-700 leading-relaxed">{{ $notif->message }}</p>
                    <div class="text-[11px] text-slate-400">
                        Penerima: {{ $notif->recipient_name ?? $notif->customer?->name ?? '-' }} ({{ $notif->recipient_contact ?? '-' }}) •
                        {{ Format::tanggalWaktu($notif->sent_at ?? $notif->created_at) }}
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($notif->whatsapp_url)
                        <a href="{{ $notif->whatsapp_url }}" target="_blank" rel="noopener" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">
                            Kirim via WhatsApp ↗
                        </a>
                    @endif
                    @if (! $notif->read_at)
                        <form method="POST" action="{{ route('notifications.read', $notif) }}">
                            @csrf
                            <button type="submit" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Tandai Dibaca</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="bms-card p-8">
                <x-ui.empty-state title="Belum ada riwayat notifikasi" description="Notifikasi otomatis (seperti Kendaraan Lulus QC & Siap Diambil) maupun pesan WhatsApp manual akan tampil di sini." />
            </div>
        @endforelse

        @if ($notifications->hasPages())
            <div class="pt-2">{{ $notifications->links() }}</div>
        @endif
    </div>
</x-layouts.app>
