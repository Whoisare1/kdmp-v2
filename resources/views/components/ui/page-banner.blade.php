@props([
    'title',
    'subtitle' => null,
    'eyebrow' => null,
    'count' => null,
])

<div {{ $attributes->merge(['class' => 'mb-6 rounded-xl border border-ink-800 bg-ink-900 px-6 py-5 text-paper-50 shadow-sm print:border-paper-300 print:bg-white print:text-ink-900 print:shadow-none']) }}>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            @if($eyebrow)
                <p class="mb-1 font-mono text-xs font-medium uppercase tracking-widest text-padi-300 print:text-ink-600">
                    {{ $eyebrow }}
                </p>
            @endif
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="font-display text-2xl font-semibold tracking-tight text-white sm:text-[26px] print:text-ink-900">
                    {{ $title }}
                </h1>
                @if(!is_null($count) && $count !== '')
                    <span class="inline-flex items-center rounded-full border border-ink-600 bg-ink-800 px-3 py-0.5 font-mono text-xs font-medium text-paper-100">
                        {{ $count }}
                    </span>
                @endif
            </div>
            @if($subtitle)
                <p class="mt-1.5 max-w-3xl text-sm leading-relaxed text-paper-200 print:text-ink-700">
                    {{ $subtitle }}
                </p>
            @endif
        </div>

        @if(isset($actions) && !$actions->isEmpty())
            <div class="flex flex-wrap items-center gap-2.5 shrink-0 print:hidden">
                {{ $actions }}
            </div>
        @endif
    </div>

    @if(trim($slot) !== '')
        <div class="mt-4">
            {{ $slot }}
        </div>
    @endif

    @if(isset($footer) && !$footer->isEmpty())
        <div class="mt-4 border-t border-ink-700 pt-3.5 print:hidden">
            {{ $footer }}
        </div>
    @endif
</div>
