@props([
    'name',
    'title',
    'maxWidth' => 'max-w-xl',
])

<div
    x-data="{ open: false }"
    x-on:open-modal.window="if ($event.detail === '{{ $name }}') open = true"
    x-on:close-modal.window="if ($event.detail === '{{ $name }}') open = false"
    x-on:keydown.escape.window="open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-900/28 p-4 backdrop-blur-md"
>
    <div
        x-on:click.outside="open = false"
        class="ios-glass-modal w-full {{ $maxWidth }} rounded-[26px]"
    >
        <div class="flex items-center justify-between border-b border-white/75 px-6 py-4">
            <h3 class="text-base font-bold tracking-tight text-slate-900">{{ $title }}</h3>
            <button type="button" x-on:click="open = false" class="rounded-full bg-slate-200/60 p-1.5 text-slate-500 hover:bg-slate-200 hover:text-slate-800 transition-colors cursor-pointer">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="p-6">
            {{ $slot }}
        </div>
    </div>
</div>
