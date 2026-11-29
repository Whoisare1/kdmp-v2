@props([
    'label',
    'value',
    'sublabel' => null,
    'caption' => null,
    'accent' => 'ink',
    'valueColor' => null,
    'href' => null,
    'mono' => true,
])

@php
    $accentBorder = match ($accent) {
        'emerald', 'green', 'success', 'sawah', 'teal' => 'border-l-sawah-500',
        'orange', 'amber', 'yellow', 'warning', 'padi' => 'border-l-padi-500',
        'red', 'danger', 'merah' => 'border-l-merah-500',
        'blue', 'indigo', 'purple', 'ink', 'slate', 'neutral' => 'border-l-ink-800',
        default => 'border-l-ink-800',
    };

    $valueTextClass = match ($valueColor) {
        'emerald', 'green', 'success', 'sawah' => 'text-sawah-600',
        'amber', 'warning', 'orange', 'padi' => 'text-padi-600',
        'red', 'danger', 'merah' => 'text-merah-600',
        'blue', 'primary' => 'text-ink-900',
        default => 'text-ink-900',
    };

    $cardClasses = "block rounded-xl border border-paper-300 border-l-4 {$accentBorder} bg-white p-5 shadow-2xs transition-all";
    if ($href) {
        $cardClasses .= ' hover:shadow-md hover:border-ink-600/40';
    }
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $cardClasses]) }}>
@else
    <div {{ $attributes->merge(['class' => $cardClasses]) }}>
@endif
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
                <p class="text-xs font-bold uppercase tracking-wider text-ink-700">
                    {{ $label }}
                </p>
                @if($sublabel)
                    <p class="mt-0.5 text-xs text-ink-600">
                        {{ $sublabel }}
                    </p>
                @endif
            </div>
            @if(isset($icon))
                <div class="shrink-0 text-ink-600">
                    {{ $icon }}
                </div>
            @endif
        </div>

        <p class="mt-2.5 text-2xl font-bold tracking-tight {{ $mono ? 'font-mono tabular-nums' : '' }} {{ $valueTextClass }} sm:text-[26px]">
            {{ $value }}
        </p>

        @if($caption || trim($slot) !== '')
            <div class="mt-1.5 text-xs font-medium text-ink-600">
                {{ $caption }}
                {{ $slot }}
            </div>
        @endif
@if($href)
    </a>
@else
    </div>
@endif
