@props([
    'title',
    'subtitle' => null,
    'badge' => null,
])

<div {{ $attributes->merge(['class' => 'mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between']) }}>
    <div class="border-l-4 border-merah-500 pl-3">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-bold tracking-tight text-ink-900">
                {{ $title }}
            </h2>
            @if(!is_null($badge) && $badge !== '')
                <span class="inline-flex items-center rounded-full border border-paper-300 bg-paper-100 px-2.5 py-0.5 font-mono text-xs font-semibold text-ink-800">
                    {{ $badge }}
                </span>
            @endif
        </div>
        @if($subtitle)
            <p class="mt-0.5 text-sm text-ink-600">
                {{ $subtitle }}
            </p>
        @endif
    </div>

    @if(isset($actions) && !$actions->isEmpty())
        <div class="flex flex-wrap items-center gap-2 shrink-0 print:hidden">
            {{ $actions }}
        </div>
    @endif
</div>
