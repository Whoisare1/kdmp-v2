<x-layouts.app :title="$title" eyebrow="Konsinyasi">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-ink-900">Rekonsiliasi Konsinyasi</h1>
            <p class="mt-1 text-sm text-ink-600">Pemeriksaan kecocokan stok titipan, kartu mutasi, setoran antar desa, dan selisih buku pembantu.</p>
        </div>
        <a href="{{ route('konsinyasi.setoran.index') }}" class="rounded-sm border border-paper-300 px-4 py-2 text-sm font-medium text-ink-700 hover:border-merah-400">
            Lihat Setoran Konsinyasi
        </a>
    </div>

    <div class="mb-5 grid gap-3 sm:grid-cols-3">
        <div class="border-l-4 {{ $ringkasan['stok_selisih'] === 0 ? 'border-sawah-500' : 'border-merah-500' }} bg-paper-50 px-4 py-3">
            <p class="text-xs font-medium uppercase text-ink-600">Kecocokan Stok & Kartu Mutasi</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">
                {{ $ringkasan['total_stok'] - $ringkasan['stok_selisih'] }} / {{ $ringkasan['total_stok'] }} cocok
            </p>
            <p class="mt-0.5 text-xs {{ $ringkasan['stok_selisih'] === 0 ? 'text-sawah-600' : 'text-merah-600' }}">
                {{ $ringkasan['stok_selisih'] === 0 ? 'Tidak ada selisih kuantitas' : $ringkasan['stok_selisih'].' baris berselisih' }}
            </p>
        </div>

        <div class="border-l-4 {{ $ringkasan['mitra_belum_cocok'] === 0 ? 'border-sawah-500' : 'border-padi-500' }} bg-paper-50 px-4 py-3">
            <p class="text-xs font-medium uppercase text-ink-600">Penjualan Titipan vs Setoran</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">{{ $ringkasan['total_mitra'] }} pasangan desa</p>
            <p class="mt-0.5 text-xs {{ $ringkasan['mitra_belum_cocok'] === 0 ? 'text-sawah-600' : 'text-padi-700' }}">
                {{ $ringkasan['mitra_belum_cocok'] === 0 ? 'Semua nilai terjual sudah tercatat disetor' : $ringkasan['mitra_belum_cocok'].' mitra memiliki selisih setoran' }}
            </p>
        </div>

        <div class="border-l-4 {{ $ringkasan['selisih_keuangan'] === 0 ? 'border-sawah-500' : 'border-merah-500' }} bg-paper-50 px-4 py-3">
            <p class="text-xs font-medium uppercase text-ink-600">Validasi #8 (Buku Pembantu Keuangan)</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">
                {{ $ringkasan['selisih_keuangan'] === 0 ? 'Nol selisih' : $ringkasan['selisih_keuangan'].' kiriman berselisih' }}
            </p>
            <p class="mt-0.5 text-xs text-ink-600">Sumber: view <code class="font-mono">v_rekonsiliasi_konsinyasi</code></p>
        </div>
    </div>

    <div class="mb-5 rounded-sm border border-paper-300 bg-paper-50 p-4">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <label class="min-w-56 flex-1 text-sm">
                <span class="mb-1 block text-xs font-medium text-ink-700">Cari kode kiriman, barang, atau desa</span>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="w-full rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm">
            </label>
            <label class="text-sm">
                <span class="mb-1 block text-xs font-medium text-ink-700">Peran entitas aktif</span>
                <select name="peran" class="rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm">
                    <option value="semua" @selected($filters['peran'] === 'semua')>Semua peran</option>
                    <option value="pemilik" @selected($filters['peran'] === 'pemilik')>Sebagai pemilik barang</option>
                    <option value="penerima" @selected($filters['peran'] === 'penerima')>Sebagai penerima titipan</option>
                </select>
            </label>
            <label class="text-sm">
                <span class="mb-1 block text-xs font-medium text-ink-700">Tampilan data</span>
                <select name="hanya_selisih" class="rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm">
                    <option value="0" @selected($filters['hanya_selisih'] === '0')>Semua baris</option>
                    <option value="1" @selected($filters['hanya_selisih'] === '1')>Hanya yang berselisih</option>
                </select>
            </label>
            <button class="rounded-sm border border-paper-300 px-4 py-2 text-sm font-medium text-ink-700 hover:border-merah-400">Tampilkan</button>
        </form>
    </div>

    <section class="mb-6 overflow-hidden rounded-sm border border-paper-300 bg-paper-50">
        <div class="border-b border-paper-300 px-4 py-3">
            <h2 class="font-display text-base font-semibold text-ink-900">1. Rekonsiliasi Nilai Terjual vs Setoran Antar Desa</h2>
            <p class="mt-0.5 text-xs text-ink-600">Membandingkan hak desa pemilik atas barang terjual (<code class="font-mono">qty_terjual &times; harga_titip_satuan</code>) dengan catatan di <code class="font-mono">setoran_konsinyasi</code>.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[1000px] w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-paper-300 bg-paper-200/60 font-mono text-[11px] uppercase tracking-wide text-ink-600/70">
                        <th class="px-4 py-3 font-medium">Desa Pemilik</th>
                        <th class="px-4 py-3 font-medium">Desa Penerima</th>
                        <th class="px-4 py-3 text-right font-medium">Nilai Terjual</th>
                        <th class="px-4 py-3 text-right font-medium">Setoran Diposting</th>
                        <th class="px-4 py-3 text-right font-medium">Setoran Draft</th>
                        <th class="px-4 py-3 text-right font-medium">Selisih (vs Total)</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($setoranRekonsiliasi as $row)
                        <tr class="border-b border-paper-200 last:border-0 hover:bg-paper-100/70">
                            <td class="px-4 py-3 font-medium text-ink-900">{{ $row['nama_pemilik'] }}</td>
                            <td class="px-4 py-3 text-ink-800">{{ $row['nama_penerima'] }}</td>
                            <td class="px-4 py-3 text-right">Rp {{ number_format($row['nilai_terjual'], 2, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right text-sawah-700">Rp {{ number_format($row['setoran_diposting'], 2, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right text-padi-700">Rp {{ number_format($row['setoran_draft'], 2, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-semibold {{ $row['cocok_total'] ? 'text-sawah-600' : 'text-merah-600' }}">
                                Rp {{ number_format($row['selisih_total'], 2, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($row['id_entitas_penerima'] === $entitasId && $row['selisih_total'] > 0)
                                    <a href="{{ route('konsinyasi.setoran.create', ['penerima' => $row['id_entitas_pemilik']]) }}" class="text-xs font-medium text-merah-600 hover:underline">
                                        + Catat Setoran
                                    </a>
                                @elseif ($row['cocok_total'] && $row['cocok_posting'])
                                    <span class="rounded-full bg-sawah-100 px-2 py-0.5 text-xs font-medium text-sawah-700">Cocok</span>
                                @elseif ($row['cocok_total'])
                                    <span class="rounded-full bg-padi-100 px-2 py-0.5 text-xs font-medium text-padi-700">Menunggu posting</span>
                                @else
                                    <span class="text-xs text-ink-500">Ada selisih</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-sm text-ink-600">Tidak ada data pasangan konsinyasi antar desa untuk filter ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="mb-6 overflow-hidden rounded-sm border border-paper-300 bg-paper-50">
        <div class="border-b border-paper-300 px-4 py-3">
            <h2 class="font-display text-base font-semibold text-ink-900">2. Rekonsiliasi Kuantitas Stok &amp; Kartu Konsinyasi</h2>
            <p class="mt-0.5 text-xs text-ink-600">Memeriksa kesesuaian rumus <code class="font-mono">qty_titip = terjual + retur + susut + sisa</code> dan mutasi <code class="font-mono">kartu_konsinyasi</code>.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[1050px] w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-paper-300 bg-paper-200/60 font-mono text-[11px] uppercase tracking-wide text-ink-600/70">
                        <th class="px-4 py-3 font-medium">Kiriman / Barang</th>
                        <th class="px-4 py-3 font-medium">Pemilik &rarr; Penerima</th>
                        <th class="px-4 py-3 text-right font-medium">Titip</th>
                        <th class="px-4 py-3 text-right font-medium">Terjual</th>
                        <th class="px-4 py-3 text-right font-medium">Retur</th>
                        <th class="px-4 py-3 text-right font-medium">Susut</th>
                        <th class="px-4 py-3 text-right font-medium">Sisa</th>
                        <th class="px-4 py-3 text-right font-medium">Saldo Kartu</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($stokRekonsiliasi as $row)
                        <tr class="border-b border-paper-200 last:border-0 hover:bg-paper-100/70">
                            <td class="px-4 py-3">
                                <p class="font-medium text-ink-900">
                                    @if ($row['id_entitas_penerima'] === $entitasId)
                                        <a href="{{ route('konsinyasi.stok.show', $row['id_stok_konsinyasi']) }}" class="hover:text-merah-600 hover:underline">{{ $row['nama_barang'] }}</a>
                                    @else
                                        {{ $row['nama_barang'] }}
                                    @endif
                                </p>
                                <p class="mt-1 text-xs text-ink-600">{{ $row['kode_kiriman'] }} @if ($row['satuan'])({{ $row['satuan'] }})@endif</p>
                            </td>
                            <td class="px-4 py-3 text-xs text-ink-700">
                                {{ $row['pemilik'] }} &rarr; {{ $row['penerima'] }}
                            </td>
                            <td class="px-4 py-3 text-right">{{ number_format($row['qty_titip'], 4, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format($row['qty_terjual'], 4, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format($row['qty_retur'], 4, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format($row['qty_susut'], 4, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-semibold">{{ number_format($row['qty_sisa'], 4, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right">{{ $row['ada_kartu'] ? number_format($row['kartu_saldo'], 4, ',', '.') : '-' }}</td>
                            <td class="px-4 py-3">
                                @if ($row['cocok'])
                                    <span class="rounded-full bg-sawah-100 px-2 py-1 text-xs font-medium text-sawah-700">Cocok</span>
                                @else
                                    <span class="rounded-full bg-merah-100 px-2 py-1 text-xs font-medium text-merah-700">Selisih</span>
                                    @foreach ($row['catatan'] as $catatan)
                                        <p class="mt-1 text-xs text-merah-600">{{ $catatan }}</p>
                                    @endforeach
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-8 text-center text-sm text-ink-600">Tidak ada baris stok konsinyasi untuk filter ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="overflow-hidden rounded-sm border border-paper-300 bg-paper-50">
        <div class="border-b border-paper-300 px-4 py-3">
            <h2 class="font-display text-base font-semibold text-ink-900">3. Selisih Buku Pembantu Piutang &amp; Hutang (<code class="font-mono text-sm">v_rekonsiliasi_konsinyasi</code>)</h2>
            <p class="mt-0.5 text-xs text-ink-600">
                Validasi #8 Tutup Bulan: menampilkan kiriman konsinyasi jika saldo Piutang Konsinyasi di pemilik tidak sama dengan Hutang Konsinyasi di penerima pada modul Keuangan. Idealnya daftar ini selalu kosong.
            </p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[850px] w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-paper-300 bg-paper-200/60 font-mono text-[11px] uppercase tracking-wide text-ink-600/70">
                        <th class="px-4 py-3 font-medium">Kode Kiriman</th>
                        <th class="px-4 py-3 font-medium">Desa Pemilik</th>
                        <th class="px-4 py-3 font-medium">Desa Penerima</th>
                        <th class="px-4 py-3 text-right font-medium">Sisa Piutang Pemilik</th>
                        <th class="px-4 py-3 text-right font-medium">Sisa Hutang Penerima</th>
                        <th class="px-4 py-3 text-right font-medium">Selisih</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($selisih as $row)
                        <tr class="border-b border-paper-200 last:border-0">
                            <td class="px-4 py-3 font-medium text-ink-900">{{ $row['kode_kiriman'] }}</td>
                            <td class="px-4 py-3">{{ $row['nama_pemilik'] }}</td>
                            <td class="px-4 py-3">{{ $row['nama_penerima'] }}</td>
                            <td class="px-4 py-3 text-right">Rp {{ number_format($row['sisa_piutang_pemilik'], 2, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right">Rp {{ number_format($row['sisa_hutang_penerima'], 2, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-merah-600">Rp {{ number_format($row['selisih'], 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-sawah-600">
                                Kosong — tidak ada selisih piutang/hutang konsinyasi pada buku pembantu Keuangan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
