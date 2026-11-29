<x-layouts.akuntansi title="Buku Jurnal Umum">

    {{-- ===== Header Banner Gelap ===== --}}
    <x-ui.page-banner
        title="Buku Jurnal Umum"
        eyebrow="Akuntansi · Jurnal Umum"
        subtitle="Pencatatan seluruh transaksi (Penjualan Kasir, Pengadaan Gudang, Kas, dan Penyesuaian) dalam satu buku jurnal flat dengan pelacakan saldo berjalan."
        :count="number_format($jurnal->total(), 0, ',', '.') . ' entri'"
    >
        <x-slot:actions>
            <button
                type="button"
                @click="$dispatch('open-transaksi-modal', { jenis: 'jurnal_manual' })"
                class="inline-flex items-center gap-1.5 rounded-lg bg-merah-500 px-4 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-merah-600"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Catat Transaksi / Jurnal</span>
            </button>
            @if($totalUnposted > 0)
                <form action="{{ route('akuntansi.jurnal.posting-semua') }}" method="POST" onsubmit="return confirm('Posting {{ $totalUnposted }} baris transaksi yang belum diposting via Stored Procedure?');">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg border border-padi-500 bg-padi-500 px-3.5 py-2 text-sm font-semibold text-ink-950 transition-colors hover:bg-padi-600">
                        <span>⚡ Posting Semua Antrean ({{ number_format($totalUnposted, 0, ',', '.') }})</span>
                    </button>
                </form>
            @endif
        </x-slot:actions>
    </x-ui.page-banner>

    {{-- ===== KPI Strip ===== --}}
    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.kpi-card
            label="Baris Posted"
            value="{{ number_format($totalPosted, 0, ',', '.') }}"
            caption="Sudah masuk ke Buku Besar"
            accent="emerald"
        />
        <x-ui.kpi-card
            label="Antrean Posting"
            value="{{ number_format($totalUnposted, 0, ',', '.') }}"
            caption="Menunggu proses posting"
            :accent="$totalUnposted > 0 ? 'amber' : 'slate'"
            :valueColor="$totalUnposted > 0 ? 'amber' : null"
        />
        <x-ui.kpi-card
            label="Total Debet (Halaman)"
            value="Rp {{ number_format($jurnal->sum('debet'), 0, ',', '.') }}"
            caption="Akumulasi debet tampil"
            accent="blue"
        />
        <x-ui.kpi-card
            label="Total Kredit (Halaman)"
            value="Rp {{ number_format($jurnal->sum('kredit'), 0, ',', '.') }}"
            caption="Akumulasi kredit tampil"
            accent="teal"
        />
    </div>

    {{-- ===== Filter Bar Inline ===== --}}
    <x-ui.filter-bar
        :action="route('akuntansi.jurnal.index')"
        :resetUrl="route('akuntansi.jurnal.index', ['tahun' => $tahun])"
        submitLabel="Tampilkan"
        columns="grid-cols-1 sm:grid-cols-2 lg:grid-cols-5"
    >
        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Tahun</label>
            <input
                type="number"
                name="tahun"
                value="{{ $tahun }}"
                min="2000"
                max="2099"
                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
            >
        </div>

        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Bulan</label>
            <select name="bulan" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                <option value="">Semua Bulan</option>
                @foreach(range(1,12) as $b)
                    <option value="{{ $b }}" @selected($b == $bulan)>
                        {{ \Carbon\Carbon::create()->month($b)->locale('id')->monthName }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Status Posting</label>
            <select name="status" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                <option value="">Semua Status</option>
                <option value="POSTED" @selected($status === 'POSTED')>POSTED (Sudah Dihitung)</option>
                <option value="UNPOSTED" @selected($status === 'UNPOSTED')>PENDING (Antrean)</option>
            </select>
        </div>

        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Cari</label>
            <input
                type="text"
                name="q"
                value="{{ $q }}"
                placeholder="No. nota, keterangan, kode akun..."
                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
            >
        </div>
    </x-ui.filter-bar>

    {{-- ===== Tabel Jurnal Flat ===== --}}
    <x-ui.data-table
        title="Daftar Baris Jurnal"
        :subtitle="$jurnal->total() > 0 ? 'Menampilkan ' . $jurnal->firstItem() . '–' . $jurnal->lastItem() . ' dari ' . number_format($jurnal->total(), 0, ',', '.') . ' entri jurnal' : 'Belum ada transaksi untuk filter ini'"
        :empty="$jurnal->isEmpty()"
        emptyMessage="Tidak ada baris jurnal untuk filter yang dipilih. Transaksi dari kasir, pengadaan, atau saldo awal akan otomatis muncul di sini."
    >
        <x-slot:head>
            <tr>
                @if(! $idEntitas)
                    <th class="px-4 py-3 text-left">Entitas</th>
                @endif
                <th class="px-4 py-3 text-left">Waktu Transaksi</th>
                <th class="px-4 py-3 text-left">No. Nota</th>
                <th class="px-4 py-3 text-left">Kode Akun</th>
                <th class="px-4 py-3 text-left">Nama Rekening</th>
                <th class="max-w-xs px-4 py-3 text-left">Keterangan</th>
                <th class="px-4 py-3 text-right">Debet (Rp)</th>
                <th class="px-4 py-3 text-right">Kredit (Rp)</th>
                <th class="px-4 py-3 text-right">Saldo Berjalan (Rp)</th>
                <th class="px-4 py-3 text-center">Status</th>
                <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
        </x-slot:head>

        @foreach($jurnal as $j)
            <tr>
                @if(! $idEntitas)
                    <td class="whitespace-nowrap px-4 py-3 text-sm font-medium text-ink-900">
                        {{ $j->entitas?->nama_entitas ?? "Entitas #{$j->id_entitas}" }}
                    </td>
                @endif
                <td class="whitespace-nowrap px-4 py-3 font-mono text-sm tabular-nums text-ink-700">
                    {{ \Carbon\Carbon::parse($j->tanggal_transaksi)->format('d M Y H:i:s') }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-sm font-semibold">
                    <a href="{{ route('akuntansi.jurnal.show', $j->id_jurnal) }}" class="text-merah-600 hover:underline">
                        {{ $j->nota }}
                    </a>
                </td>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-sm font-semibold text-ink-900">
                    {{ $j->kode_anak }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-sm font-medium text-ink-900">
                    {{ $j->akun?->nama_rekening ?? '-' }}
                </td>
                <td class="max-w-xs truncate px-4 py-3 text-sm text-ink-700" title="{{ $j->keterangan }}">
                    {{ $j->keterangan ?? '—' }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm font-medium tabular-nums">
                    {{ $j->debet > 0 ? number_format($j->debet, 0, ',', '.') : '—' }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm font-medium tabular-nums">
                    {{ $j->kredit > 0 ? number_format($j->kredit, 0, ',', '.') : '—' }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm font-semibold tabular-nums {{ $j->saldo < 0 ? 'text-merah-600' : 'text-sawah-600' }}">
                    {{ number_format($j->saldo, 0, ',', '.') }}
                </td>
                <td class="px-4 py-3 text-center">
                    <x-ui.status-badge
                        :status="$j->status_posting ? 'posted' : 'pending'"
                        :label="$j->status_posting ? 'POSTED' : 'PENDING'"
                    />
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right">
                    @php
                        $isRevRow = str_starts_with((string) $j->nota, 'REV-');
                        $isLockedRow = str_starts_with((string) $j->nota, 'SA-') || str_starts_with((string) $j->nota, 'TTP-');
                    @endphp
                    <div class="inline-flex items-center justify-end gap-1.5">
                        <a
                            href="{{ route('akuntansi.jurnal.show', $j->id_jurnal) }}"
                            class="inline-flex items-center rounded-md border border-paper-300 bg-paper-50 px-2.5 py-1 text-xs font-semibold text-ink-800 transition hover:bg-paper-200"
                        >
                            Detail
                        </a>
                        @if($j->status_posting && ! $isRevRow && ! $isLockedRow)
                            <a
                                href="{{ route('akuntansi.jurnal.show', ['jurnal' => $j->id_jurnal, 'balik' => 1]) }}"
                                class="inline-flex items-center rounded-md border border-merah-400/50 bg-merah-50 px-2.5 py-1 text-xs font-semibold text-merah-600 transition hover:bg-merah-500 hover:text-white"
                                title="Buat Jurnal Pembalik untuk nota {{ $j->nota }}"
                            >
                                ↺ Balik
                            </a>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach

        @if($jurnal->isNotEmpty())
            <x-slot:foot>
                <tr class="text-sm">
                    <td colspan="{{ ! $idEntitas ? 6 : 5 }}" class="px-4 py-3 text-right text-xs font-bold uppercase tracking-wider text-ink-700">Total Halaman:</td>
                    <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($jurnal->sum('debet'), 0, ',', '.') }}</td>
                    <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($jurnal->sum('kredit'), 0, ',', '.') }}</td>
                    <td colspan="3"></td>
                </tr>
            </x-slot:foot>
        @endif

        @if($jurnal->hasPages())
            <x-slot:pagination>
                {{ $jurnal->links() }}
            </x-slot:pagination>
        @endif
    </x-ui.data-table>

</x-layouts.akuntansi>
