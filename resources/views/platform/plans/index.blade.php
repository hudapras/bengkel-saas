@php use App\Support\Format; @endphp
<x-layouts.app title="Paket Langganan SaaS">
    <x-ui.breadcrumb :items="[['label' => 'Platform', 'url' => route('platform.dashboard')], ['label' => 'Paket Langganan']]" />

    <div class="mb-6 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Master Paket Langganan SaaS</h1>
            <p class="text-sm text-slate-500">Atur harga, kuota cabang, dan durasi masa trial untuk tenant bengkel.</p>
        </div>
        <button type="button" x-data x-on:click="$dispatch('open-modal', 'create-plan')" class="bms-btn-primary">+ Tambah Paket</button>
    </div>

    <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
        @foreach ($plans as $plan)
            <div class="bms-card p-6 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-indigo-600">{{ $plan->code }}</span>
                        <x-ui.badge :variant="$plan->is_active ? 'active' : 'inactive'">{{ $plan->is_active ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                    </div>
                    <h3 class="mt-2 text-lg font-bold text-slate-900">{{ $plan->name }}</h3>
                    <div class="mt-2 text-2xl font-extrabold text-slate-900">
                        {{ Format::rupiah($plan->price) }}
                        <span class="text-xs font-normal text-slate-500">/ {{ $plan->billing_cycle === 'yearly' ? 'tahun' : 'bulan' }}</span>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">{{ $plan->description }}</p>
                    <ul class="mt-4 space-y-1.5 text-xs text-slate-700 border-t border-slate-100 pt-4">
                        <li>• Maks. Cabang Termasuk: <strong>{{ $plan->max_branches }} cabang</strong></li>
                        <li>• Masa Trial Default: <strong>{{ $plan->trial_days }} hari</strong></li>
                        <li>• Digunakan oleh: <strong>{{ $plan->subscriptions_count }} subscription</strong></li>
                    </ul>
                </div>
            </div>
        @endforeach
    </div>

    <x-ui.modal name="create-plan" title="Tambah Paket Langganan Baru">
        <form method="POST" action="{{ route('platform.plans.store') }}" class="space-y-4">
            @csrf
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="bms-label">Kode Paket *</label>
                    <input type="text" name="code" required class="bms-input" placeholder="scale-monthly">
                </div>
                <div>
                    <label class="bms-label">Siklus Tagihan *</label>
                    <select name="billing_cycle" class="bms-select">
                        <option value="monthly">Bulanan</option>
                        <option value="yearly">Tahunan</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="bms-label">Nama Paket *</label>
                <input type="text" name="name" required class="bms-input">
            </div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label class="bms-label">Harga (Rp) *</label>
                    <x-ui.number-input name="price" mode="currency" :required="true" placeholder="399.000" />
                </div>
                <div>
                    <label class="bms-label">Maks. Cabang *</label>
                    <x-ui.number-input name="max_branches" value="3" suffix="cabang" :required="true" />
                </div>
                <div>
                    <label class="bms-label">Trial (Hari) *</label>
                    <x-ui.number-input name="trial_days" value="14" suffix="hari" :required="true" />
                </div>
            </div>
            <div>
                <label class="bms-label">Deskripsi</label>
                <textarea name="description" rows="2" class="bms-input"></textarea>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="bms-btn-primary">Simpan Paket</button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.app>
