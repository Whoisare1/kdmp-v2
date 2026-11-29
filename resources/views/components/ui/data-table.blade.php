@props([
    'title' => null,
    'subtitle' => null,
    'empty' => false,
    'emptyMessage' => 'Belum ada data untuk ditampilkan.',
    'compact' => false,
    'striped' => false,
])

<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-xl border border-paper-300 bg-white shadow-2xs']) }}>
    @if($title || (isset($header) && !$header->isEmpty()))
        <div class="flex flex-col gap-2 border-b border-paper-200 bg-paper-50 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
            @if($title)
                <div class="border-l-4 border-merah-500 pl-3">
                    <h3 class="text-base font-bold text-ink-900">{{ $title }}</h3>
                    @if($subtitle)
                        <p class="mt-0.5 text-sm text-ink-600">{{ $subtitle }}</p>
                    @endif
                </div>
            @endif
            @if(isset($header) && !$header->isEmpty())
                <div class="flex flex-wrap items-center gap-2">
                    {{ $header }}
                </div>
            @endif
        </div>
    @endif

    <div class="custom-scrollbar overflow-x-auto">
        <table class="min-w-full border-collapse text-left {{ $compact ? 'text-[13.5px]' : 'text-sm' }}">
            @if(isset($head) && !$head->isEmpty())
                <thead class="border-b border-paper-300 bg-paper-200/75 text-xs font-bold uppercase tracking-wider text-ink-800">
                    {{ $head }}
                </thead>
            @endif

            <tbody class="divide-y divide-paper-200 text-ink-900 {{ $striped ? '[&>tr:nth-child(even)]:bg-paper-50' : '' }} [&>tr]:transition-colors [&>tr:hover]:bg-paper-100/70">
                @if($empty)
                    <tr>
                        <td colspan="100%" class="px-5 py-10 text-center text-sm font-medium text-ink-600">
                            {{ $emptyMessage }}
                        </td>
                    </tr>
                @else
                    {{ $slot }}
                @endif
            </tbody>

            @if(isset($foot) && !$foot->isEmpty())
                <tfoot class="border-t-2 border-paper-300 bg-paper-100 font-bold text-ink-900">
                    {{ $foot }}
                </tfoot>
            @endif
        </table>
    </div>

    @if(isset($pagination) && !$pagination->isEmpty())
        <div class="border-t border-paper-200 bg-paper-50 px-5 py-3.5 print:hidden">
            {{ $pagination }}
        </div>
    @endif
</div>
