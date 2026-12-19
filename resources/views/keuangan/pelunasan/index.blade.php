<x-layouts.akuntansi :title="request('jenis') === 'bayar_hutang' ? 'Pelunasan Hutang' : (request('jenis') === 'terima_piutang' ? 'Pelunasan Piutang' : 'Riwayat Pelunasan')" :showQuickNav="false">

    {{-- ===== Header Banner Gelap ===== --}}
    <x-ui.page-banner
        :title="request('jenis') === 'bayar_hutang' ? 'Pelunasan Hutang' : (request('jenis') === 'terima_piutang' ? 'Pelunasan Piutang' : 'Riwayat Pelunasan')"
        eyebrow="Buku Keuangan · Pelunasan"
        :subtitle="request('jenis') === 'bayar_hutang' ? 'Daftar pembayaran hutang kepada pemasok beserta status jurnalnya.' : (request('jenis') === 'terima_piutang' ? 'Daftar penerimaan pembayaran piutang beserta status jurnalnya.' : 'Daftar penerimaan pembayaran piutang dan pembayaran hutang beserta status posting jurnalnya.')"
        :count="number_format($items->total(), 0, ',', '.') . ' pelunasan'"
    >
        <x-slot:actions>
            <a href="{{ route('keuangan.pelunasan.create', request()->only('jenis')) }}"
               class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-sm font-semibold text-white shadow-xs transition-colors {{ request('jenis') === 'bayar_hutang' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-merah-500 hover:bg-merah-600' }}">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Catat Pelunasan</span>
            </a>
        </x-slot:actions>
    </x-ui.page-banner>

    {{-- ===== Filter Bar ===== --}}
    <x-ui.filter-bar
        :action="route('keuangan.pelunasan.index', request()->only('jenis'))"
        :resetUrl="request()->hasAny(['q','jenis','status']) ? route('keuangan.pelunasan.index', request()->only('jenis')) : null"
        submitLabel="Cari"
        :submitClass="request('jenis') === 'bayar_hutang' ? 'bg-emerald-600 hover:bg-emerald-700 focus:ring-emerald-500/40' : null"
        columns="grid-cols-1 sm:grid-cols-2 lg:grid-cols-4"
    >
        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Cari</label>
            <input
                type="text"
                name="q"
                value="{{ request('q') }}"
                placeholder="Cari pihak / kode..."
                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 {{ request('jenis') === 'bayar_hutang' ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:bg-white focus:outline-none"
            >
        </div>

        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Jenis</label>
            <select name="jenis" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 {{ request('jenis') === 'bayar_hutang' ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:bg-white focus:outline-none">
                @if (! in_array(request('jenis'), ['terima_piutang', 'bayar_hutang'], true))
                    <option value="">Semua Jenis</option>
                @endif
                @if (! in_array(request('jenis'), ['bayar_hutang'], true))
                    <option value="terima_piutang" @selected(request('jenis') === 'terima_piutang')>Terima Piutang</option>
                @endif
                @if (! in_array(request('jenis'), ['terima_piutang'], true))
                    <option value="bayar_hutang" @selected(request('jenis') === 'bayar_hutang')>Bayar Hutang</option>
                @endif
            </select>
        </div>

        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Status</label>
            <select name="status" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 {{ request('jenis') === 'bayar_hutang' ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:bg-white focus:outline-none">
                <option value="">Semua Status</option>
                <option value="T" @selected(request('status') === 'T')>Posted</option>
                <option value="F" @selected(request('status') === 'F')>Draft</option>
            </select>
        </div>
    </x-ui.filter-bar>

    {{-- ===== Tabel Pelunasan ===== --}}
    <x-ui.data-table
        title="Daftar Transaksi Pelunasan"
        subtitle="Klik Detail untuk melihat alokasi tagihan dan referensi jurnal"
        :empty="$items->isEmpty()"
        emptyMessage="Belum ada data pelunasan."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3 text-left">Tanggal</th>
                <th class="px-4 py-3 text-left">Kode</th>
                <th class="px-4 py-3 text-left">Jenis</th>
                <th class="px-4 py-3 text-left">Pihak</th>
                <th class="px-4 py-3 text-left">Kas / Bank</th>
                <th class="px-4 py-3 text-right">Total (Rp)</th>
                <th class="px-4 py-3 text-center">Status</th>
                <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
        </x-slot:head>

        @foreach ($items as $item)
            <tr>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-sm tabular-nums text-ink-700">
                    {{ $item->tanggal->format('d M Y') }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-sm font-semibold {{ $item->jenis === 'bayar_hutang' ? 'text-emerald-700' : 'text-merah-600' }}">
                    {{ $item->kode_pelunasan }}
                </td>
                <td class="px-4 py-3">
                    @if($item->jenis === 'terima_piutang')
                        <x-ui.status-badge variant="success" label="Terima Piutang" />
                    @else
                        <x-ui.status-badge variant="success" label="Bayar Hutang" />
                    @endif
                </td>
                <td class="px-4 py-3 text-sm font-medium">{{ $item->pihak->nama ?? '-' }}</td>
                <td class="px-4 py-3 text-sm text-ink-700">{{ $item->kasBank->nama ?? '-' }}</td>
                <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm font-semibold tabular-nums">
                    {{ number_format($item->total_nilai, 2, ',', '.') }}
                </td>
                <td class="px-4 py-3 text-center">
                    @if($item->status_posting === 'T')
                        <x-ui.status-badge status="posted" label="Posted" title="Jurnal #{{ $item->id_jurnal }}" />
                    @else
                        <x-ui.status-badge status="draft" label="Draft" />
                    @endif
                </td>
                <td class="px-4 py-3 text-right">
                    <a href="{{ route('keuangan.pelunasan.show', $item) }}"
                       class="inline-flex items-center rounded-md px-2.5 py-1 text-sm font-semibold transition-colors hover:opacity-80 {{ $item->jenis === 'bayar_hutang' ? 'bg-emerald-50 text-emerald-700' : 'bg-merah-50 text-merah-600' }}">
                        Detail &rarr;
                    </a>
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
