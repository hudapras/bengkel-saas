@props([
    'label',
    'value',
    'hint' => null,
    'tone' => 'indigo',
])

@php
    $dotColor = match ($tone) {
        'emerald' => 'bg-emerald-500 shadow-[0_0_10px_rgba(16,185,129,0.55)]',
        'amber' => 'bg-amber-500 shadow-[0_0_10px_rgba(245,158,11,0.55)]',
        'rose' => 'bg-rose-500 shadow-[0_0_10px_rgba(244,63,94,0.55)]',
        'sky' => 'bg-sky-500 shadow-[0_0_10px_rgba(14,165,233,0.55)]',
        default => 'bg-blue-600 shadow-[0_0_10px_rgba(37,99,235,0.55)]',
    };
@endphp

<div class="bms-card relative overflow-hidden p-5 hover:-translate-y-0.5">
    <div class="flex items-center justify-between gap-2">
        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">{{ $label }}</div>
        <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $dotColor }}"></span>
    </div>
    <div class="mt-2.5 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">{{ $value }}</div>
    @if ($hint)
        <div class="mt-1 text-xs text-slate-500">{{ $hint }}</div>
    @endif
</div>
