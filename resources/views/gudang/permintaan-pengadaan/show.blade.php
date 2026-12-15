<x-layouts.app title="Tinjau Permintaan Pengadaan" eyebrow="Manajemen Gudang">
    <div class="mx-auto max-w-5xl space-y-5">
        @if (session('status'))
            <div class="rounded-sm border border-sawah-500/40 bg-sawah-100 px-4 py-3 text-sm text-ink-900">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-sm border border-merah-300 bg-merah-50 px-4 py-3 text-sm text-merah-800">{{ $errors->first() }}</div>
        @endif

        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="font-mono text-[11px] uppercase tracking-wide text-ink-600/60">Detail PR</p>
                <h1 class="mt-1 font-display text-2xl font-semibold text-ink-900">{{ $item->kode_permintaan }}</h1>
                <p class="mt-1 text-sm text-ink-600">Gudang tujuan: {{ $item->gudang?->nama_gudang ?? '—' }} · Diajukan {{ $item->tgl_pengajuan?->format('d M Y') }}</p>
            </div>
            <span class="rounded-full border px-3 py-1 text-xs {{ $item->status_badge_class }}">{{ $item->status_label }}</span>
        </div>

        <div class="overflow-x-auto rounded-sm border border-paper-300 bg-paper-50">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-paper-300 bg-paper-100 text-xs text-ink-600">
                    <tr>
                        <th class="px-4 py-3">Barang</th>
                        <th class="px-4 py-3 text-right">Diminta</th>
                        <th class="px-4 py-3 text-right">Stok tersedia</th>
                        <th class="px-4 py-3 text-right">Minimum</th>
                        <th class="px-4 py-3 text-right">Maksimum</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($item->detail as $detail)
                        @php($stok = $stokPerDetail[$detail->id_detail] ?? [])
                        <tr class="border-b border-paper-200 last:border-0">
                            <td class="px-4 py-3 font-medium text-ink-900">{{ $detail->barang?->nama_barang ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format((float) $detail->jumlah_diminta, 4, ',', '.') }} {{ $detail->barang?->satuanDasar?->kode_satuan ?? '' }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format((float) ($stok['qty_tersedia'] ?? 0), 4, ',', '.') }} {{ $detail->barang?->satuanDasar?->kode_satuan ?? '' }}</td>
                            <td class="px-4 py-3 text-right">{{ isset($stok['stok_minimum']) ? number_format((float) $stok['stok_minimum'], 4, ',', '.') : '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ isset($stok['stok_maksimum']) ? number_format((float) $stok['stok_maksimum'], 4, ',', '.') : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($item->catatan)
            <div class="rounded-sm border border-paper-300 bg-paper-50 p-4">
                <h2 class="text-sm font-semibold text-ink-900">Catatan PR</h2>
                <p class="mt-1 whitespace-pre-line text-sm text-ink-700">{{ $item->catatan }}</p>
            </div>
        @endif

        @if ($item->status === 'diajukan')
            <div class="rounded-sm border border-amber-300 bg-amber-50 p-4">
                <p class="text-sm text-amber-900">Periksa stok tersedia dan jumlah yang diminta. Persetujuan Gudang hanya meneruskan PR ke Pembelian; tidak membuat transaksi atau mengubah stok.</p>
                <form method="POST" action="{{ route('gudang.permintaan-pengadaan.update-status', $item->id_permintaan) }}" class="mt-4 space-y-3">
                    @csrf
                    @method('PATCH')
                    <label class="block text-sm font-medium text-ink-700" for="catatan">Catatan penolakan (opsional)</label>
                    <textarea id="catatan" name="catatan" rows="2" class="w-full rounded-sm border border-paper-300 bg-white px-3 py-2 text-sm" placeholder="Isi jika PR perlu ditolak atau diperbaiki"></textarea>
                    <div class="flex flex-wrap justify-end gap-3">
                        <button type="submit" name="status" value="ditolak" class="rounded-sm border border-merah-300 bg-white px-4 py-2 text-sm font-medium text-merah-700 hover:bg-merah-50">Tolak PR</button>
                        <button type="submit" name="status" value="disetujui" class="rounded-sm bg-sawah-600 px-4 py-2 text-sm font-medium text-white hover:bg-sawah-700">Setujui PR</button>
                    </div>
                </form>
            </div>
        @elseif ($item->status === 'disetujui')
            <div class="rounded-sm border border-sawah-200 bg-sawah-50 p-4 text-sm text-sawah-900">PR disetujui dan tersedia untuk dipilih petugas Pembelian. Transaksi tetap dilakukan terpisah di modul Pembelian.</div>
        @elseif ($item->status === 'ditolak')
            <div class="rounded-sm border border-merah-200 bg-merah-50 p-4 text-sm text-merah-800">PR ditolak. Perencanaan dapat meninjau catatan dan mengajukan ulang setelah memperbaiki draft.</div>
        @endif

        <a href="{{ route('gudang.permintaan-pengadaan.index') }}" class="inline-block rounded-sm border border-paper-300 bg-paper-50 px-4 py-2 text-sm font-medium text-ink-700 hover:bg-paper-100">Kembali ke daftar PR</a>
    </div>
</x-layouts.app>
