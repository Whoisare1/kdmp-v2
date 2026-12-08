<x-layouts.app :title="$title" eyebrow="Gudang">
    <div class="mx-auto max-w-5xl space-y-6">
        @if (session('status'))
            <div class="rounded-sm border border-sawah-500/40 bg-sawah-100 px-4 py-3 text-sm text-ink-900">{{ session('status') }}</div>
        @endif
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="font-mono text-[11px] uppercase tracking-wide text-ink-600/60">Permintaan menunggu pemeriksaan</p>
                <h1 class="mt-1 font-display text-2xl font-semibold text-ink-900">{{ $item->kode_permintaan }}</h1>
                <p class="mt-1 text-sm text-ink-600">{{ $item->gudang?->nama_gudang ?? 'Gudang' }} · {{ $item->tgl_pengajuan?->format('d M Y') }}</p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs {{ $item->status_badge_class }}">{{ $item->status_label }}</span>
        </div>
        <div class="overflow-x-auto rounded-sm border border-paper-300 bg-paper-50">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-paper-300 bg-paper-200/60">
                    <tr><th class="px-4 py-3">Barang</th><th class="px-4 py-3">Diminta</th><th class="px-4 py-3">Stok tersedia</th><th class="px-4 py-3">Minimum</th><th class="px-4 py-3">Maksimum</th></tr>
                </thead>
                <tbody>
                    @foreach ($item->detail as $detail)
                        @php($stok = $stokByBarang[$detail->id_barang] ?? [])
                        <tr class="border-b border-paper-200 last:border-0">
                            <td class="px-4 py-3">{{ $detail->barang?->nama_barang ?? '—' }}</td>
                            <td class="px-4 py-3">{{ number_format((float) $detail->jumlah_diminta, 2, ',', '.') }}</td>
                            <td class="px-4 py-3">{{ number_format((float) ($stok['tersedia'] ?? 0), 2, ',', '.') }}</td>
                            <td class="px-4 py-3">{{ $stok['minimum'] === null ? '—' : number_format((float) $stok['minimum'], 2, ',', '.') }}</td>
                            <td class="px-4 py-3">{{ $stok['maksimum'] === null ? '—' : number_format((float) $stok['maksimum'], 2, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($item->catatan)
            <div class="rounded-sm border border-paper-300 bg-paper-50 p-4 text-sm text-ink-700"><span class="font-semibold">Catatan:</span> {{ $item->catatan }}</div>
        @endif
        @if ($item->status === 'diajukan')
            <div class="flex flex-wrap items-start justify-between gap-4">
                <a href="{{ route('gudang.permintaan-pengadaan.index') }}" class="rounded-sm border border-paper-300 px-4 py-2 text-sm text-ink-700">Kembali ke antrean</a>
                <div class="flex flex-wrap items-start gap-3">
                    <form method="POST" action="{{ route('gudang.permintaan-pengadaan.tolak', $item->id_permintaan) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <label class="grid gap-1 text-xs text-ink-600">Alasan penolakan (opsional)
                            <input name="catatan" maxlength="1000" class="rounded-sm border border-paper-300 px-3 py-2 text-sm" value="{{ old('catatan') }}">
                        </label>
                        <button class="rounded-sm border border-merah-300 bg-white px-4 py-2 text-sm font-semibold text-merah-700">Tolak PR</button>
                    </form>
                    <form method="POST" action="{{ route('gudang.permintaan-pengadaan.setujui', $item->id_permintaan) }}">
                        @csrf
                        <button class="rounded-sm bg-sawah-700 px-4 py-2 text-sm font-semibold text-white">Setujui PR</button>
                    </form>
                </div>
            </div>
        @else
            <a href="{{ route('gudang.permintaan-pengadaan.index') }}" class="inline-block rounded-sm border border-paper-300 px-4 py-2 text-sm text-ink-700">Kembali ke antrean</a>
        @endif
    </div>
</x-layouts.app>
