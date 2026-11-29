<x-layouts.akuntansi title="Laporan Laba/Rugi">

    @php
        $judulPeriode = \Carbon\Carbon::create()->month($bulanDari)->locale('id')->monthName
            . ($bulanDari !== $bulanSampai ? ' – ' . \Carbon\Carbon::create()->month($bulanSampai)->locale('id')->monthName : '')
            . ' ' . $tahun;
    @endphp

    {{-- ===== Header Banner Gelap + Report Picker Pill Grid ===== --}}
    <x-ui.page-banner
        title="Laporan Laba / Rugi"
        eyebrow="Laporan Keuangan · Kinerja Operasional"
        :subtitle="'Periode ' . $judulPeriode . ' — Ringkasan pendapatan, harga pokok penjualan, beban operasional, dan laba bersih.'"
        :count="$judulPeriode"
    >
        <x-slot:actions>
            <button type="button" onclick="window.print()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-ink-700 bg-ink-800 px-3.5 py-2 text-sm font-medium text-paper-100 transition-colors hover:bg-ink-700 hover:text-white">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                <span>Cetak / PDF</span>
            </button>
            <a href="{{ route('akuntansi.laporan.laba-rugi.export', request()->only('tahun', 'bulan_dari', 'bulan_sampai')) }}"
               class="inline-flex items-center gap-1.5 rounded-lg bg-sawah-600 px-3.5 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-sawah-500">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Export CSV</span>
            </a>
        </x-slot:actions>

        <x-slot:footer>
            <x-ui.report-picker :tahun="$tahun" :bulan="$bulanSampai" />
        </x-slot:footer>
    </x-ui.page-banner>

    {{-- ===== KPI Ringkas ===== --}}
    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.kpi-card
            label="Total Pendapatan"
            value="Rp {{ number_format($totalPendapatan, 0, ',', '.') }}"
            accent="emerald"
        />
        <x-ui.kpi-card
            label="Total HPP"
            value="Rp {{ number_format($totalHPP, 0, ',', '.') }}"
            accent="orange"
        />
        <x-ui.kpi-card
            label="Biaya Operasional"
            value="Rp {{ number_format($totalBiaya, 0, ',', '.') }}"
            accent="amber"
        />
        <x-ui.kpi-card
            label="Laba / Rugi Bersih"
            value="Rp {{ number_format($labaBersih, 0, ',', '.') }}"
            :accent="$labaBersih >= 0 ? 'teal' : 'red'"
            :valueColor="$labaBersih >= 0 ? 'emerald' : 'red'"
        />
    </div>

    {{-- ===== Filter Parameter ===== --}}
    <x-ui.filter-bar
        :action="route('akuntansi.laporan.laba-rugi')"
        submitLabel="Tampilkan"
        columns="grid-cols-1 sm:grid-cols-2 lg:grid-cols-4"
    >
        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Tahun</label>
            <input type="number" name="tahun" value="{{ $tahun }}" min="2000" max="2099"
                   class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
        </div>
        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Bulan Dari</label>
            <select name="bulan_dari" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                @foreach(range(1,12) as $b)
                    <option value="{{ $b }}" @selected($b == $bulanDari)>
                        {{ \Carbon\Carbon::create()->month($b)->locale('id')->monthName }}
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">s.d. Bulan</label>
            <select name="bulan_sampai" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                @foreach(range(1,12) as $b)
                    <option value="{{ $b }}" @selected($b == $bulanSampai)>
                        {{ \Carbon\Carbon::create()->month($b)->locale('id')->monthName }}
                    </option>
                @endforeach
            </select>
        </div>
    </x-ui.filter-bar>

    {{-- ===== Dokumen Laporan Laba / Rugi ===== --}}
    <div class="mx-auto max-w-3xl overflow-hidden rounded-xl border border-paper-300 bg-white shadow-xs">

        {{-- Header Dokumen --}}
        <div class="border-b border-paper-300 bg-paper-50 px-6 py-4 text-center">
            <h2 class="text-base font-bold text-ink-900">Laporan Laba / Rugi</h2>
            <p class="mt-0.5 text-sm font-medium text-ink-700">{{ $judulPeriode }}</p>
        </div>

        {{-- SEKSI 1: Pendapatan --}}
        <div class="px-6 pt-5">
            <h3 class="mb-2 border-l-4 border-sawah-500 pl-2.5 text-xs font-bold uppercase tracking-wider text-ink-700">Pendapatan</h3>
            @forelse ($pendapatan as $row)
                <div class="flex justify-between py-1.5 text-sm">
                    <span class="text-ink-900">{{ $row->nama_rekening }}</span>
                    <span class="text-right font-mono font-medium tabular-nums">{{ number_format($row->nilai, 2, ',', '.') }}</span>
                </div>
            @empty
                <p class="py-2 text-xs italic text-ink-600">Tidak ada data pendapatan.</p>
            @endforelse
            <div class="mt-2 flex justify-between border-t border-paper-300 pt-2 text-sm font-semibold">
                <span class="text-ink-700">Total Pendapatan</span>
                <span class="text-right font-mono tabular-nums">{{ number_format($totalPendapatan, 2, ',', '.') }}</span>
            </div>
        </div>

        <div class="my-4 border-t border-dashed border-paper-300"></div>

        {{-- SEKSI 2: HPP --}}
        <div class="px-6">
            <h3 class="mb-2 border-l-[3px] border-[#f97316] pl-2.5 text-xs font-bold uppercase tracking-wider text-ink-700">Harga Pokok Penjualan (HPP)</h3>
            @forelse ($hpp as $row)
                <div class="flex justify-between py-1.5 text-sm">
                    <span class="text-ink-900">{{ $row->nama_rekening }}</span>
                    <span class="text-right font-mono tabular-nums text-merah-600">({{ number_format($row->nilai, 2, ',', '.') }})</span>
                </div>
            @empty
                <p class="py-2 text-xs italic text-ink-600">Tidak ada data HPP.</p>
            @endforelse
            <div class="mt-2 flex justify-between border-t border-paper-300 pt-2 text-sm font-semibold">
                <span class="text-ink-700">Total HPP</span>
                <span class="text-right font-mono tabular-nums text-merah-600">({{ number_format($totalHPP, 2, ',', '.') }})</span>
            </div>
        </div>

        {{-- Laba Kotor --}}
        <div class="mx-6 my-4 flex items-center justify-between rounded-lg bg-paper-50 px-4 py-3 border border-paper-300">
            <span class="text-sm font-bold text-ink-900">Laba Kotor</span>
            <span class="text-right font-mono text-base font-bold tabular-nums {{ $labaKotor >= 0 ? 'text-sawah-600' : 'text-merah-600' }}">
                {{ number_format($labaKotor, 2, ',', '.') }}
            </span>
        </div>

        {{-- SEKSI 3: Biaya Operasional --}}
        <div class="px-6">
            <h3 class="mb-2 border-l-[3px] border-[#ef4444] pl-2.5 text-xs font-bold uppercase tracking-wider text-ink-700">Biaya Operasional</h3>
            @forelse ($biaya as $row)
                <div class="flex justify-between py-1.5 text-sm">
                    <span class="text-ink-900">{{ $row->nama_rekening }}</span>
                    <span class="text-right font-mono tabular-nums text-merah-600">({{ number_format($row->nilai, 2, ',', '.') }})</span>
                </div>
            @empty
                <p class="py-2 text-xs italic text-ink-600">Tidak ada data biaya operasional.</p>
            @endforelse
            <div class="mt-2 flex justify-between border-t border-paper-300 pt-2 text-sm font-semibold">
                <span class="text-ink-700">Total Biaya Operasional</span>
                <span class="text-right font-mono tabular-nums text-merah-600">({{ number_format($totalBiaya, 2, ',', '.') }})</span>
            </div>
        </div>

        {{-- Laba Operasi --}}
        <div class="mx-6 my-4 flex items-center justify-between rounded-lg bg-paper-50 px-4 py-3 border border-paper-300">
            <span class="text-sm font-bold text-ink-900">Laba Operasi</span>
            <span class="text-right font-mono text-base font-bold tabular-nums {{ $labaOperasi >= 0 ? 'text-sawah-600' : 'text-merah-600' }}">
                {{ number_format($labaOperasi, 2, ',', '.') }}
            </span>
        </div>

        {{-- SEKSI 4: Non-Operasional --}}
        @if($nonOperasional->isNotEmpty())
        <div class="px-6 pb-4">
            <h3 class="mb-2 border-l-[3px] border-merah-500 pl-2.5 text-xs font-bold uppercase tracking-wider text-ink-700">Non-Operasional</h3>
            @foreach ($nonOperasional as $row)
                <div class="flex justify-between py-1.5 text-sm">
                    <span class="text-ink-900">{{ $row->nama_rekening }}</span>
                    <span class="text-right font-mono tabular-nums {{ $row->nilai >= 0 ? '' : 'text-merah-600' }}">
                        {{ $row->nilai >= 0 ? '' : '(' }}{{ number_format(abs($row->nilai), 2, ',', '.') }}{{ $row->nilai >= 0 ? '' : ')' }}
                    </span>
                </div>
            @endforeach
        </div>
        @endif

        {{-- LABA BERSIH --}}
        <div class="border-t-2 border-paper-300 bg-paper-50 px-6 py-5">
            <div class="flex items-center justify-between border-b-4 border-double border-ink-900 pb-2">
                <span class="text-base font-bold uppercase tracking-wide text-ink-900">Laba Bersih</span>
                <span class="text-right font-mono text-xl font-bold tabular-nums {{ $labaBersih >= 0 ? 'text-sawah-600' : 'text-merah-600' }}">
                    Rp {{ number_format($labaBersih, 2, ',', '.') }}
                </span>
            </div>
            @if($labaBersih < 0)
                <p class="mt-2 text-sm font-medium text-merah-600">⚠ Entitas mengalami defisit / kerugian pada periode ini.</p>
            @endif
        </div>
    </div>

</x-layouts.akuntansi>
