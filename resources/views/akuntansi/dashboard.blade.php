<x-layouts.akuntansi title="Dashboard Akuntansi">

    {{-- 1. Dark Page Header Banner (BizBooks Pro Style) --}}
    <x-ui.page-banner
        title="Dashboard Akuntansi"
        eyebrow="Modul Akuntansi · Ringkasan Keuangan"
        subtitle="Pantau posisi kas & bank, neraca, laba/rugi berjalan, antrean posting jurnal, dan akses cepat laporan keuangan periode {{ $namaBulan }} {{ $tahun }}."
        :count="$totalCoaAktif . ' akun transaksi'"
    >
        <x-slot:actions>
            <form method="GET" action="{{ route('akuntansi.dashboard') }}" class="flex flex-wrap items-center gap-2">
                <select
                    name="bulan"
                    onchange="this.form.submit()"
                    class="rounded-lg border border-ink-700 bg-ink-800 px-2.5 py-2 text-sm font-medium text-white focus:border-merah-500 focus:outline-none"
                >
                    @foreach($bulanLabels as $num => $label)
                        <option value="{{ $num }}" @selected($num === $bulan) class="bg-ink-900 text-white">{{ $label }}</option>
                    @endforeach
                </select>
                <input
                    type="number"
                    name="tahun"
                    value="{{ $tahun }}"
                    min="2000"
                    max="2099"
                    onchange="this.form.submit()"
                    class="w-20 rounded-lg border border-ink-700 bg-ink-800 px-2.5 py-2 font-mono text-sm text-white focus:border-merah-500 focus:outline-none"
                >
            </form>

            <button
                type="button"
                @click="$dispatch('open-transaksi-modal', { jenis: 'masuk' })"
                class="inline-flex items-center gap-1.5 rounded-lg bg-merah-500 px-4 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-merah-600"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Catat Transaksi</span>
            </button>

            @if($totalUnposted > 0 && Route::has('akuntansi.jurnal.posting-semua'))
                <form action="{{ route('akuntansi.jurnal.posting-semua') }}" method="POST" onsubmit="return confirm('Posting {{ $totalUnposted }} baris antrean jurnal ke Buku Besar sekarang?');">
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-padi-500 bg-padi-500 px-3.5 py-2 text-sm font-semibold text-ink-950 transition-colors hover:bg-padi-600"
                    >
                        <span>Posting Antrean ({{ number_format($totalUnposted, 0, ',', '.') }})</span>
                    </button>
                </form>
            @endif
        </x-slot:actions>
    </x-ui.page-banner>

    {{-- 2. Insight / Alert Banners (BizBooks Pastel Left-Border Alerts) --}}
    <div class="mb-5 space-y-2.5">
        @if($totalUnposted > 0)
            <div class="flex flex-col gap-3 rounded-xl border border-padi-500/50 border-l-4 border-l-padi-500 bg-padi-100/80 px-4 py-3 text-ink-900 sm:flex-row sm:items-center sm:justify-between">
                <div class="text-xs sm:text-sm">
                    <span class="font-semibold">{{ number_format($totalUnposted, 0, ',', '.') }} baris jurnal menunggu posting</span>
                    &mdash; lakukan posting agar saldo Buku Besar, Neraca, dan Laba Rugi selalu mutakhir.
                </div>
                <a href="{{ route('akuntansi.jurnal.index') }}" class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-padi-500 px-3.5 py-2 text-sm font-semibold text-ink-950 transition-colors hover:bg-padi-600">
                    <span>Buka Jurnal &rarr;</span>
                </a>
            </div>
        @endif

        @if(!$isBalance)
            <div class="flex flex-col gap-3 rounded-xl border border-merah-400 border-l-4 border-l-merah-500 bg-merah-50 px-4 py-3 text-merah-700 sm:flex-row sm:items-center sm:justify-between">
                <div class="text-xs sm:text-sm">
                    <span class="font-semibold">Neraca periode {{ $namaBulan }} {{ $tahun }} belum seimbang</span>
                    &mdash; selisih sebesar <span class="font-mono font-bold">Rp {{ number_format(abs($selisihNeraca), 0, ',', '.') }}</span>. Periksa jurnal atau saldo awal.
                </div>
                <a href="{{ route('akuntansi.laporan.neraca', ['tahun' => $tahun, 'bulan' => $bulan]) }}" class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-merah-500 px-3 py-1.5 text-sm font-semibold text-white transition-colors hover:bg-merah-600">
                    <span>Cek Neraca &rarr;</span>
                </a>
            </div>
        @endif
    </div>

    {{-- 3. Primary KPI Stat Cards Grid (BizBooks 4px Left Accent Cards) --}}
    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.kpi-card
            label="Kas & Bank"
            sublabel="Saldo aktif per {{ $namaBulan }} {{ $tahun }}"
            value="Rp {{ number_format($totalKasBank, 0, ',', '.') }}"
            caption="{{ $kasBankRows->count() }} akun kas & bank aktif"
            accent="blue"
            :href="route('akuntansi.laporan.buku-besar', ['tahun' => $tahun, 'bulan' => $bulan])"
        />

        <x-ui.kpi-card
            label="Total Aset (Aktiva)"
            sublabel="Posisi neraca akhir bulan"
            value="Rp {{ number_format($totalAktiva, 0, ',', '.') }}"
            caption="Termasuk piutang Rp {{ number_format($totalPiutang, 0, ',', '.') }}"
            accent="emerald"
            :href="route('akuntansi.laporan.neraca', ['tahun' => $tahun, 'bulan' => $bulan])"
        />

        <x-ui.kpi-card
            label="Total Kewajiban"
            sublabel="Utang jangka pendek & panjang"
            value="Rp {{ number_format($totalKewajiban, 0, ',', '.') }}"
            caption="Ekuitas dasar Rp {{ number_format($totalModal, 0, ',', '.') }}"
            accent="orange"
            :href="route('keuangan.hutang.index')"
        />

        <x-ui.kpi-card
            label="Laba / Rugi Berjalan (SHU)"
            sublabel="Akumulasi Jan – {{ $namaBulan }} {{ $tahun }}"
            value="Rp {{ number_format($labaBersih, 0, ',', '.') }}"
            caption="Pendapatan Rp {{ number_format($totalPendapatan, 0, ',', '.') }}"
            :accent="$labaBersih >= 0 ? 'teal' : 'red'"
            :valueColor="$labaBersih >= 0 ? 'emerald' : 'red'"
            :href="route('akuntansi.laporan.laba-rugi', ['tahun' => $tahun, 'bulan_dari' => 1, 'bulan_sampai' => $bulan])"
        />
    </div>

    {{-- 4. Middle Grid: Kas & Bank + Quick Actions (Left) & Balance Summary (Right) --}}
    <div class="mb-6 grid grid-cols-1 gap-5 lg:grid-cols-12">

        {{-- Left Column: Rincian Kas & Bank + Shortcut Laporan --}}
        <div class="space-y-5 lg:col-span-7">
            {{-- Quick Actions Toolbar (BizBooks Transaction Hub Style) --}}
            <div class="rounded-xl border border-paper-300 bg-white p-4 shadow-xs sm:p-5">
                <x-ui.section-header
                    title="Akses Cepat Modul Akuntansi"
                    subtitle="Buka pencatatan transaksi, jurnal, atau laporan keuangan dalam satu klik."
                />
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('keuangan.kas-transaksi.index') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm font-semibold text-ink-900 transition-colors hover:border-merah-500 hover:text-merah-600">
                        <span>Transaksi Harian</span>
                    </a>
                    <a href="{{ route('akuntansi.jurnal.index') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm font-semibold text-ink-900 transition-colors hover:border-merah-500 hover:text-merah-600">
                        <span>Jurnal Umum</span>
                    </a>
                    <a href="{{ route('akuntansi.laporan.buku-besar', ['tahun' => $tahun, 'bulan' => $bulan]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm font-semibold text-ink-900 transition-colors hover:border-merah-500 hover:text-merah-600">
                        <span>Buku Besar</span>
                    </a>
                    <a href="{{ route('akuntansi.laporan.neraca', ['tahun' => $tahun, 'bulan' => $bulan]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm font-semibold text-ink-900 transition-colors hover:border-merah-500 hover:text-merah-600">
                        <span>Neraca</span>
                    </a>
                    <a href="{{ route('akuntansi.laporan.laba-rugi', ['tahun' => $tahun, 'bulan_dari' => 1, 'bulan_sampai' => $bulan]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm font-semibold text-ink-900 transition-colors hover:border-merah-500 hover:text-merah-600">
                        <span>Laba Rugi</span>
                    </a>
                    <a href="{{ route('akuntansi.laporan.arus-kas', ['tahun' => $tahun, 'bulan' => $bulan]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm font-semibold text-ink-900 transition-colors hover:border-merah-500 hover:text-merah-600">
                        <span>Arus Kas</span>
                    </a>
                    <a href="{{ route('master.coa.index') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm font-semibold text-ink-900 transition-colors hover:border-merah-500 hover:text-merah-600">
                        <span>Chart of Accounts</span>
                    </a>
                    <a href="{{ route('akuntansi.saldo-awal.index') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm font-semibold text-ink-900 transition-colors hover:border-merah-500 hover:text-merah-600">
                        <span>Saldo Awal</span>
                    </a>
                    <a href="{{ route('akuntansi.aset-tetap.index') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm font-semibold text-ink-900 transition-colors hover:border-merah-500 hover:text-merah-600">
                        <span>Aset Tetap</span>
                    </a>
                    <a href="{{ route('akuntansi.tutup-buku.index') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm font-semibold text-ink-900 transition-colors hover:border-merah-500 hover:text-merah-600">
                        <span>Tutup Buku</span>
                    </a>
                </div>
            </div>

            {{-- Rincian Saldo Kas & Bank --}}
            <x-ui.data-table
                title="Rincian Saldo Kas & Bank"
                subtitle="Posisi akhir per {{ $namaBulan }} {{ $tahun }}"
                :empty="$kasBankRows->isEmpty()"
                emptyMessage="Belum ada saldo kas atau bank pada periode ini."
                compact
            >
                <x-slot:head>
                    <tr>
                        <th class="px-4 py-3">Kode</th>
                        <th class="px-4 py-3">Nama Akun</th>
                        <th class="px-4 py-3 text-right">Saldo</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </x-slot:head>

                @foreach($kasBankRows as $kas)
                    <tr>
                        <td class="px-4 py-3 font-mono font-semibold text-merah-600">{{ $kas->kode_anak }}</td>
                        <td class="px-4 py-3 font-medium">{{ $kas->nama_rekening }}</td>
                        <td class="px-4 py-3 text-right font-mono font-semibold tabular-nums">
                            Rp {{ number_format($kas->saldo, 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a
                                href="{{ route('akuntansi.laporan.buku-besar', ['tahun' => $tahun, 'bulan' => $bulan, 'kode_anak' => $kas->kode_anak]) }}"
                                class="inline-flex rounded-md bg-merah-50 px-2.5 py-1 text-sm font-semibold text-merah-600 transition-colors hover:opacity-80"
                            >
                                Buku Besar
                            </a>
                        </td>
                    </tr>
                @endforeach

                <x-slot:foot>
                    <tr>
                        <td colspan="2" class="px-4 py-3 text-sm uppercase tracking-wider text-ink-700">Total Kas &amp; Bank</td>
                        <td class="px-4 py-3 text-right font-mono text-sm tabular-nums">Rp {{ number_format($totalKasBank, 0, ',', '.') }}</td>
                        <td></td>
                    </tr>
                </x-slot:foot>
            </x-ui.data-table>
        </div>

        {{-- Right Column: Ringkasan Persamaan Akuntansi & Status Jurnal --}}
        <div class="space-y-5 lg:col-span-5">
            <div class="rounded-xl border border-paper-300 bg-white p-4 shadow-xs sm:p-5">
                <x-ui.section-header
                    title="Kesehatan Persamaan Akuntansi"
                    subtitle="Aset = Kewajiban + Modal + SHU Berjalan"
                >
                    <x-slot:actions>
                        <x-ui.status-badge
                            :status="$isBalance ? 'balanced' : 'unbalanced'"
                            :label="$isBalance ? 'Seimbang' : 'Selisih'"
                        />
                    </x-slot:actions>
                </x-ui.section-header>

                <dl class="mt-3 space-y-2.5 text-sm">
                    <div class="flex items-center justify-between border-b border-paper-200 pb-2">
                        <dt class="text-ink-700">Total Aset (Aktiva)</dt>
                        <dd class="font-mono font-bold tabular-nums text-ink-900">
                            Rp {{ number_format($totalAktiva, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between border-b border-paper-200 pb-2">
                        <dt class="text-ink-700">Total Kewajiban</dt>
                        <dd class="font-mono font-semibold tabular-nums text-ink-900">
                            Rp {{ number_format($totalKewajiban, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between border-b border-paper-200 pb-2">
                        <dt class="text-ink-700">Modal / Ekuitas</dt>
                        <dd class="font-mono font-semibold tabular-nums text-ink-900">
                            Rp {{ number_format($totalModal, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between border-b border-paper-200 pb-2">
                        <dt class="text-ink-700">SHU / Laba Rugi Berjalan</dt>
                        <dd class="font-mono font-semibold tabular-nums {{ $labaBersih >= 0 ? 'text-sawah-600' : 'text-merah-600' }}">
                            Rp {{ number_format($labaBersih, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between rounded-lg bg-paper-50 px-3 py-2">
                        <dt class="font-semibold text-ink-900">Total Pasiva</dt>
                        <dd class="font-mono font-bold tabular-nums text-merah-600">
                            Rp {{ number_format($totalPassiva, 0, ',', '.') }}
                        </dd>
                    </div>
                </dl>
            </div>

            <div class="rounded-xl border border-paper-300 bg-white p-4 shadow-xs sm:p-5">
                <x-ui.section-header
                    title="Ringkasan Laba Rugi & Jurnal"
                    subtitle="Performa s.d. {{ $namaBulan }} {{ $tahun }}"
                />

                <div class="mt-3 grid grid-cols-2 gap-3 text-xs">
                    <div class="rounded-lg border border-paper-300 bg-paper-50 p-3">
                        <p class="text-xs font-bold uppercase tracking-wider text-ink-600">Pendapatan</p>
                        <p class="mt-1 font-mono text-sm font-bold tabular-nums text-sawah-600">
                            Rp {{ number_format($totalPendapatan, 0, ',', '.') }}
                        </p>
                    </div>
                    <div class="rounded-lg border border-paper-300 bg-paper-50 p-3">
                        <p class="text-xs font-bold uppercase tracking-wider text-ink-600">HPP &amp; Biaya</p>
                        <p class="mt-1 font-mono text-sm font-bold tabular-nums text-padi-600">
                            Rp {{ number_format($totalHpp + $totalBiaya, 0, ',', '.') }}
                        </p>
                    </div>
                    <div class="rounded-lg border border-paper-300 bg-paper-50 p-3">
                        <p class="text-xs font-bold uppercase tracking-wider text-ink-600">Jurnal Posted</p>
                        <p class="mt-1 font-mono text-sm font-bold tabular-nums text-ink-900">
                            {{ number_format($totalPosted, 0, ',', '.') }} baris
                        </p>
                    </div>
                    <div class="rounded-lg border border-paper-300 bg-paper-50 p-3">
                        <p class="text-xs font-bold uppercase tracking-wider text-ink-600">Entri Bulan Ini</p>
                        <p class="mt-1 font-mono text-sm font-bold tabular-nums text-merah-600">
                            {{ number_format($jurnalPeriodeCount, 0, ',', '.') }} baris
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 5. Recent Journal Activity Table --}}
    <x-ui.data-table
        title="Aktivitas Jurnal Terbaru"
        subtitle="10 baris jurnal terakhir yang tercatat di buku jurnal"
        :empty="$recentJurnal->isEmpty()"
        emptyMessage="Belum ada baris jurnal tercatat."
    >
        <x-slot:header>
            <a
                href="{{ route('akuntansi.jurnal.index') }}"
                class="inline-flex items-center gap-1 rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm font-semibold text-merah-600 transition-colors hover:border-merah-500"
            >
                <span>Lihat Semua Jurnal &rarr;</span>
            </a>
        </x-slot:header>

        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Tanggal</th>
                <th class="px-4 py-3">No. Bukti</th>
                <th class="px-4 py-3">Akun</th>
                <th class="px-4 py-3">Keterangan</th>
                <th class="px-4 py-3 text-right">Debet</th>
                <th class="px-4 py-3 text-right">Kredit</th>
                <th class="px-4 py-3 text-center">Status</th>
            </tr>
        </x-slot:head>

        @foreach($recentJurnal as $row)
            <tr>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-sm text-ink-700">
                    {{ \Carbon\Carbon::parse($row->tanggal_transaksi)->format('d/m/Y') }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-sm font-semibold text-merah-600">
                    @if($row->nota)
                        <a href="{{ route('akuntansi.jurnal.show', $row->id_jurnal) }}" class="hover:underline">
                            {{ $row->nota }}
                        </a>
                    @else
                        -
                    @endif
                </td>
                <td class="px-4 py-3">
                    <span class="font-mono text-sm font-semibold text-ink-900">{{ $row->kode_anak }}</span>
                    <span class="ml-1 text-sm text-ink-700">{{ $row->nama_rekening ?? '-' }}</span>
                </td>
                <td class="max-w-xs truncate px-4 py-3 text-sm text-ink-700" title="{{ $row->keterangan }}">
                    {{ $row->keterangan ?? '-' }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm tabular-nums">
                    {{ (float) $row->debet > 0 ? 'Rp ' . number_format((float) $row->debet, 0, ',', '.') : '-' }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm tabular-nums">
                    {{ (float) $row->kredit > 0 ? 'Rp ' . number_format((float) $row->kredit, 0, ',', '.') : '-' }}
                </td>
                <td class="px-4 py-3 text-center">
                    <x-ui.status-badge
                        :status="$row->status_posting ? 'posted' : 'pending'"
                        :label="$row->status_posting ? 'Posted' : 'Antrean'"
                    />
                </td>
            </tr>
        @endforeach
    </x-ui.data-table>

</x-layouts.akuntansi>
