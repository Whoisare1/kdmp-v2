@props([
    'title' => 'Modul Akuntansi',
    'eyebrow' => 'Akuntansi',
    'showQuickNav' => true,
])

@php
    $quickTabs = [
        ['label' => 'Dashboard Akuntansi', 'route' => 'akuntansi.dashboard', 'match' => 'akuntansi.dashboard'],
        ['label' => 'Transaksi Harian', 'route' => 'keuangan.kas-transaksi.index', 'match' => 'keuangan.kas-transaksi.*'],
        ['label' => 'Jurnal Umum', 'route' => 'akuntansi.jurnal.index', 'match' => 'akuntansi.jurnal.*'],
        ['label' => 'Buku Besar', 'route' => 'akuntansi.laporan.buku-besar', 'match' => 'akuntansi.laporan.buku-besar'],
        ['label' => 'Neraca', 'route' => 'akuntansi.laporan.neraca', 'match' => 'akuntansi.laporan.neraca'],
        ['label' => 'Laba Rugi', 'route' => 'akuntansi.laporan.laba-rugi', 'match' => 'akuntansi.laporan.laba-rugi'],
        ['label' => 'Arus Kas', 'route' => 'akuntansi.laporan.arus-kas', 'match' => 'akuntansi.laporan.arus-kas'],
        ['label' => 'Chart of Accounts', 'route' => 'master.coa.index', 'match' => 'master.coa.*'],
    ];
@endphp

<x-layouts.app :title="$title" :eyebrow="$eyebrow">
    <div class="biz-scope">
        {{-- Sub-Navigasi Cepat Modul Akuntansi (Terintegrasi di dalam layout asli KDMP) --}}
        @if($showQuickNav)
            <nav class="mb-5 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-paper-300 bg-paper-50 px-2.5 py-2 shadow-2xs print:hidden">
                <div class="flex items-center gap-1 overflow-x-auto custom-scrollbar">
                    @foreach($quickTabs as $tab)
                        @if(Route::has($tab['route']))
                            @php $tabActive = request()->routeIs($tab['match']); @endphp
                            <a
                                href="{{ route($tab['route']) }}"
                                class="rounded-lg px-3.5 py-2 text-sm whitespace-nowrap transition-colors {{ $tabActive ? 'bg-ink-900 font-semibold text-paper-50 shadow-2xs' : 'font-medium text-ink-700 hover:bg-paper-200/80 hover:text-ink-950' }}"
                            >
                                {{ $tab['label'] }}
                            </a>
                        @endif
                    @endforeach
                </div>

                @if(Route::has('akuntansi.jurnal.store') || Route::has('keuangan.kas-transaksi.store'))
                    <button
                        type="button"
                        @click="$dispatch('open-transaksi-modal', { jenis: '{{ request()->routeIs('akuntansi.jurnal.*') ? 'jurnal_manual' : 'masuk' }}' })"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-merah-500 px-3.5 py-2 text-sm font-semibold text-white shadow-2xs transition-colors hover:bg-merah-600"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Catat Transaksi</span>
                    </button>
                @endif
            </nav>
        @endif

        {{ $slot }}

        {{-- Pop-Up Jurnal Manual Windowed (Minimize / Maximize / Quick-Add COA) --}}
        @if(Route::has('akuntansi.jurnal.store'))
            <x-ui.jurnal-manual-modal />
        @endif
    </div>
</x-layouts.app>
