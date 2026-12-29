<x-layouts.app :title="$title" eyebrow="Konsinyasi">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-ink-900">Setoran Hasil Konsinyasi</h1>
            <p class="mt-1 text-sm text-ink-600">Catatan penyetoran hasil penjualan titipan antar desa yang melibatkan entitas aktif.</p>
        </div>
        <a href="{{ route('konsinyasi.setoran.create') }}" class="rounded-sm bg-merah-500 px-4 py-2 text-sm font-medium text-paper-50 hover:bg-merah-600">
            + Catat Setoran
        </a>
    </div>

    @if (session('success'))
        <div class="mb-5 rounded-sm border border-sawah-500/40 bg-sawah-50 px-4 py-3 text-sm text-sawah-700">{{ session('success') }}</div>
    @endif
    @if (session('warning'))
        <div class="mb-5 rounded-sm border border-padi-500/40 bg-padi-50 px-4 py-3 text-sm text-padi-700">{{ session('warning') }}</div>
    @endif

    <div class="mb-5 grid gap-3 sm:grid-cols-3">
        <div class="border-l-4 border-merah-500 bg-paper-50 px-4 py-3">
            <p class="text-xs font-medium uppercase text-ink-600">Total Disetor (Sebagai Penerima Barang)</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">Rp {{ number_format($ringkasan['total_disetor'], 2, ',', '.') }}</p>
        </div>
        <div class="border-l-4 border-sawah-500 bg-paper-50 px-4 py-3">
            <p class="text-xs font-medium uppercase text-ink-600">Total Diterima (Sebagai Pemilik Barang)</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">Rp {{ number_format($ringkasan['total_diterima'], 2, ',', '.') }}</p>
        </div>
        <div class="border-l-4 border-padi-500 bg-paper-50 px-4 py-3">
            <p class="text-xs font-medium uppercase text-ink-600">Menunggu Posting Keuangan</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">{{ $ringkasan['belum_posting'] }} setoran</p>
        </div>
    </div>

    <div class="mb-5 rounded-sm border border-paper-300 bg-paper-50 p-4">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <label class="min-w-52 flex-1 text-sm">
                <span class="mb-1 block text-xs font-medium text-ink-700">Cari kode, desa, atau catatan</span>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Contoh: SET-" class="w-full rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm">
            </label>
            <label class="text-sm">
                <span class="mb-1 block text-xs font-medium text-ink-700">Bulan</span>
                <select name="bulan" class="rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm">
                    <option value="">Semua bulan</option>
                    @foreach ([1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'] as $angkaBulan => $namaBulan)
                        <option value="{{ $angkaBulan }}" @selected((string) ($filters['bulan'] ?? '') === (string) $angkaBulan)>{{ $namaBulan }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">
                <span class="mb-1 block text-xs font-medium text-ink-700">Tahun</span>
                <input type="number" name="tahun" min="2000" max="2100" value="{{ $filters['tahun'] ?? '' }}" placeholder="Semua tahun" class="w-32 rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm">
            </label>
            <label class="text-sm">
                <span class="mb-1 block text-xs font-medium text-ink-700">Status Posting</span>
                <select name="status" class="rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm">
                    <option value="">Semua status</option>
                    <option value="F" @selected(($filters['status'] ?? '') === 'F')>Belum diposting</option>
                    <option value="T" @selected(($filters['status'] ?? '') === 'T')>Diposting</option>
                </select>
            </label>
            <button class="rounded-sm border border-paper-300 px-4 py-2 text-sm font-medium text-ink-700 hover:border-merah-400">Tampilkan</button>
        </form>
    </div>

    <div class="overflow-hidden rounded-sm border border-paper-300 bg-paper-50">
        <div class="overflow-x-auto">
            <table class="min-w-[950px] w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-paper-300 bg-paper-200/60 font-mono text-[11px] uppercase tracking-wide text-ink-600/70">
                        <th class="px-4 py-3 font-medium">Kode / Tanggal</th>
                        <th class="px-4 py-3 font-medium">Penyetor</th>
                        <th class="px-4 py-3 font-medium">Penerima Dana</th>
                        <th class="px-4 py-3 text-right font-medium">Nilai</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr class="border-b border-paper-200 last:border-0 hover:bg-paper-100/70">
                            <td class="px-4 py-3">
                                <p class="font-medium text-ink-900">{{ $item->kode_setoran }}</p>
                                <p class="mt-1 text-xs text-ink-600">{{ $item->tanggal?->format('d M Y') ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="text-ink-900">{{ $item->koperasiPenyetor?->nama_entitas ?? '-' }}</p>
                                <p class="mt-1 text-xs text-ink-600">{{ $item->kasBankPenyetor?->nama ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="text-ink-900">{{ $item->koperasiPenerimaDana?->nama_entitas ?? '-' }}</p>
                                <p class="mt-1 text-xs text-ink-600">{{ $item->kasBankPenerima?->nama ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-ink-900">Rp {{ number_format((float) $item->total_nilai, 2, ',', '.') }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2 py-1 text-xs font-medium {{ $item->status_posting === 'T' ? 'bg-sawah-100 text-sawah-700' : 'bg-padi-100 text-padi-700' }}">
                                    {{ $item->status_posting === 'T' ? 'Diposting' : 'Belum diposting' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-3">
                                    <a href="{{ route('konsinyasi.setoran.show', $item->id_setoran) }}" class="text-xs font-medium text-merah-600 hover:text-merah-700">Detail</a>
                                    @if ((int) $item->id_entitas_penyetor === $entitasId && $item->status_posting !== 'T')
                                        <a href="{{ route('konsinyasi.setoran.edit', $item->id_setoran) }}" class="text-xs font-medium text-ink-700 hover:text-merah-600">Ubah</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-ink-600">Belum ada setoran konsinyasi pada filter ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4">{{ $items->links() }}</div>
</x-layouts.app>
