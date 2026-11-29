@props([
    'title' => 'Belum ada data',
    'description' => 'Data yang Anda cari belum tersedia atau belum ditambahkan.',
])

<div class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-white/90 bg-white/45 px-6 py-12 text-center backdrop-blur-md">
    <div class="mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-white/80 text-blue-600 shadow-xs ring-1 ring-white">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
        </svg>
    </div>
    <h3 class="text-sm font-semibold text-slate-900">{{ $title }}</h3>
    <p class="mt-1 max-w-md text-xs text-slate-500">{{ $description }}</p>
    @if (!$slot->isEmpty())
        <div class="mt-4">{{ $slot }}</div>
    @endif
</div>
