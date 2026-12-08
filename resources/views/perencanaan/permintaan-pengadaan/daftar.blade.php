<x-layouts.app :title="$title" eyebrow="Perencanaan Pengadaan">
    <div class="mx-auto max-w-6xl space-y-4">
        @if (session('status'))
            <div class="rounded-sm border border-sawah-500/40 bg-sawah-100 px-4 py-3 text-sm text-ink-900">{{ session('status') }}</div>
        @endif
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="font-mono text-[11px] uppercase tracking-wide text-ink-600/60">Perencanaan</p>
                <h1 class="mt-1 font-display text-2xl font-semibold text-ink-900">{{ $title }}</h1>
                <p class="mt-1 text-sm text-ink-600">PR draft dapat diajukan ke Gudang. Keputusan persetujuan atau penolakan hanya dilakukan oleh Gudang.</p>
            </div>
            <a href="{{ route('perencanaan.rekomendasi-pengadaan.index') }}" class="rounded-sm border border-paper-300 px-4 py-2 text-sm text-ink-700">Rekomendasi Pengadaan</a>
        </div>
        <div class="overflow-x-auto rounded-sm border border-paper-300 bg-paper-50">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-paper-300 bg-paper-200/60">
                    <tr><th class="px-4 py-3">Kode PR</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Gudang</th><th class="px-4 py-3">Barang</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr class="border-b border-paper-200 last:border-0">
                            <td class="px-4 py-3 font-medium">{{ $item->kode_permintaan }}</td>
                            <td class="px-4 py-3">{{ $item->tgl_pengajuan?->format('d M Y') }}</td>
                            <td class="px-4 py-3">{{ $item->gudang?->nama_gudang ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $item->detail->pluck('barang.nama_barang')->filter()->join(', ') ?: '—' }}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-3 py-1 text-xs {{ $item->status_badge_class }}">{{ $item->status_label }}</span></td>
                            <td class="px-4 py-3"><a class="font-semibold text-sawah-700 underline" href="{{ route('perencanaan.permintaan-pengadaan.show', $item->id_permintaan) }}">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td class="px-4 py-6 text-center text-ink-600" colspan="6">Belum ada PR.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $items->links() }}
    </div>
</x-layouts.app>
