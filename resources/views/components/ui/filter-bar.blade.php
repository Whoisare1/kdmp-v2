@props([
    'action' => null,
    'method' => 'GET',
    'resetUrl' => null,
    'submitLabel' => 'Terapkan',
    'resetLabel' => 'Reset',
    'columns' => 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4',
    'showButtons' => true,
    'submitClass' => null,
])

<div {{ $attributes->merge(['class' => 'mb-5 rounded-xl border border-paper-300 bg-paper-50 p-4 shadow-2xs print:hidden']) }}>
    @if($action)
        <form action="{{ $action }}" method="{{ strtoupper($method) === 'GET' ? 'GET' : 'POST' }}">
            @if(strtoupper($method) !== 'GET')
                @csrf
                @if(!in_array(strtoupper($method), ['GET', 'POST']))
                    @method($method)
                @endif
            @endif
    @endif

        <div class="grid gap-3.5 {{ $columns }} items-end">
            {{ $slot }}

            @if($showButtons)
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition-colors focus:outline-none focus:ring-2 {{ $submitClass ?? 'bg-merah-500 hover:bg-merah-600 focus:ring-merah-500/40' }}"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                        </svg>
                        <span>{{ $submitLabel }}</span>
                    </button>

                    @if($resetUrl)
                        <a
                            href="{{ $resetUrl }}"
                            class="inline-flex items-center justify-center rounded-lg border border-paper-300 bg-white px-4 py-2.5 text-sm font-medium text-ink-800 transition-colors hover:bg-paper-200"
                        >
                            {{ $resetLabel }}
                        </a>
                    @endif

                    @if(isset($actions) && !$actions->isEmpty())
                        {{ $actions }}
                    @endif
                </div>
            @elseif(isset($actions) && !$actions->isEmpty())
                <div class="flex flex-wrap items-center gap-2">
                    {{ $actions }}
                </div>
            @endif
        </div>

    @if($action)
        </form>
    @endif
</div>
