<x-layouts.akuntansi title="Neraca (Balance Sheet)">

    {{-- ===== Header Banner Gelap + Report Picker Pill Grid ===== --}}
    <x-ui.page-banner
        title="Neraca (Balance Sheet)"
        eyebrow="Laporan Keuangan · Posisi Keuangan"
        :subtitle="'Posisi aset, kewajiban, dan modal per akhir ' . \Carbon\Carbon::create()->month($bulan)->locale('id')->monthName . ' ' . $tahun . '.'"
        :count="$isBalance ? 'Seimbang' : 'Selisih'"
    >
        <x-slot:actions>
            <button type="button" onclick="window.print()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-ink-700 bg-ink-800 px-3.5 py-2 text-sm font-medium text-paper-100 transition-colors hover:bg-ink-700 hover:text-white">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                <span>Cetak / PDF</span>
            </button>
            <a href="{{ route('akuntansi.laporan.neraca.export', request()->only('tahun', 'bulan')) }}"
               class="inline-flex items-center gap-1.5 rounded-lg bg-sawah-600 px-3.5 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-sawah-500">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Export CSV</span>
            </a>
        </x-slot:actions>

        <x-slot:footer>
            <x-ui.report-picker :tahun="$tahun" :bulan="$bulan" />
        </x-slot:footer>
    </x-ui.page-banner>

    {{-- ===== KPI Ringkas ===== --}}
    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.kpi-card
            label="Total Aktiva"
            value="Rp {{ number_format($totalAktiva, 0, ',', '.') }}"
            caption="Aset lancar & tetap"
            accent="emerald"
        />
        <x-ui.kpi-card
            label="Total Kewajiban"
            value="Rp {{ number_format($totalKewajiban, 0, ',', '.') }}"
            caption="Hutang & kewajiban"
            accent="orange"
        />
        <x-ui.kpi-card
            label="Total Modal"
            value="Rp {{ number_format($totalModal, 0, ',', '.') }}"
            caption="Ekuitas & SHU berjalan"
            accent="blue"
        />
        <x-ui.kpi-card
            label="Status Neraca"
            :value="$isBalance ? 'SEIMBANG' : 'SELISIH Rp ' . number_format(abs($totalAktiva - $totalPassiva), 0, ',', '.')"
            :caption="$isBalance ? 'Aktiva = Kewajiban + Modal' : 'Cek tutup buku / jurnal'"
            :accent="$isBalance ? 'teal' : 'red'"
            :valueColor="$isBalance ? 'emerald' : 'red'"
            :mono="!$isBalance"
        />
    </div>

    {{-- ===== Parameter Filter ===== --}}
    <x-ui.filter-bar
        :action="route('akuntansi.laporan.neraca')"
        submitLabel="Tampilkan"
        columns="grid-cols-1 sm:grid-cols-3 lg:grid-cols-4"
    >
        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Tahun</label>
            <input type="number" name="tahun" value="{{ $tahun }}" min="2000" max="2099"
                   class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
        </div>
        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Per Akhir Bulan</label>
            <select name="bulan" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                @foreach(range(1,12) as $b)
                    <option value="{{ $b }}" @selected($b == $bulan)>
                        {{ \Carbon\Carbon::create()->month($b)->locale('id')->monthName }}
                    </option>
                @endforeach
            </select>
        </div>
    </x-ui.filter-bar>

    {{-- ===== Alert tidak balance ===== --}}
    @if($totalAktiva > 0 && !$isBalance)
        <div class="mb-5 rounded-xl border border-merah-400 border-l-4 border-l-merah-500 bg-merah-50 p-4 text-sm text-merah-700">
            ⚠️ <strong>Tidak Balance!</strong> Total Aset (<span class="font-mono tabular-nums">Rp {{ number_format($totalAktiva,2,',','.') }}</span>)
            ≠ Kewajiban + Modal (<span class="font-mono tabular-nums">Rp {{ number_format($totalPassiva,2,',','.') }}</span>).
            Selisih: <strong class="font-mono tabular-nums">Rp {{ number_format(abs($totalAktiva-$totalPassiva),2,',','.') }}</strong>.
            Pastikan Laba/Rugi tahun berjalan sudah ditutup ke akun Modal.
        </div>
    @endif

    {{-- ===== Laporan 2 Kolom ===== --}}
    <div class="grid gap-6 md:grid-cols-2">

        {{-- KOLOM KIRI: AKTIVA --}}
        <div class="flex flex-col overflow-hidden rounded-xl border border-paper-300 bg-white shadow-xs">
            <div class="border-b border-paper-300 bg-paper-50 px-5 py-3">
                <h3 class="border-l-4 border-sawah-500 pl-2.5 text-xs font-bold uppercase tracking-wider text-ink-900">Aktiva (Aset)</h3>
            </div>
            <div class="flex-1 p-5">
                @forelse ($aktiva as $row)
                    <div class="flex items-baseline justify-between gap-3 border-b border-dashed border-paper-300 py-2 text-sm last:border-0">
                        <span class="text-ink-900">
                            <span class="mr-2 font-mono text-sm font-semibold text-merah-600">{{ $row->kode_anak }}</span>
                            {{ $row->nama_rekening }}
                        </span>
                        <span class="whitespace-nowrap text-right font-mono font-medium tabular-nums">
                            {{ number_format($row->saldo, 2, ',', '.') }}
                        </span>
                    </div>
                @empty
                    <p class="py-4 text-center text-sm italic text-ink-600">Tidak ada data aktiva.</p>
                @endforelse
            </div>
            <div class="border-t-2 border-paper-300 bg-paper-50 px-5 py-4">
                <div class="flex items-center justify-between border-b-4 border-double border-ink-900 pb-1.5 font-bold">
                    <span class="text-sm uppercase tracking-wide text-ink-900">Total Aktiva</span>
                    <span class="text-right font-mono text-lg tabular-nums text-ink-900">Rp {{ number_format($totalAktiva, 2, ',', '.') }}</span>
                </div>
            </div>
        </div>

        {{-- KOLOM KANAN: KEWAJIBAN & MODAL --}}
        <div class="space-y-6">
            {{-- Kewajiban --}}
            <div class="overflow-hidden rounded-xl border border-paper-300 bg-white shadow-xs">
                <div class="border-b border-paper-300 bg-paper-50 px-5 py-3">
                    <h3 class="border-l-[3px] border-[#f97316] pl-2.5 text-xs font-bold uppercase tracking-wider text-ink-900">Kewajiban (Hutang)</h3>
                </div>
                <div class="p-5">
                    @forelse ($kewajiban as $row)
                        <div class="flex items-baseline justify-between gap-3 border-b border-dashed border-paper-300 py-2 text-sm last:border-0">
                            <span class="text-ink-900">
                                <span class="mr-2 font-mono text-sm font-semibold text-merah-600">{{ $row->kode_anak }}</span>
                                {{ $row->nama_rekening }}
                            </span>
                            <span class="whitespace-nowrap text-right font-mono font-medium tabular-nums">
                                {{ number_format($row->saldo, 2, ',', '.') }}
                            </span>
                        </div>
                    @empty
                        <p class="py-4 text-center text-sm italic text-ink-600">Tidak ada data kewajiban.</p>
                    @endforelse
                    <div class="mt-3 flex justify-between border-t border-paper-300 pt-2.5 text-sm font-semibold">
                        <span class="text-ink-700">Total Kewajiban</span>
                        <span class="text-right font-mono tabular-nums">{{ number_format($totalKewajiban, 2, ',', '.') }}</span>
                    </div>
                </div>
            </div>

            {{-- Modal --}}
            <div class="overflow-hidden rounded-xl border border-paper-300 bg-white shadow-xs">
                <div class="border-b border-paper-300 bg-paper-50 px-5 py-3">
                    <h3 class="border-l-[3px] border-merah-500 pl-2.5 text-xs font-bold uppercase tracking-wider text-ink-900">Modal (Ekuitas)</h3>
                </div>
                <div class="p-5">
                    @forelse ($modal as $row)
                        <div class="flex items-baseline justify-between gap-3 border-b border-dashed border-paper-300 py-2 text-sm last:border-0">
                            <span class="text-ink-900">
                                <span class="mr-2 font-mono text-sm font-semibold text-merah-600">{{ $row->kode_anak }}</span>
                                {{ $row->nama_rekening }}
                            </span>
                            <span class="whitespace-nowrap text-right font-mono font-medium tabular-nums">
                                {{ number_format($row->saldo, 2, ',', '.') }}
                            </span>
                        </div>
                    @empty
                        <p class="py-4 text-center text-sm italic text-ink-600">Tidak ada data modal.</p>
                    @endforelse
                    <div class="mt-3 flex justify-between border-t border-paper-300 pt-2.5 text-sm font-semibold">
                        <span class="text-ink-700">Total Modal</span>
                        <span class="text-right font-mono tabular-nums">{{ number_format($totalModal, 2, ',', '.') }}</span>
                    </div>
                </div>
            </div>

            {{-- Total Passiva --}}
            <div class="rounded-xl border-2 {{ $isBalance ? 'border-sawah-500 bg-sawah-100/70' : 'border-merah-500 bg-merah-50' }} px-5 py-4 shadow-xs">
                <div class="flex items-center justify-between border-b-4 border-double {{ $isBalance ? 'border-sawah-600' : 'border-merah-600' }} pb-1.5 font-bold">
                    <span class="text-sm uppercase tracking-wide {{ $isBalance ? 'text-ink-900' : 'text-merah-600' }}">Total Kewajiban + Modal</span>
                    <span class="text-right font-mono text-lg tabular-nums {{ $isBalance ? 'text-sawah-600' : 'text-merah-600' }}">
                        Rp {{ number_format($totalPassiva, 2, ',', '.') }}
                    </span>
                </div>
            </div>
        </div>

    </div>

</x-layouts.akuntansi>
