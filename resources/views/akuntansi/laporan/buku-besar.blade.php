<x-layouts.akuntansi title="Buku Besar">

    {{-- ===== Header Banner Gelap + Report Picker Pill Grid ===== --}}
    <x-ui.page-banner
        title="Buku Besar (General Ledger)"
        eyebrow="Laporan Keuangan · Mutasi Akun"
        subtitle="Rincian saldo awal, mutasi debet/kredit, dan saldo berjalan per akun pada periode yang dipilih."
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

    {{-- ===== Parameter Laporan ===== --}}
    <x-ui.filter-bar
        :action="route('akuntansi.laporan.buku-besar')"
        submitLabel="Tampilkan"
        columns="grid-cols-1 sm:grid-cols-2 lg:grid-cols-12"
    >
        <div class="lg:col-span-2">
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Tahun</label>
            <input type="number" name="tahun" value="{{ $tahun }}" min="2000" max="2099"
                   class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
        </div>
        <div class="lg:col-span-3">
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Bulan</label>
            <select name="bulan" onchange="this.form.submit()" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                @foreach(range(1,12) as $b)
                    <option value="{{ $b }}" @selected($b == $bulan)>
                        {{ \Carbon\Carbon::create()->month($b)->locale('id')->monthName }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2 lg:col-span-5">
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Rekening / Akun <span class="text-merah-500">*</span></label>
            <select name="kode_anak" required onchange="this.form.submit()" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                @foreach($akunList->groupBy('kelompok') as $grp => $items)
                    <optgroup label="{{ $grp }}">
                        @foreach($items as $akun)
                            <option value="{{ $akun->kode_anak }}" @selected($akun->kode_anak === $kodeAnak)>
                                {{ $akun->kode_anak }} — {{ $akun->nama_rekening }}
                            </option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
    </x-ui.filter-bar>

    @if(!$kodeAnak)
        <div class="rounded-xl border border-dashed border-paper-300 bg-white p-10 text-center text-sm text-ink-700">
            Pilih <strong>Akun</strong> di atas untuk menampilkan mutasi buku besar.
        </div>
    @elseif(!$adaBukuBesar && $mutasi->isEmpty())
        <div class="rounded-xl border border-dashed border-paper-300 bg-white p-10 text-center text-sm text-ink-700">
            Periode <strong>{{ \Carbon\Carbon::create()->month($bulan)->locale('id')->monthName }} {{ $tahun }}</strong>
            belum dibentuk di Buku Besar untuk akun <strong class="font-mono">{{ $kodeAnak }}</strong> — <strong>{{ $akunDipilih?->nama_rekening }}</strong>.
            <span class="mt-1.5 block text-sm text-ink-700">
                Pastikan Saldo Awal tahun {{ $tahun }} sudah dibuat, atau lakukan Tutup Buku tahun {{ $tahun - 1 }} terlebih dahulu.
            </span>
        </div>
    @else
        {{-- ===== Header Akun Dipilih ===== --}}
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-paper-300 border-l-4 border-l-merah-500 bg-white px-5 py-4 shadow-xs">
            <div>
                <p class="font-mono text-sm text-ink-700">
                    <span class="font-bold text-merah-600">{{ $kodeAnak }}</span> · {{ $akunDipilih?->kelompok }}
                </p>
                <h2 class="mt-0.5 text-base font-bold text-ink-900 sm:text-lg">{{ $akunDipilih?->nama_rekening }}</h2>
                <p class="mt-0.5 text-sm text-ink-700">
                    Periode {{ \Carbon\Carbon::create()->month($bulan)->locale('id')->monthName }} {{ $tahun }}
                </p>
            </div>
            <div>
                @if($akunDipilih?->posisi_normal === 'D')
                    <x-ui.status-badge variant="info" label="Posisi Normal: DEBET" />
                @else
                    <x-ui.status-badge variant="warning" label="Posisi Normal: KREDIT" />
                @endif
            </div>
        </div>

        {{-- ===== KPI Strip ===== --}}
        <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.kpi-card
                label="Saldo Awal"
                value="Rp {{ number_format($saldoAwal, 2, ',', '.') }}"
                accent="slate"
            />
            <x-ui.kpi-card
                label="Total Mutasi Debet"
                value="Rp {{ number_format($totalDebet, 2, ',', '.') }}"
                accent="blue"
            />
            <x-ui.kpi-card
                label="Total Mutasi Kredit"
                value="Rp {{ number_format($totalKredit, 2, ',', '.') }}"
                accent="amber"
            />
            <x-ui.kpi-card
                label="Saldo Akhir"
                value="Rp {{ number_format($saldoAkhir, 2, ',', '.') }}"
                :accent="$saldoAkhir < 0 ? 'red' : 'emerald'"
                :valueColor="$saldoAkhir < 0 ? 'red' : 'emerald'"
            />
        </div>

        {{-- ===== Tabel Mutasi ===== --}}
        <x-ui.data-table
            title="Mutasi Buku Besar"
            subtitle="{{ $kodeAnak }} — {{ $akunDipilih?->nama_rekening }}"
        >
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-left">Tanggal &amp; Jam</th>
                    <th class="px-4 py-3 text-left">No. Nota</th>
                    <th class="px-4 py-3 text-left">Keterangan</th>
                    <th class="px-4 py-3 text-right">Debet (Rp)</th>
                    <th class="px-4 py-3 text-right">Kredit (Rp)</th>
                    <th class="px-4 py-3 text-right">Saldo (Rp)</th>
                </tr>
            </x-slot:head>

            {{-- Baris saldo awal --}}
            <tr class="bg-paper-50">
                <td colspan="3" class="px-4 py-3 text-sm font-medium italic text-ink-700">
                    Saldo Awal Bulan {{ \Carbon\Carbon::create()->month($bulan)->locale('id')->monthName }} {{ $tahun }}
                </td>
                <td class="px-4 py-3 text-right font-mono text-sm text-ink-600">—</td>
                <td class="px-4 py-3 text-right font-mono text-sm text-ink-600">—</td>
                <td class="px-4 py-3 text-right font-mono text-sm font-bold tabular-nums">
                    {{ number_format($saldoAwal, 2, ',', '.') }}
                </td>
            </tr>

            @forelse ($mutasi as $row)
                <tr>
                    <td class="whitespace-nowrap px-4 py-3 font-mono text-sm tabular-nums text-ink-700">
                        {{ \Carbon\Carbon::parse($row->tanggal_jurnal)->format('d/m/Y H:i') }}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 font-mono text-sm">
                        <a href="{{ route('akuntansi.jurnal.show', $row->id_jurnal) }}"
                           class="font-semibold text-merah-600 hover:underline">
                            {{ $row->no_jurnal }}
                        </a>
                    </td>
                    <td class="px-4 py-3 text-sm text-ink-900">
                        {{ \Illuminate\Support\Str::limit($row->keterangan, 65) }}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm tabular-nums">
                        @if($row->debet > 0)
                            {{ number_format($row->debet, 2, ',', '.') }}
                        @else
                            <span class="text-ink-600">—</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm tabular-nums">
                        @if($row->kredit > 0)
                            {{ number_format($row->kredit, 2, ',', '.') }}
                        @else
                            <span class="text-ink-600">—</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm font-semibold tabular-nums {{ $row->saldo_berjalan < 0 ? 'text-merah-600' : '' }}">
                        {{ number_format($row->saldo_berjalan, 2, ',', '.') }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-4 py-6 text-center text-sm italic text-ink-600">
                        Tidak ada transaksi baru pada {{ \Carbon\Carbon::create()->month($bulan)->locale('id')->monthName }} {{ $tahun }} (saldo terbawa dari periode sebelumnya).
                    </td>
                </tr>
            @endforelse

            <x-slot:foot>
                <tr class="text-xs">
                    <td colspan="3" class="px-4 py-3 text-right uppercase tracking-wider text-ink-700">
                        Total Mutasi &amp; Saldo Akhir
                    </td>
                    <td class="px-4 py-3 text-right font-mono tabular-nums">
                        {{ number_format($totalDebet, 2, ',', '.') }}
                    </td>
                    <td class="px-4 py-3 text-right font-mono tabular-nums">
                        {{ number_format($totalKredit, 2, ',', '.') }}
                    </td>
                    <td class="px-4 py-3 text-right font-mono text-sm font-bold tabular-nums {{ $saldoAkhir < 0 ? 'text-merah-600' : 'text-sawah-600' }}">
                        {{ number_format($saldoAkhir, 2, ',', '.') }}
                    </td>
                </tr>
            </x-slot:foot>
        </x-ui.data-table>
    @endif

</x-layouts.akuntansi>
