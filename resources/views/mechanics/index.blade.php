@php use App\Support\Format; @endphp
<x-layouts.app title="Daftar Tugas Mekanik">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Tugas Mekanik'],
    ]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Papan Tugas & Aktivitas Mekanik</h1>
            <p class="text-sm text-slate-500">Daftar pengerjaan kendaraan, pencatatan waktu kerja, foto teknis, dan pengajuan temuan tambahan.</p>
        </div>
    </div>

    <div class="space-y-4">
        @forelse ($assignments as $asg)
            @php $wo = $asg->workOrder; @endphp
            <div class="bms-card p-5 space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('work-orders.show', [$wo, 'tab' => 'mekanik']) }}" class="text-base font-bold text-indigo-700 hover:underline">
                                {{ $wo?->wo_number }}
                            </a>
                            <span class="rounded bg-slate-900 px-2 py-0.5 text-xs font-bold text-white">{{ $wo?->vehicle?->plate_number }}</span>
                            <x-ui.badge :variant="$asg->statusEnum()->badgeVariant()">{{ $asg->statusEnum()->label() }}</x-ui.badge>
                            <x-ui.badge :variant="$wo?->has_approved_estimate ? 'active' : 'warning'">
                                {{ $wo?->has_approved_estimate ? 'Estimasi Disetujui' : 'Menunggu Approval Estimasi' }}
                            </x-ui.badge>
                        </div>
                        <div class="mt-1 text-xs text-slate-600">
                            {{ $wo?->vehicle?->brand }} {{ $wo?->vehicle?->model }} • Mekanik: <strong>{{ $asg->mechanic?->name }}</strong> ({{ strtoupper($asg->assignment_role) }})
                            @if ($asg->workOrderItem)
                                • Fokus Item: <strong>{{ $asg->workOrderItem->item_name }}</strong>
                            @endif
                        </div>
                        <div class="mt-1 text-xs text-slate-500">Keluhan: {{ $wo?->complaint }}</div>
                    </div>

                    @if ($wo && auth()->user()?->can('execute', $asg))
                        <div class="flex flex-wrap gap-2">
                            @if ($asg->status === 'assigned')
                                <form method="POST" action="{{ route('work-orders.mechanic-logs.store', $wo) }}">
                                    @csrf
                                    <input type="hidden" name="mechanic_assignment_id" value="{{ $asg->id }}">
                                    <input type="hidden" name="log_type" value="start">
                                    <button type="submit" class="bms-btn-primary !py-1.5 !px-3 !text-xs">Mulai Kerja</button>
                                </form>
                            @elseif ($asg->status === 'in_progress')
                                <form method="POST" action="{{ route('work-orders.mechanic-logs.store', $wo) }}">
                                    @csrf
                                    <input type="hidden" name="mechanic_assignment_id" value="{{ $asg->id }}">
                                    <input type="hidden" name="log_type" value="pause">
                                    <button type="submit" class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800">Jeda</button>
                                </form>
                                <form method="POST" action="{{ route('work-orders.mechanic-logs.store', $wo) }}">
                                    @csrf
                                    <input type="hidden" name="mechanic_assignment_id" value="{{ $asg->id }}">
                                    <input type="hidden" name="log_type" value="complete">
                                    <button type="submit" class="bms-btn-primary !py-1.5 !px-3 !text-xs">Selesai Kerja</button>
                                </form>
                            @elseif ($asg->status === 'paused')
                                <form method="POST" action="{{ route('work-orders.mechanic-logs.store', $wo) }}">
                                    @csrf
                                    <input type="hidden" name="mechanic_assignment_id" value="{{ $asg->id }}">
                                    <input type="hidden" name="log_type" value="resume">
                                    <button type="submit" class="bms-btn-primary !py-1.5 !px-3 !text-xs">Lanjutkan Kerja</button>
                                </form>
                            @endif
                            <a href="{{ route('work-orders.show', [$wo, 'tab' => 'mekanik']) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                Detail & Temuan Tambahan
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <div class="bms-card p-8">
                <x-ui.empty-state title="Belum ada tugas mekanik yang ditugaskan" description="Tugas pengerjaan akan tampil begitu Service Advisor menugaskan mekanik pada Work Order." />
            </div>
        @endforelse

        <div>{{ $assignments->links() }}</div>
    </div>
</x-layouts.app>
