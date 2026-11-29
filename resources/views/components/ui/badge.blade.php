@props([
    'variant' => 'neutral',
])

@php
    $map = [
        'active' => 'bg-emerald-500/14 text-emerald-800 ring-emerald-500/30',
        'success' => 'bg-emerald-500/14 text-emerald-800 ring-emerald-500/30',
        'synced' => 'bg-emerald-500/14 text-emerald-800 ring-emerald-500/30',
        'trial' => 'bg-sky-500/14 text-sky-800 ring-sky-500/30',
        'info' => 'bg-blue-500/14 text-blue-800 ring-blue-500/30',
        'pending' => 'bg-amber-500/16 text-amber-800 ring-amber-500/35',
        'warning' => 'bg-amber-500/16 text-amber-800 ring-amber-500/35',
        'past_due' => 'bg-amber-500/16 text-amber-800 ring-amber-500/35',
        'suspended' => 'bg-rose-500/15 text-rose-800 ring-rose-500/30',
        'danger' => 'bg-rose-500/15 text-rose-800 ring-rose-500/30',
        'sync_failed' => 'bg-rose-500/15 text-rose-800 ring-rose-500/30',
        'expired' => 'bg-slate-500/12 text-slate-700 ring-slate-500/25',
        'inactive' => 'bg-slate-500/12 text-slate-600 ring-slate-500/25',
        'local_only' => 'bg-slate-500/12 text-slate-600 ring-slate-500/25',
        'neutral' => 'bg-slate-500/12 text-slate-700 ring-slate-500/25',
    ];
    $classes = $map[$variant] ?? $map['neutral'];
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold backdrop-blur-md ring-1 ring-inset {$classes}"]) }}>
    {{ $slot }}
</span>
