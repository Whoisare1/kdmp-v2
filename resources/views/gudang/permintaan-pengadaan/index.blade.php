<x-layouts.app title="Permintaan Pengadaan" eyebrow="Manajemen Gudang">
    <div class="mx-auto max-w-6xl space-y-5">
        <div>
            <p class="font-mono text-[11px] uppercase tracking-wide text-ink-600/60">Perencanaan → Gudang</p>
            <h1 class="mt-1 font-display text-2xl font-semibold text-ink-900">Permintaan Pengadaan</h1>
            <p class="mt-1 text-sm text-ink-600">Tinjau PR yang diajukan Perencanaan. Hanya PR yang disetujui Gudang diteruskan ke antrean Pembelian.</p>
        </div>

        @if (session('status'))
            <div class="rounded-sm border border-sawah-500/40 bg-sawah-100 px-4 py-3 text-sm text-ink-900">{{ session('status') }}</div>
        @endif

        <div class="overflow-x-auto rounded-sm border border-paper-300 bg-paper-50">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-paper-300 bg-paper-100 text-xs text-ink-600">
                    <tr>
                        <th class="px-4 py-3">Kode PR</th>
                        <th class="px-4 py-3">Tanggal diajukan</th>
                        <th class="px-4 py-3">Barang</th>
                        <th class="px-4 py-3">Gudang tujuan</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($permintaan as $item)
                        <tr class="border-b border-paper-200 last:border-0">
                            <td class="px-4 py-3 font-medium text-ink-900">{{ $item->kode_permintaan }}</td>
                            <td class="px-4 py-3">{{ $item->tgl_pengajuan?->format('d M Y') }}</td>
                            <td class="px-4 py-3">{{ $item->detail->first()?->barang?->nama_barang ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $item->gudang?->nama_gudang ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded-full border px-2 py-1 text-xs {{ $item->status_badge_class }}">{{ $item->status_label }}</span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('gudang.permintaan-pengadaan.show', $item->id_permintaan) }}" class="font-semibold text-sawah-800 underline">Tinjau</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-ink-600">Belum ada PR yang diajukan ke Gudang.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $permintaan->links() }}
    </div>
</x-layouts.app>
