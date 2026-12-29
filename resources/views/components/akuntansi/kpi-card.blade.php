@props([
    'label',
    'value',
    'sublabel' => null,
    'caption' => null,
    'accent' => 'ink',
])

@php
    $accentBorder = match($accent) {
        'sawah' => 'border-l-sawah-500',
        'padi' => 'border-l-padi-500',
        'merah' => 'border-l-merah-500',
        default => 'border-l-ink-700',
    };

    $valueColor = match($accent) {
        'sawah' => 'text-sawah-600',
        'padi' => 'text-padi-600',
        'merah' => 'text-merah-600',
        default => 'text-ink-900',
    };
@endphp

<div {{ $attributes->merge(['class' => "rounded-lg border border-paper-200 border-l-4 {$accentBorder} bg-paper-50 px-4 py-3.5 shadow-xs"]) }}>
    <p class="font-sans text-[11px] font-semibold uppercase tracking-wider text-ink-600">
        {{ $label }}
    </p>
    @if($sublabel)
        <p class="mt-0.5 text-[11px] text-ink-600/80">{{ $sublabel }}</p>
    @endif
    <p class="mt-2 font-mono text-xl font-semibold tabular-nums tracking-tight {{ $valueColor }}">
        {{ $value }}
    </p>
    @if($caption)
        <p class="mt-1 text-xs text-ink-600">{{ $caption }}</p>
    @endif
</div>
