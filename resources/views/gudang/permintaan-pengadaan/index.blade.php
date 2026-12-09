<x-layouts.app :title="$title" eyebrow="Gudang">
    <div class="mx-auto max-w-6xl space-y-4">
        @if (session('status'))
            <div class="rounded-sm border border-sawah-500/40 bg-sawah-100 px-4 py-3 text-sm text-ink-900">{{ session('status') }}</div>
        @endif
        <div>
            <p class="font-mono text-[11px] uppercase tracking-wide text-ink-600/60">Antrean Gudang</p>
            <h1 class="mt-1 font-display text-2xl font-semibold text-ink-900">{{ $title }}</h1>
            <p class="mt-1 text-sm text-ink-600">Periksa stok tersedia dan batas minimum/maksimum sebelum memutuskan PR. Persetujuan tidak mengubah stok atau membuat transaksi Pembelian.</p>
        </div>
        <div class="overflow-x-auto rounded-sm border border-paper-300 bg-paper-50">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-paper-300 bg-paper-200/60">
                    <tr><th class="px-4 py-3">Kode PR</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Gudang</th><th class="px-4 py-3">Barang</th><th class="px-4 py-3">Jumlah diminta</th><th class="px-4 py-3">Aksi</th></tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        @foreach ($item->detail as $detail)
                            <tr class="border-b border-paper-200 last:border-0">
                                <td class="px-4 py-3 font-medium">{{ $item->kode_permintaan }}</td>
                                <td class="px-4 py-3">{{ $item->tgl_pengajuan?->format('d M Y') }}</td>
                                <td class="px-4 py-3">{{ $item->gudang?->nama_gudang ?? '—' }}</td>
                                <td class="px-4 py-3">{{ $detail->barang?->nama_barang ?? '—' }}</td>
                                <td class="px-4 py-3">{{ number_format((float) $detail->jumlah_diminta, 2, ',', '.') }}</td>
                                <td class="px-4 py-3"><a class="font-semibold text-sawah-700 underline" href="{{ route('gudang.permintaan-pengadaan.show', $item->id_permintaan) }}">Periksa PR</a></td>
                            </tr>
                        @endforeach
                    @empty
                        <tr><td class="px-4 py-6 text-center text-ink-600" colspan="6">Belum ada PR yang menunggu verifikasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $items->links() }}
    </div>
</x-layouts.app>
