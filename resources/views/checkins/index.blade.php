@php use App\Support\Format; @endphp
<x-layouts.app title="Vehicle Check-in & Inspeksi">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Check-in Kendaraan']]" />

    <div class="mb-6">
        <h1 class="text-xl font-bold text-slate-900">Penerimaan Kendaraan (Check-in) & Inspeksi Awal</h1>
        <p class="text-sm text-slate-500">Catat kondisi fisik kendaraan, checklist snapshot sesuai jenis kendaraan, unggah foto multi-sudut, verifikasi odometer, dan terbitkan Work Order.</p>
    </div>

    @can('create', App\Models\VehicleCheckin::class)
        <div class="bms-card mb-8 p-6">
            <h2 class="text-base font-bold text-slate-900 mb-4">
                {{ $selectedBooking ? 'Proses Check-in dari Booking: '.$selectedBooking->booking_number : 'Formulir Check-in Kendaraan Baru' }}
            </h2>

            <form method="POST" action="{{ route('checkins.store') }}" enctype="multipart/form-data" class="space-y-5">
                @csrf
                @if ($selectedBooking)
                    <input type="hidden" name="booking_id" value="{{ $selectedBooking->id }}">
                    <div class="rounded-lg bg-indigo-50 p-3.5 text-xs text-indigo-900">
                        Booking: <strong>{{ $selectedBooking->booking_number }}</strong> •
                        Pelanggan: <strong>{{ $selectedBooking->customer?->name }}</strong> •
                        Kendaraan: <strong>{{ $selectedBooking->vehicle?->plate_number }} ({{ $selectedBooking->vehicle?->brand }} {{ $selectedBooking->vehicle?->model }})</strong>
                    </div>
                @else
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                            <label class="bms-label">Dari Booking Terkonfirmasi (Opsional)</label>
                            <select name="booking_id" class="bms-select">
                                <option value="">-- Check-in Langsung Tanpa Booking --</option>
                                @foreach ($readyBookings as $rb)
                                    <option value="{{ $rb->id }}">{{ $rb->booking_number }} — {{ $rb->vehicle?->plate_number }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="bms-label">Pelanggan (Jika Tanpa Booking) *</label>
                            <select name="customer_id" class="bms-select">
                                @foreach ($customers as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->phone }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="bms-label">Kendaraan (Jika Tanpa Booking) *</label>
                            <select name="vehicle_id" class="bms-select">
                                @foreach ($vehicles as $v)
                                    <option value="{{ $v->id }}">{{ $v->plate_number }} — {{ $v->brand }} {{ $v->model }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label class="bms-label">Odometer Masuk (km) *</label>
                        <x-ui.number-input name="odometer_value" :value="$selectedBooking?->vehicle?->current_odometer ?? 0" suffix="km" :required="true" />
                    </div>
                    <div>
                        <label class="bms-label">Level Bahan Bakar</label>
                        <select name="fuel_level" class="bms-select">
                            <option value="half">1/2 (Setengah)</option>
                            <option value="quarter">1/4</option>
                            <option value="three_quarter">3/4</option>
                            <option value="full">Penuh (Full)</option>
                            <option value="empty">Hampir Habis (E)</option>
                            <option value="not_applicable">Tidak Berlaku (EV)</option>
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Target Estimasi Selesai</label>
                        <input type="datetime-local" name="target_completion_at" class="bms-input">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="bms-label">Keluhan Pelanggan *</label>
                        <textarea name="customer_complaint" rows="2" required class="bms-input">{{ old('customer_complaint', $selectedBooking?->complaint) }}</textarea>
                    </div>
                    <div>
                        <label class="bms-label">Catatan Kondisi Fisik & Service Advisor</label>
                        <textarea name="advisor_notes" rows="2" class="bms-input" placeholder="Catatan baret halus, barang berharga di kabin, dll."></textarea>
                    </div>
                </div>

                <!-- Checklist Inspeksi Snapshot -->
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600 mb-2">Checklist Inspeksi Kendaraan (Disimpan Sebagai Snapshot Historis)</h3>
                    <div class="grid grid-cols-1 gap-2.5 md:grid-cols-2">
                        @foreach ($checklistTemplate as $idx => $itemLabel)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 p-3 text-xs">
                                <input type="hidden" name="checklist_items[{{ $idx }}][item_name]" value="{{ $itemLabel }}">
                                <span class="font-medium text-slate-800">{{ $itemLabel }}</span>
                                <div class="flex items-center gap-2">
                                    <select name="checklist_items[{{ $idx }}][result_status]" class="bms-select !py-1 !text-xs !w-36">
                                        <option value="good">Baik</option>
                                        <option value="attention">Perlu Perhatian</option>
                                        <option value="damaged">Rusak</option>
                                        <option value="not_applicable">Tidak Berlaku</option>
                                    </select>
                                    <input type="text" name="checklist_items[{{ $idx }}][notes]" placeholder="Catatan..." class="bms-input !py-1 !text-xs !w-36">
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Upload Foto Multi-Sudut -->
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600 mb-2">Dokumentasi Foto Kendaraan (Tersimpan Privat per Tenant)</h3>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($photoCategories as $key => $label)
                            <div class="rounded-lg border border-slate-200 p-3 text-xs">
                                <label class="font-semibold text-slate-800 block mb-1">{{ $label }}</label>
                                <input type="file" name="photos[{{ $key }}]" accept=".jpg,.jpeg,.png,.webp" class="w-full text-[11px] text-slate-600">
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="flex justify-end pt-2">
                    <button type="submit" class="bms-btn-primary">Simpan Check-in & Terbitkan Work Order</button>
                </div>
            </form>
        </div>
    @endcan

    <!-- Riwayat Check-in -->
    <div class="bms-card overflow-hidden">
        <div class="border-b border-slate-200 px-6 py-4 text-sm font-semibold text-slate-900">Riwayat Check-in Kendaraan</div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead>
                    <tr>
                        <th class="bms-th">No. Check-in</th>
                        <th class="bms-th">Waktu</th>
                        <th class="bms-th">Kendaraan & Pelanggan</th>
                        <th class="bms-th">Odometer</th>
                        <th class="bms-th">Work Order</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($checkins as $ci)
                        <tr>
                            <td class="bms-td font-bold text-slate-900">{{ $ci->checkin_number }}</td>
                            <td class="bms-td text-xs">{{ Format::tanggalWaktu($ci->checked_in_at) }}</td>
                            <td class="bms-td text-xs">
                                <div class="font-semibold text-slate-900">{{ $ci->vehicle?->plate_number }}</div>
                                <div class="text-slate-500">{{ $ci->customer?->name }}</div>
                            </td>
                            <td class="bms-td text-xs">{{ number_format($ci->odometer_value, 0, ',', '.') }} {{ $ci->odometer_unit }}</td>
                            <td class="bms-td text-xs">
                                @if ($ci->workOrder)
                                    <a href="{{ route('work-orders.show', $ci->workOrder) }}" class="font-semibold text-indigo-600 hover:underline">{{ $ci->workOrder->wo_number }}</a>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="bms-td text-right">
                                <a href="{{ route('checkins.show', $ci) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6"><x-ui.empty-state title="Belum ada riwayat check-in" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $checkins->links() }}</div>
    </div>
</x-layouts.app>
