@props([
    'submitLabel' => 'Simpan',
    'secondaryLabel' => null,
    'secondaryName' => 'action',
    'secondaryValue' => 'save_and_new',
    'cancelUrl' => null,
    'cancelLabel' => 'Batal',
    'sticky' => false,
    'submitDisabled' => null,
])

<div {{ $attributes->merge([
    'class' => ($sticky ? 'sticky bottom-0 z-20 ' : '') . 'mt-6 flex flex-col gap-3 rounded-xl border border-paper-300 bg-paper-50/95 px-5 py-4 shadow-sm backdrop-blur-xs sm:flex-row sm:items-center sm:justify-between print:hidden'
]) }}>
    <div class="min-w-0 text-sm text-ink-700">
        @if(isset($left) && !$left->isEmpty())
            {{ $left }}
        @else
            <span>Pastikan seluruh data bertanda <span class="font-bold text-merah-600">*</span> sudah terisi dengan benar.</span>
        @endif
    </div>

    <div class="flex flex-wrap items-center justify-end gap-2.5 shrink-0">
        @if($cancelUrl)
            <a
                href="{{ $cancelUrl }}"
                class="inline-flex items-center justify-center rounded-lg border border-paper-300 bg-white px-4 py-2.5 text-sm font-semibold text-ink-800 transition-colors hover:bg-paper-200"
            >
                {{ $cancelLabel }}
            </a>
        @endif

        @if(isset($extra) && !$extra->isEmpty())
            {{ $extra }}
        @endif

        @if($secondaryLabel)
            <button
                type="submit"
                name="{{ $secondaryName }}"
                value="{{ $secondaryValue }}"
                @if($submitDisabled) :disabled="{{ $submitDisabled }}" @endif
                class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-sawah-600 px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-sawah-500 disabled:cursor-not-allowed disabled:opacity-50"
            >
                {{ $secondaryLabel }}
            </button>
        @endif

        <button
            type="submit"
            @if($submitDisabled) :disabled="{{ $submitDisabled }}" @endif
            class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-merah-500 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-merah-600 focus:outline-none focus:ring-2 focus:ring-merah-500/40 disabled:cursor-not-allowed disabled:opacity-50"
        >
            {{ $submitLabel }}
        </button>
    </div>
</div>
