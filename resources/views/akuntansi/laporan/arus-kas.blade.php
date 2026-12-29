<x-layouts.akuntansi title="Laporan Arus Kas">

    {{-- ===== Header Banner Gelap + Report Picker Pill Grid ===== --}}
    <x-ui.page-banner
        title="Laporan Arus Kas (Metode Tidak Langsung)"
        eyebrow="Laporan Keuangan · Arus Kas"
        subtitle="Informasi perubahan historis atas kas dan setara kas entitas dari aktivitas operasi, investasi, dan pendanaan."
        :count="\Carbon\Carbon::create()->month($bulan)->locale('id')->monthName . ' ' . $tahun"
    >
        <x-slot:actions>
            <button type="button" onclick="window.print()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-ink-700 bg-ink-800 px-3.5 py-2 text-sm font-medium text-paper-100 transition-colors hover:bg-ink-700 hover:text-white">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                <span>Cetak / PDF</span>
            </button>
        </x-slot:actions>

        <x-slot:footer>
            <x-ui.report-picker :tahun="$tahun" :bulan="$bulan" />
        </x-slot:footer>
    </x-ui.page-banner>

    {{-- ===== KPI Ringkas ===== --}}
    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.kpi-card
            label="Kas Operasi"
            value="Rp {{ number_format($arusKasOperasi, 0, ',', '.') }}"
            :accent="$arusKasOperasi >= 0 ? 'emerald' : 'red'"
            :valueColor="$arusKasOperasi < 0 ? 'red' : null"
        />
        <x-ui.kpi-card
            label="Kas Investasi"
            value="Rp {{ number_format($arusKasInvestasi, 0, ',', '.') }}"
            :accent="$arusKasInvestasi >= 0 ? 'blue' : 'amber'"
        />
        <x-ui.kpi-card
            label="Kas Pendanaan"
            value="Rp {{ number_format($arusKasPendanaan, 0, ',', '.') }}"
            :accent="$arusKasPendanaan >= 0 ? 'teal' : 'orange'"
        />
        <x-ui.kpi-card
            label="Saldo Kas Akhir"
            value="Rp {{ number_format($kasAkhir, 0, ',', '.') }}"
            :accent="$kasAkhir >= 0 ? 'emerald' : 'red'"
            :valueColor="$kasAkhir >= 0 ? 'emerald' : 'red'"
        />
    </div>

    {{-- ===== Filter Parameter ===== --}}
    <x-ui.filter-bar
        :action="route('akuntansi.laporan.arus-kas')"
        submitLabel="Tampilkan"
        columns="grid-cols-1 sm:grid-cols-3 lg:grid-cols-4"
    >
        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Bulan</label>
            <select name="bulan" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                @foreach(range(1, 12) as $b)
                    <option value="{{ $b }}" @selected($b == $bulan)>
                        {{ \Carbon\Carbon::create()->month($b)->locale('id')->monthName }}
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Tahun</label>
            <select name="tahun" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                @foreach(range(date('Y')-2, date('Y')) as $t)
                    <option value="{{ $t }}" @selected($t == $tahun)>{{ $t }}</option>
                @endforeach
            </select>
        </div>
    </x-ui.filter-bar>

    {{-- ===== Tabel Arus Kas ===== --}}
    <x-ui.data-table
        title="Rincian Arus Kas"
        subtitle="Metode Tidak Langsung — {{ \Carbon\Carbon::create()->month($bulan)->locale('id')->monthName }} {{ $tahun }}"
    >
        <x-slot:head>
            <tr>
                <th class="px-6 py-2.5 text-left" colspan="2">Uraian Arus Kas</th>
                <th class="w-48 px-6 py-2.5 text-right">Nilai (Rp)</th>
            </tr>
        </x-slot:head>

        {{-- ARUS KAS DARI AKTIVITAS OPERASI --}}
        <tr class="bg-paper-50">
            <td colspan="3" class="px-6 py-2.5 text-xs font-bold uppercase tracking-wider text-merah-600">Arus Kas dari Aktivitas Operasi</td>
        </tr>
        <tr>
            <td class="w-8"></td>
            <td class="px-4 py-3 font-medium">Laba Bersih</td>
            <td class="px-6 py-2.5 text-right font-mono font-semibold tabular-nums {{ $labaBersih < 0 ? 'text-merah-600' : '' }}">
                {{ number_format($labaBersih, 2, ',', '.') }}
            </td>
        </tr>
        <tr>
            <td class="w-8"></td>
            <td class="px-4 py-2 text-sm italic text-ink-600">Penyesuaian untuk merekonsiliasi laba bersih menjadi kas bersih:</td>
            <td class="px-6 py-2"></td>
        </tr>
        <tr>
            <td class="w-8"></td>
            <td class="px-4 py-2 pl-8 text-ink-700">Beban Penyusutan Aset Tetap</td>
            <td class="px-6 py-2 text-right font-mono tabular-nums {{ $penyusutan < 0 ? 'text-merah-600' : 'text-ink-700' }}">
                {{ number_format($penyusutan, 2, ',', '.') }}
            </td>
        </tr>
        <tr>
            <td class="w-8"></td>
            <td class="px-4 py-2 pl-8 text-ink-700">(Peningkatan) / Penurunan Piutang</td>
            <td class="px-6 py-2 text-right font-mono tabular-nums {{ $perubahanPiutang < 0 ? 'text-merah-600' : 'text-ink-700' }}">
                {{ number_format($perubahanPiutang, 2, ',', '.') }}
            </td>
        </tr>
        <tr>
            <td class="w-8"></td>
            <td class="px-4 py-2 pl-8 text-ink-700">(Peningkatan) / Penurunan Persediaan</td>
            <td class="px-6 py-2 text-right font-mono tabular-nums {{ $perubahanPersediaan < 0 ? 'text-merah-600' : 'text-ink-700' }}">
                {{ number_format($perubahanPersediaan, 2, ',', '.') }}
            </td>
        </tr>
        <tr>
            <td class="w-8"></td>
            <td class="px-4 py-2 pl-8 text-ink-700">Peningkatan / (Penurunan) Hutang Lancar</td>
            <td class="px-6 py-2 text-right font-mono tabular-nums {{ $perubahanHutangLancar < 0 ? 'text-merah-600' : 'text-ink-700' }}">
                {{ number_format($perubahanHutangLancar, 2, ',', '.') }}
            </td>
        </tr>
        <tr class="border-t-2 border-paper-300 bg-paper-100">
            <td class="w-8"></td>
            <td class="px-4 py-3 font-semibold">Kas Bersih Disediakan dari Aktivitas Operasi</td>
            <td class="px-6 py-3 text-right font-mono font-bold tabular-nums {{ $arusKasOperasi < 0 ? 'text-merah-600' : '' }}">
                {{ number_format($arusKasOperasi, 2, ',', '.') }}
            </td>
        </tr>

        {{-- ARUS KAS DARI AKTIVITAS INVESTASI --}}
        <tr class="bg-paper-50">
            <td colspan="3" class="px-6 py-2.5 text-xs font-bold uppercase tracking-wider text-merah-600">Arus Kas dari Aktivitas Investasi</td>
        </tr>
        <tr>
            <td class="w-8"></td>
            <td class="px-4 py-3 text-ink-700">Perolehan / (Pelepasan) Aset Tetap</td>
            <td class="px-6 py-2.5 text-right font-mono tabular-nums {{ $perubahanAsetTetap < 0 ? 'text-merah-600' : 'text-ink-700' }}">
                {{ number_format($perubahanAsetTetap, 2, ',', '.') }}
            </td>
        </tr>
        <tr class="border-t-2 border-paper-300 bg-paper-100">
            <td class="w-8"></td>
            <td class="px-4 py-3 font-semibold">Kas Bersih Digunakan untuk Aktivitas Investasi</td>
            <td class="px-6 py-3 text-right font-mono font-bold tabular-nums {{ $arusKasInvestasi < 0 ? 'text-merah-600' : '' }}">
                {{ number_format($arusKasInvestasi, 2, ',', '.') }}
            </td>
        </tr>

        {{-- ARUS KAS DARI AKTIVITAS PENDANAAN --}}
        <tr class="bg-paper-50">
            <td colspan="3" class="px-6 py-2.5 text-xs font-bold uppercase tracking-wider text-merah-600">Arus Kas dari Aktivitas Pendanaan</td>
        </tr>
        <tr>
            <td class="w-8"></td>
            <td class="px-4 py-3 text-ink-700">Penerimaan / (Pembayaran) Hutang Jangka Panjang</td>
            <td class="px-6 py-2.5 text-right font-mono tabular-nums {{ $perubahanHutangPanjang < 0 ? 'text-merah-600' : 'text-ink-700' }}">
                {{ number_format($perubahanHutangPanjang, 2, ',', '.') }}
            </td>
        </tr>
        <tr>
            <td class="w-8"></td>
            <td class="px-4 py-3 text-ink-700">Setoran Modal / (Prive)</td>
            <td class="px-6 py-2.5 text-right font-mono tabular-nums {{ $perubahanModal < 0 ? 'text-merah-600' : 'text-ink-700' }}">
                {{ number_format($perubahanModal, 2, ',', '.') }}
            </td>
        </tr>
        <tr class="border-t-2 border-paper-300 bg-paper-100">
            <td class="w-8"></td>
            <td class="px-4 py-3 font-semibold">Kas Bersih Disediakan dari Aktivitas Pendanaan</td>
            <td class="px-6 py-3 text-right font-mono font-bold tabular-nums {{ $arusKasPendanaan < 0 ? 'text-merah-600' : '' }}">
                {{ number_format($arusKasPendanaan, 2, ',', '.') }}
            </td>
        </tr>

        {{-- SUMMARY KAS --}}
        <tr class="border-t-2 border-paper-300 bg-paper-50">
            <td class="w-8"></td>
            <td class="px-4 py-3 font-bold uppercase">Kenaikan / (Penurunan) Kas Bersih</td>
            <td class="px-6 py-3 text-right font-mono text-sm font-bold tabular-nums {{ $netCashFlow < 0 ? 'text-merah-600' : '' }}">
                {{ number_format($netCashFlow, 2, ',', '.') }}
            </td>
        </tr>
        <tr>
            <td class="w-8"></td>
            <td class="px-4 py-3 font-semibold text-ink-700">Saldo Kas Awal Periode</td>
            <td class="px-6 py-3 text-right font-mono font-semibold tabular-nums text-ink-700">
                {{ number_format($kasAwal, 2, ',', '.') }}
            </td>
        </tr>
        <tr class="border-t-4 border-double border-ink-900 bg-sawah-100/70">
            <td class="w-8"></td>
            <td class="px-4 py-4 font-bold uppercase">Saldo Kas Akhir Periode</td>
            <td class="px-6 py-4 text-right font-mono text-lg font-bold tabular-nums {{ $kasAkhir < 0 ? 'text-merah-600' : 'text-sawah-600' }}">
                {{ number_format($kasAkhir, 2, ',', '.') }}
            </td>
        </tr>
    </x-ui.data-table>

</x-layouts.akuntansi>
