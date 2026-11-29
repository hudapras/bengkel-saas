@props([
    'name',
    'value' => null,
    'mode' => 'integer', // 'currency' | 'integer' | 'decimal' | 'year'
    'decimals' => false,
    'maxDecimals' => 2,
    'prefix' => null,
    'suffix' => null,
    'placeholder' => '0',
    'required' => false,
    'size' => 'md', // 'md' | 'sm'
])

@php
    $useDecimals = (bool) $decimals || $mode === 'decimal';
    $effectivePrefix = $prefix ?? ($mode === 'currency' ? 'Rp' : null);
    $rawInput = old($name, $value);
    $canonicalValue = '';

    if ($rawInput !== null && $rawInput !== '') {
        if ($mode === 'year') {
            $canonicalValue = preg_replace('/\D/', '', (string) $rawInput) ?? '';
        } elseif (is_numeric($rawInput)) {
            $numVal = (float) $rawInput;
            $canonicalValue = $useDecimals
                ? rtrim(rtrim(number_format($numVal, (int) $maxDecimals, '.', ''), '0'), '.')
                : (string) (int) round($numVal);
        } else {
            $canonicalValue = (string) $rawInput;
        }
    }

    $sizeClasses = $size === 'sm' ? '!py-1.5 !text-xs' : '';
    $leftPad = $effectivePrefix ? ($size === 'sm' ? '!pl-8' : '!pl-10') : '';
    $rightPad = ($suffix || $mode === 'currency') ? ($size === 'sm' ? '!pr-14' : '!pr-16') : '';
@endphp

<div
    x-data="bmsNumberInput({
        initial: @js($canonicalValue),
        mode: @js($mode),
        decimals: @js($useDecimals),
        maxDecimals: @js((int) $maxDecimals),
    })"
    class="relative flex items-center"
>
    <input type="hidden" name="{{ $name }}" x-bind:value="rawValue">

    @if ($effectivePrefix)
        <span class="pointer-events-none absolute left-3 z-10 select-none text-xs font-bold text-slate-500">
            {{ $effectivePrefix }}
        </span>
    @endif

    <input
        type="text"
        inputmode="{{ $useDecimals ? 'decimal' : 'numeric' }}"
        autocomplete="off"
        x-model="displayValue"
        x-on:input="onInput($event)"
        x-on:focus="onFocus($event)"
        placeholder="{{ $placeholder }}"
        @if ($required) required @endif
        {{ $attributes->merge(['class' => "bms-input font-semibold {$sizeClasses} {$leftPad} {$rightPad}"]) }}
    >

    @if ($mode === 'currency')
        <span
            x-show="magnitudeLabel !== ''"
            x-text="magnitudeLabel"
            x-cloak
            class="pointer-events-none absolute right-2.5 z-10 rounded-md bg-blue-50/90 px-1.5 py-0.5 text-[10px] font-bold text-blue-700 ring-1 ring-inset ring-blue-600/20"
        ></span>
    @elseif ($suffix)
        <span class="pointer-events-none absolute right-3 z-10 select-none text-[11px] font-semibold text-slate-400">
            {{ $suffix }}
        </span>
    @endif
</div>
