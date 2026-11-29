<x-layouts.akuntansi title="Transaksi Kas Harian">

    {{-- ===== Header Banner Gelap ===== --}}
    <x-ui.page-banner
        title="Transaksi Kas Harian"
        eyebrow="Akuntansi · Kas Masuk / Keluar / Mutasi"
        subtitle="Catat dan pantau pemasukan kas, pengeluaran operasional, serta mutasi antar rekening kas dan bank secara realtime."
        :count="number_format($items->total(), 0, ',', '.') . ' transaksi'"
    >
        <x-slot:actions>
            <button
                type="button"
                @click="$dispatch('open-transaksi-modal', { jenis: 'masuk' })"
                class="inline-flex items-center gap-1.5 rounded-lg bg-merah-500 px-4 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-merah-600"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Transaksi Baru</span>
            </button>
        </x-slot:actions>
    </x-ui.page-banner>

    {{-- ===== Widget Saldo Realtime per Rekening Kas/Bank ===== --}}
    @if($kasBanks->isNotEmpty())
        <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @php $accents = ['blue', 'emerald', 'teal', 'amber']; @endphp
            @foreach($kasBanks as $idx => $kas)
                @php
                    $saldo = $saldoKas->get($kas->kode_akun);
                    $total = $saldo ? $saldo->total_saldo : 0;
                @endphp
                <x-ui.kpi-card
                    :label="$kas->nama"
                    :sublabel="$kas->kode_akun . ($kas->no_rekening ? ' · ' . $kas->no_rekening : '')"
                    value="Rp {{ number_format($total, 2, ',', '.') }}"
                    caption="Saldo rekening realtime"
                    :accent="$accents[$idx % count($accents)]"
                />
            @endforeach
        </div>
    @endif

    {{-- ===== Filter Pencarian ===== --}}
    <x-ui.filter-bar
        :action="route('keuangan.kas-transaksi.index')"
        :resetUrl="request('q') ? route('keuangan.kas-transaksi.index') : null"
        submitLabel="Cari"
        columns="grid-cols-1 sm:grid-cols-3"
    >
        <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Cari Transaksi</label>
            <input
                type="text"
                name="q"
                value="{{ request('q') }}"
                placeholder="Cari nomor transaksi atau keterangan..."
                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
            >
        </div>
    </x-ui.filter-bar>

    {{-- ===== Tabel Transaksi Kas ===== --}}
    <x-ui.data-table
        title="Riwayat Transaksi Kas & Bank"
        subtitle="Daftar pemasukan, pengeluaran, dan mutasi antar kas"
        :empty="$items->isEmpty()"
        emptyMessage="Belum ada transaksi kas."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3 text-left">Tanggal</th>
                <th class="px-4 py-3 text-left">No. Transaksi</th>
                <th class="px-4 py-3 text-left">Jenis</th>
                <th class="px-4 py-3 text-left">Kas / Bank</th>
                <th class="px-4 py-3 text-left">Keterangan</th>
                <th class="px-4 py-3 text-right">Nilai (Rp)</th>
                <th class="px-4 py-3 text-center">Status</th>
                <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
        </x-slot:head>

        @foreach ($items as $item)
            <tr>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-sm tabular-nums text-ink-700">
                    {{ $item->tanggal->format('d M Y') }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-sm font-semibold text-merah-600">
                    {{ $item->kode_trx }}
                </td>
                <td class="px-4 py-3">
                    @if($item->jenis === 'masuk')
                        <x-ui.status-badge variant="success" label="Masuk" />
                    @elseif($item->jenis === 'keluar')
                        <x-ui.status-badge variant="danger" label="Keluar" />
                    @else
                        <x-ui.status-badge variant="info" label="Mutasi" />
                    @endif
                </td>
                <td class="px-4 py-3 text-sm">
                    <span class="font-medium text-ink-900">{{ $item->kasBank->nama ?? '-' }}</span>
                    @if($item->jenis === 'mutasi_antar_kas' && $item->id_kas_bank_tujuan)
                        @php $kasTujuan = $kasBanks->firstWhere('id_kas_bank', $item->id_kas_bank_tujuan); @endphp
                        <span class="block text-sm text-ink-700">&rarr; {{ $kasTujuan->nama ?? 'Unknown' }}</span>
                    @endif
                </td>
                <td class="max-w-xs truncate px-4 py-3 text-sm text-ink-700" title="{{ $item->keterangan }}">
                    {{ \Illuminate\Support\Str::limit($item->keterangan, 45) }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm font-semibold tabular-nums">
                    {{ number_format($item->nilai, 2, ',', '.') }}
                </td>
                <td class="px-4 py-3 text-center">
                    @if($item->status_posting === 'T')
                        <x-ui.status-badge status="posted" label="Posted" title="Jurnal #{{ $item->id_jurnal }}" />
                    @else
                        <x-ui.status-badge status="draft" label="Draft" />
                    @endif
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right">
                    @if($item->status_posting === 'T' && $item->id_jurnal)
                        <div class="inline-flex items-center justify-end gap-1.5">
                            <a
                                href="{{ route('akuntansi.jurnal.show', $item->id_jurnal) }}"
                                class="inline-flex items-center rounded-md border border-paper-300 bg-paper-50 px-2.5 py-1 text-xs font-semibold text-ink-800 transition hover:bg-paper-200"
                            >
                                Jurnal
                            </a>
                            <a
                                href="{{ route('akuntansi.jurnal.show', ['jurnal' => $item->id_jurnal, 'balik' => 1]) }}"
                                class="inline-flex items-center rounded-md border border-merah-400/50 bg-merah-50 px-2.5 py-1 text-xs font-semibold text-merah-600 transition hover:bg-merah-500 hover:text-white"
                                title="Buat Jurnal Pembalik untuk {{ $item->kode_trx }}"
                            >
                                ↺ Balik
                            </a>
                        </div>
                    @else
                        <span class="text-xs text-ink-600">—</span>
                    @endif
                </td>
            </tr>
        @endforeach

        @if($items->hasPages())
            <x-slot:pagination>
                {{ $items->links() }}
            </x-slot:pagination>
        @endif
    </x-ui.data-table>

</x-layouts.akuntansi>
