<x-layouts.akuntansi title="Buku Hutang">

    {{-- ===== Header Banner Gelap ===== --}}
    <x-ui.page-banner
        title="Buku Hutang"
        eyebrow="Buku Keuangan · Hutang Usaha"
        subtitle="Pantau kewajiban hutang kepada pemasok/mitra, jadwal jatuh tempo, serta sisa saldo yang harus dibayarkan."
        :count="number_format($items->total(), 0, ',', '.') . ' kewajiban'"
    >
        <x-slot:actions>
            <a href="{{ route('keuangan.pelunasan.create', ['jenis' => 'bayar_hutang']) }}"
               class="inline-flex items-center gap-1.5 rounded-lg bg-merah-500 px-3.5 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-merah-600">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Bayar Hutang</span>
            </a>
        </x-slot:actions>
    </x-ui.page-banner>

    @php
        $totalAwalHutang = $items->sum('nilai_awal');
        $totalSisaHutang = $items->sum(fn ($it) => $it->sisa());
        $jumlahJatuhTempo = $items->filter(fn ($it) => $it->tgl_jatuh_tempo->isPast() && $it->status !== 'lunas')->count();
    @endphp

    {{-- ===== KPI Strip ===== --}}
    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <x-ui.kpi-card
            label="Total Nilai Awal (Halaman)"
            value="Rp {{ number_format($totalAwalHutang, 0, ',', '.') }}"
            caption="{{ $items->count() }} kewajiban ditampilkan"
            accent="blue"
        />
        <x-ui.kpi-card
            label="Sisa Hutang (Halaman)"
            value="Rp {{ number_format($totalSisaHutang, 0, ',', '.') }}"
            caption="Belum dibayarkan"
            accent="orange"
            :valueColor="$totalSisaHutang > 0 ? 'amber' : 'emerald'"
        />
        <x-ui.kpi-card
            label="Lewat Jatuh Tempo"
            value="{{ number_format($jumlahJatuhTempo, 0, ',', '.') }} kewajiban"
            caption="Segera jadwalkan pelunasan"
            :accent="$jumlahJatuhTempo > 0 ? 'red' : 'slate'"
            :valueColor="$jumlahJatuhTempo > 0 ? 'red' : null"
        />
    </div>

    {{-- ===== Filter Bar ===== --}}
    <x-ui.filter-bar
        :action="route('keuangan.hutang.index')"
        :resetUrl="request()->hasAny(['q','status']) ? route('keuangan.hutang.index') : null"
        submitLabel="Cari"
        columns="grid-cols-1 sm:grid-cols-3"
    >
        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Pihak / Kreditur</label>
            <input
                type="text"
                name="q"
                value="{{ request('q') }}"
                placeholder="Cari pihak..."
                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
            >
        </div>

        <div>
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Status</label>
            <select name="status" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                <option value="">Semua Status</option>
                <option value="belum_lunas" @selected(request('status') === 'belum_lunas')>Belum Lunas</option>
                <option value="sebagian" @selected(request('status') === 'sebagian')>Sebagian</option>
                <option value="lunas" @selected(request('status') === 'lunas')>Lunas</option>
            </select>
        </div>
    </x-ui.filter-bar>

    {{-- ===== Tabel Hutang ===== --}}
    <x-ui.data-table
        title="Daftar Hutang"
        subtitle="Klik Detail untuk melihat rincian dan mencatat pembayaran"
        :empty="$items->isEmpty()"
        emptyMessage="Belum ada data hutang."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3 text-left">Tanggal</th>
                <th class="px-4 py-3 text-left">Jatuh Tempo</th>
                <th class="px-4 py-3 text-left">Pihak</th>
                <th class="px-4 py-3 text-left">Sumber</th>
                <th class="px-4 py-3 text-right">Nilai Awal (Rp)</th>
                <th class="px-4 py-3 text-right">Sisa Hutang (Rp)</th>
                <th class="px-4 py-3 text-center">Status</th>
                <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
        </x-slot:head>

        @foreach ($items as $item)
            @php $isOverdue = $item->tgl_jatuh_tempo->isPast() && $item->status !== 'lunas'; @endphp
            <tr>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-sm tabular-nums text-ink-700">
                    {{ $item->tanggal->format('d M Y') }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-sm tabular-nums {{ $isOverdue ? 'font-bold text-merah-600' : 'text-ink-700' }}">
                    {{ $item->tgl_jatuh_tempo->format('d M Y') }}
                </td>
                <td class="px-4 py-3 text-sm font-semibold">{{ $item->pihak->nama ?? '-' }}</td>
                <td class="px-4 py-3 font-mono text-sm text-ink-700">{{ $item->sumber_tipe }} #{{ $item->sumber_id }}</td>
                <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm tabular-nums">{{ number_format($item->nilai_awal, 2, ',', '.') }}</td>
                <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm font-bold tabular-nums {{ $item->sisa() > 0 ? 'text-merah-600' : 'text-sawah-600' }}">
                    {{ number_format($item->sisa(), 2, ',', '.') }}
                </td>
                <td class="px-4 py-3 text-center">
                    @if($item->status === 'lunas')
                        <x-ui.status-badge status="lunas" label="Lunas" />
                    @elseif($item->status === 'sebagian')
                        <x-ui.status-badge status="sebagian" label="Sebagian" />
                    @else
                        <x-ui.status-badge variant="danger" label="Belum Lunas" />
                    @endif
                </td>
                <td class="px-4 py-3 text-right">
                    <a href="{{ route('keuangan.hutang.show', $item) }}"
                       class="inline-flex items-center rounded-md bg-merah-50 px-2.5 py-1 text-sm font-semibold text-merah-600 transition-colors hover:opacity-80">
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
