@props([
    'items' => [],
])

<nav aria-label="Breadcrumb" class="mb-4 flex items-center text-xs text-slate-500">
    <ol class="flex flex-wrap items-center gap-1.5">
        @foreach ($items as $index => $item)
            <li class="flex items-center gap-1.5">
                @if ($index > 0)
                    <span class="text-slate-300">/</span>
                @endif
                @if (!empty($item['url']) && !$loop->last)
                    <a href="{{ $item['url'] }}" class="hover:text-indigo-600 transition-colors">{{ $item['label'] }}</a>
                @else
                    <span class="font-medium text-slate-800">{{ $item['label'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
