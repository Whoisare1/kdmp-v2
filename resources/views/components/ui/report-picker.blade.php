@props([
    'tahun' => null,
    'bulan' => null,
])

@php
    $qBase = array_filter([
        'tahun' => $tahun,
        'bulan' => $bulan,
    ], fn ($v) => !is_null($v) && $v !== '');

    $qLabaRugi = array_filter([
        'tahun' => $tahun,
        'bulan_dari' => 1,
        'bulan_sampai' => $bulan,
    ], fn ($v) => !is_null($v) && $v !== '');

    $reports = [
        ['label' => 'Buku Besar', 'route' => 'akuntansi.laporan.buku-besar', 'match' => 'akuntansi.laporan.buku-besar', 'params' => $qBase],
        ['label' => 'Neraca (Balance Sheet)', 'route' => 'akuntansi.laporan.neraca', 'match' => 'akuntansi.laporan.neraca', 'params' => $qBase],
        ['label' => 'Laba / Rugi', 'route' => 'akuntansi.laporan.laba-rugi', 'match' => 'akuntansi.laporan.laba-rugi', 'params' => $qLabaRugi],
        ['label' => 'Arus Kas', 'route' => 'akuntansi.laporan.arus-kas', 'match' => 'akuntansi.laporan.arus-kas', 'params' => $qBase],
        ['label' => 'Jurnal Umum', 'route' => 'akuntansi.jurnal.index', 'match' => 'akuntansi.jurnal.*', 'params' => $qBase],
        ['label' => 'Chart of Accounts', 'route' => 'master.coa.index', 'match' => 'master.coa.*', 'params' => []],
    ];
@endphp

<div class="flex flex-wrap items-center gap-2">
    <span class="mr-1 font-mono text-xs font-semibold uppercase tracking-wider text-paper-300">Pilih Laporan:</span>
    @foreach($reports as $rep)
        @if(Route::has($rep['route']))
            @php $active = request()->routeIs($rep['match']); @endphp
            <a
                href="{{ route($rep['route'], $rep['params']) }}"
                class="rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors {{ $active ? 'bg-padi-500 text-ink-950 shadow-xs' : 'border border-ink-600 bg-ink-800 text-paper-100 hover:bg-ink-700 hover:text-white' }}"
            >
                {{ $rep['label'] }}
            </a>
        @endif
    @endforeach
</div>
