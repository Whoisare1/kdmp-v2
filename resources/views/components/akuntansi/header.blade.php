@props([
    'title',
    'subtitle' => null,
    'eyebrow' => 'Modul Akuntansi',
    'backUrl' => null,
    'backLabel' => 'Kembali',
])

<div {{ $attributes->merge(['class' => 'mb-6 rounded-lg border border-ink-800 bg-ink-900 px-5 py-4 text-paper-50 shadow-sm sm:px-6 sm:py-5 print:border-paper-300 print:bg-white print:text-ink-900 print:shadow-none']) }}>
    @if($backUrl)
        <div class="mb-2 print:hidden">
            <a href="{{ $backUrl }}"
               class="inline-flex items-center gap-1.5 font-mono text-xs text-paper-300 transition hover:text-paper-50">
                <span>&larr;</span>
                <span>{{ $backLabel }}</span>
            </a>
        </div>
    @endif

    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div class="min-w-0">
            @if($eyebrow)
                <p class="font-mono text-[10px] font-medium uppercase tracking-widest text-paper-300 print:text-ink-600">
                    {{ $eyebrow }}
                </p>
            @endif
            <h1 class="mt-0.5 font-display text-xl font-semibold tracking-tight text-paper-50 sm:text-2xl print:text-ink-900">
                {{ $title }}
            </h1>
            @if($subtitle)
                <p class="mt-1 max-w-3xl text-xs leading-relaxed text-paper-200 sm:text-sm print:text-ink-600">
                    {{ $subtitle }}
                </p>
            @endif
        </div>

        @if(isset($actions))
            <div class="flex shrink-0 flex-wrap items-center gap-2 print:hidden">
                {{ $actions }}
            </div>
        @endif
    </div>

    @if($slot->isNotEmpty())
        <div class="mt-4 border-t border-ink-700 pt-3 print:hidden">
            {{ $slot }}
        </div>
    @endif
</div>
