@props([
    'variant' => 'ink',
])

@php
    $styles = match($variant) {
        'sawah' => 'border-sawah-500/30 bg-sawah-100 text-sawah-600',
        'padi' => 'border-padi-500/30 bg-padi-100 text-padi-600',
        'merah' => 'border-merah-400/40 bg-merah-50 text-merah-600',
        default => 'border-paper-300 bg-paper-200 text-ink-800',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 font-sans text-[11px] font-semibold tracking-wide {$styles}"]) }}>
    {{ $slot }}
</span>
