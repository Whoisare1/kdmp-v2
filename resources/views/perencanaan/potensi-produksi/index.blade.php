<x-layouts.app title="Data Komoditi & Kategori Panen" eyebrow="Kalkulasi — Data Dasar">
    {{-- Navigasi kalkulasi --}}
    <x-perencanaan.nav-m2 active="parameter" subActive="potensi" />

    {{-- Flash Notifications --}}
    @if (session('status'))
        <div class="mb-5 flex items-center justify-between rounded-sm border border-sawah-500/40 bg-sawah-100 px-4 py-3 text-sm text-ink-900">
            <div class="flex items-center gap-2">
                <span class="font-bold text-sawah-600">✓ Berhasil:</span>
                <span>{{ session('status') }}</span>
            </div>
            <span class="font-mono text-xs text-ink-600/70">{{ now()->format('H:i') }}</span>
        </div>
    @endif

    @if (session('error'))
        <div class="mb-5 flex items-center justify-between rounded-sm border border-merah-400 bg-merah-50 px-4 py-3 text-sm text-merah-700">
            <div class="flex items-center gap-2">
                <span class="font-bold text-merah-600">⚠ Gagal:</span>
                <span>{{ session('error') }}</span>
            </div>
        </div>
    @endif

    @php
        $namaBulanList = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
    @endphp

    {{-- Filter & Action Bar --}}
    <div class="mb-4 flex flex-wrap items-center gap-2 rounded-sm border border-paper-300 bg-paper-50 p-3 shadow-2xs">
        <form method="GET" action="{{ route('perencanaan.potensi-produksi.index') }}" class="flex flex-wrap items-center gap-2">
            <label for="id_wilayah" class="font-mono text-xs text-ink-600/80">Desa:</label>
            <select name="id_wilayah" id="id_wilayah" class="rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs font-medium text-ink-800 focus:border-merah-400 focus:outline-none">
                @foreach ($daftarWilayah as $pilihanWilayah)
                    <option value="{{ $pilihanWilayah->id }}" {{ $idWilayah == $pilihanWilayah->id ? 'selected' : '' }}>
                        {{ $pilihanWilayah->nama }}{{ $pilihanWilayah->id == $idWilayahAsal ? ' (Desa Saya)' : '' }}
                    </option>
                @endforeach
            </select>

            <select name="tahun" class="rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs font-medium text-ink-800 focus:border-merah-400 focus:outline-none">
                @foreach ($daftarTahun as $t)
                    <option value="{{ $t }}" {{ $tahun == $t ? 'selected' : '' }}>Tahun {{ $t }}</option>
                @endforeach
            </select>

            <select name="bulan" class="rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs font-medium text-ink-800 focus:border-merah-400 focus:outline-none">
                <option value="">Semua Bulan Panen</option>
                @foreach ($namaBulanList as $num => $nama)
                    <option value="{{ $num }}" {{ $bulan == $num ? 'selected' : '' }}>{{ $nama }}</option>
                @endforeach
            </select>

            <select name="kategori" class="rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs font-medium text-ink-800 focus:border-merah-400 focus:outline-none">
                <option value="">Semua Kategori Panen</option>
                @foreach ($daftarKategori as $kodeKategori => $namaKategori)
                    <option value="{{ $kodeKategori }}" {{ $kategori === $kodeKategori ? 'selected' : '' }}>{{ $namaKategori }}</option>
                @endforeach
            </select>

            <select name="id_komoditas" class="rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs font-medium text-ink-800 focus:border-merah-400 focus:outline-none">
                <option value="">Semua Komoditas</option>
                @foreach ($daftarKomoditas as $k)
                    <option value="{{ $k->id }}" {{ $idKomoditas == $k->id ? 'selected' : '' }}>{{ $k->nama }}</option>
                @endforeach
            </select>

            <input
                type="text"
                name="q"
                value="{{ $search }}"
                placeholder="Cari komoditas..."
                class="w-44 rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs placeholder:text-ink-600/40 focus:border-merah-400 focus:outline-none"
            >

            <button type="submit" class="rounded-sm border border-paper-300 bg-paper-200/80 px-3 py-2 text-xs font-medium text-ink-800 hover:border-merah-400 hover:text-merah-600">
                Filter
            </button>

            @if ($bulan || $kategori || $idKomoditas || $search)
                <a href="{{ route('perencanaan.potensi-produksi.index', ['id_wilayah' => $idWilayah, 'tahun' => $tahun]) }}" class="text-xs text-ink-600 hover:text-merah-600 hover:underline">
                    Reset
                </a>
            @endif
        </form>

        <div class="ml-auto flex items-center gap-2">
            <a href="{{ route('survei.sesi.index') }}"
               class="inline-flex items-center gap-1.5 rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs font-medium text-ink-700 hover:border-merah-400">
                <span>🌾</span>
                <span>Survei Panen</span>
            </a>

            @unless ($isKomparasi)
                <button type="button"
                        onclick="openTambahModal()"
                        class="inline-flex items-center gap-1.5 rounded-sm bg-merah-500 px-4 py-2 text-xs font-semibold text-paper-50 shadow-xs hover:bg-merah-600">
                    <span>+</span>
                    <span>Catat Potensi Panen</span>
                </button>
            @endunless
        </div>
    </div>

    @if ($isKomparasi)
        <div class="mb-5 rounded-sm border border-blue-300 bg-blue-50 px-4 py-3 text-sm text-blue-900">
            Data {{ $wilayah?->nama }} ditampilkan untuk perbandingan dan hanya dapat dilihat. Perubahan data hanya dapat dilakukan pada desa sendiri.
        </div>
    @endif

    {{-- Ringkasan KPI Potensi Produksi --}}
    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-sm border border-paper-300 bg-paper-50 p-4 shadow-2xs">
            <div class="flex items-center justify-between">
                <p class="font-mono text-[11px] uppercase tracking-wider text-ink-600/70">Catatan Panen</p>
                <span class="rounded bg-paper-200 px-1.5 py-0.5 font-mono text-[10px] text-ink-700">Survei/Kalkulasi</span>
            </div>
            <p class="mt-2 font-display text-3xl font-semibold text-ink-950">{{ $totalCatatan }}</p>
            <p class="mt-1 text-xs text-ink-600">
                Periode: {{ $bulan ? $namaBulanList[$bulan] . ' ' : '' }}{{ $tahun }}
            </p>
        </div>

        <div class="rounded-sm border border-paper-300 bg-paper-50 p-4 shadow-2xs">
            <div class="flex items-center justify-between">
                <p class="font-mono text-[11px] uppercase tracking-wider text-sawah-600">Komoditas Panen</p>
                <span class="flex h-5 w-5 items-center justify-center rounded-full bg-sawah-500 text-xs text-paper-50 font-bold">🌾</span>
            </div>
            <p class="mt-2 font-display text-3xl font-semibold text-sawah-600">{{ $jumlahKomoditas }}</p>
            <p class="mt-1 text-xs text-ink-600">
                Komoditas lokal menghasilkan panen
            </p>
        </div>

        <div class="rounded-sm border border-paper-300 bg-paper-50 p-4 shadow-2xs">
            <div class="flex items-center justify-between">
                <p class="font-mono text-[11px] uppercase tracking-wider text-padi-600">Total Volume Produksi</p>
                <span class="rounded bg-padi-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-padi-600">Panen</span>
            </div>
            <p class="mt-2 font-display text-2xl font-semibold text-ink-950">
                {{ number_format($totalVolume, 2, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-ink-600">
                Akumulasi seluruh komoditas
            </p>
        </div>

        <div class="rounded-sm border border-paper-300 bg-paper-50 p-4 shadow-2xs">
            <div class="flex items-center justify-between">
                <p class="font-mono text-[11px] uppercase tracking-wider text-ink-600/70">Peran Dalam Kalkulasi</p>
                <span class="rounded bg-merah-500/10 px-1.5 py-0.5 font-mono text-[10px] text-merah-600 font-semibold">Neraca</span>
            </div>
            <p class="mt-2 font-display text-base font-semibold text-ink-900">Total Ketersediaan</p>
            <p class="mt-1 text-xs text-ink-600">
                Menjadi pengurang kebutuhan konsumsi di neraca
            </p>
        </div>
    </div>

    @php
        $itemsByKategori = collect($items->items())
            ->groupBy(fn ($item) => $item->komoditas?->kategori ?: 'lainnya')
            ->sortKeys();
    @endphp

    <section class="overflow-hidden rounded-sm border border-paper-300 bg-paper-50 shadow-2xs">
        <div class="border-b border-paper-200 px-4 py-3">
            <h2 class="font-display text-base font-semibold text-ink-900">Potensi Panen per Kategori</h2>
            <p class="text-xs text-ink-600">Pilih kategori lalu buka komoditas untuk melihat catatan panen per bulan.</p>
        </div>

        <div class="divide-y divide-paper-200">
            @forelse ($itemsByKategori as $kategoriKomoditas => $komoditasKategori)
                <details>
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 hover:bg-paper-100">
                        <span class="font-semibold capitalize text-ink-900">{{ str_replace('_', ' ', $kategoriKomoditas) }}</span>
                        <span class="text-xs text-ink-600">{{ $komoditasKategori->groupBy('id_komoditas')->count() }} komoditas · {{ $komoditasKategori->count() }} catatan <span aria-hidden="true">⌄</span></span>
                    </summary>

                    <div class="space-y-2 border-t border-paper-200 bg-paper-100/40 p-3">
                        @foreach ($komoditasKategori->groupBy('id_komoditas') as $catatanKomoditas)
                            @php
                                $komoditas = $catatanKomoditas->first()->komoditas;
                                $totalProduksiKomoditas = $catatanKomoditas->sum('jumlah_produksi');
                                $satuanBakuKomoditas = $komoditas?->satuan_standar;
                                $satuanKomoditas = $satuanBakuKomoditas ?: $catatanKomoditas->first()->satuan;
                                $satuanTidakKonsisten = $catatanKomoditas->contains(
                                    fn ($catatan) => strtoupper(trim($catatan->satuan)) !== strtoupper(trim((string) $satuanKomoditas))
                                );
                            @endphp
                            <details class="rounded-sm border border-paper-200 bg-paper-50">
                                <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-3 py-2">
                                    <span class="font-medium text-ink-900">{{ $komoditas?->nama ?? 'Komoditas' }}</span>
                                    <span class="text-xs text-ink-600">
                                        {{ $catatanKomoditas->count() }} catatan ·
                                        @if ($satuanTidakKonsisten)
                                            Total tidak ditampilkan: satuan catatan belum konsisten
                                        @else
                                            Total {{ number_format((float) $totalProduksiKomoditas, 2, ',', '.') }} {{ $satuanKomoditas }}
                                        @endif
                                        · Satuan baku: {{ $satuanBakuKomoditas ?: 'belum ditetapkan' }} <span aria-hidden="true">⌄</span>
                                    </span>
                                </summary>

                                <div class="overflow-x-auto border-t border-paper-200">
                                    <table class="w-full text-left text-xs">
                                        <thead class="bg-paper-100 text-[10px] uppercase tracking-wide text-ink-600">
                                            <tr>
                                                <th class="px-3 py-2">Bulan Panen</th>
                                                <th class="px-3 py-2 text-right">Volume</th>
                                                <th class="px-3 py-2">Sumber Data</th>
                                                <th class="px-3 py-2 text-right">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-paper-200">
                                            @foreach ($catatanKomoditas as $item)
                                                <tr>
                                                    <td class="px-3 py-2">{{ $namaBulanList[$item->bulan] ?? "Bulan {$item->bulan}" }} {{ $item->tahun }}</td>
                                                    <td class="px-3 py-2 text-right font-mono font-semibold text-sawah-700">{{ number_format((float) $item->jumlah_produksi, 2, ',', '.') }} {{ $item->satuan }}</td>
                                                    <td class="px-3 py-2">
                                                        @if ($item->sesiSurvei)
                                                            <a href="{{ route('survei.sesi.show', $item->id_sesi_survei) }}" class="text-merah-600 hover:underline">Survei Sesi #{{ $item->id_sesi_survei }}</a>
                                                        @else
                                                            <span class="text-ink-600">Input mandiri</span>
                                                        @endif
                                                    </td>
                                                    <td class="px-3 py-2 text-right">
                                                        @if ($isKomparasi)
                                                            <span class="text-ink-600">Lihat saja</span>
                                                        @else
                                                            <div class="inline-flex items-center gap-1">
                                                                <button type="button"
                                                                        onclick="openEditModal({{ $item->id }}, '{{ addslashes($item->komoditas?->nama ?? '') }}', '{{ $item->komoditas?->kategori ?? 'pertanian' }}', {{ $item->bulan }}, {{ (float) $item->jumlah_produksi }}, '{{ $item->satuan }}', '{{ $item->komoditas?->satuan_standar ?? '' }}')"
                                                                        class="rounded-sm border border-paper-300 px-2 py-1 font-medium text-ink-700 hover:border-merah-400 hover:text-merah-600">
                                                                    Ubah
                                                                </button>
                                                                <form action="{{ route('perencanaan.potensi-produksi.destroy', $item->id) }}" method="POST"
                                                                      onsubmit="return confirm('Hapus catatan potensi produksi panen ini?')">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button type="submit" class="rounded-sm border border-paper-300 px-2 py-1 text-merah-600 hover:bg-merah-50" aria-label="Hapus catatan">✕</button>
                                                                </form>
                                                            </div>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        @endforeach
                    </div>
                </details>
            @empty
                <div class="px-5 py-8 text-center text-sm text-ink-600">
                    <p class="font-medium text-ink-800">Belum ada catatan potensi panen untuk filter ini.</p>
                    <p class="mt-1">Gunakan tombol “Catat Potensi Panen” atau sinkronkan hasil survei.</p>
                </div>
            @endforelse
        </div>
    </section>

    <div class="mt-4">
        {{ $items->links() }}
    </div>

    @unless ($isKomparasi)
    {{-- Modal Tambah Potensi Panen --}}
    <div id="modal-tambah" class="fixed inset-0 z-50 flex hidden items-center justify-center bg-ink-950/70 p-4 backdrop-blur-xs">
        <div class="w-full max-w-md rounded-sm border border-paper-300 bg-paper-50 p-6 shadow-2xl">
            <div class="flex items-center justify-between border-b border-paper-200 pb-3">
                <div>
                    <h3 class="font-display text-base font-semibold text-ink-900">Catat Potensi Produksi Panen</h3>
                    <p class="text-xs text-ink-600">Desa: <strong>{{ $wilayah?->nama }}</strong></p>
                </div>
                <button type="button" onclick="document.getElementById('modal-tambah').classList.add('hidden')" class="text-ink-600 hover:text-ink-950">
                    ✕
                </button>
            </div>

            <form action="{{ route('perencanaan.potensi-produksi.store') }}" method="POST" class="mt-4 space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-mono text-xs text-ink-700">Tahun:</label>
                        <input type="number" name="tahun" value="{{ $tahun }}" min="2020" max="2100" required
                               class="mt-1 w-full rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs font-medium focus:border-merah-400 focus:outline-none">
                    </div>

                    <div>
                        <label class="block font-mono text-xs text-ink-700">Bulan Panen:</label>
                        <select name="bulan" required class="mt-1 w-full rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs font-medium focus:border-merah-400 focus:outline-none">
                            @foreach ($namaBulanList as $num => $nama)
                                <option value="{{ $num }}" {{ ($bulan ?? 1) == $num ? 'selected' : '' }}>{{ $nama }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block font-mono text-xs text-ink-700">Komoditas:</label>
                    <select id="potensi-komoditas" name="id_komoditas" required onchange="updateSatuanKomoditas()" class="mt-1 w-full rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs font-medium focus:border-merah-400 focus:outline-none">
                        <option value="">-- Pilih Komoditas --</option>
                        @foreach ($daftarKomoditas as $k)
                            <option value="{{ $k->id }}" data-satuan="{{ $k->satuan_standar }}">{{ $k->nama }} ({{ $k->kategori }}){{ $k->satuan_standar ? ' — ' . $k->satuan_standar : ' — satuan baku belum ditetapkan' }}</option>
                        @endforeach
                    </select>
                    <button type="button" onclick="openKomoditasBaru()" class="mt-2 text-xs font-semibold text-merah-600 hover:underline">
                        + Komoditas Baru
                    </button>
                    <div id="komoditas-baru" class="mt-2 hidden rounded-sm border border-paper-200 bg-paper-100 p-3">
                        <div class="grid grid-cols-2 gap-2">
                            <input id="komoditas-baru-nama" type="text" maxlength="150" placeholder="Nama komoditas"
                                   class="rounded-sm border border-paper-300 bg-paper-50 px-2 py-2 text-xs">
                            <select id="komoditas-baru-kategori" class="rounded-sm border border-paper-300 bg-paper-50 px-2 py-2 text-xs">
                                <option value="pertanian">Pertanian</option>
                                <option value="perkebunan">Perkebunan</option>
                                <option value="peternakan">Peternakan</option>
                                <option value="perikanan">Perikanan</option>
                            </select>
                        </div>
                        <div class="mt-2">
                            <label for="komoditas-baru-satuan" class="block text-xs text-ink-700">Satuan baku komoditas:</label>
                            <select id="komoditas-baru-satuan" class="mt-1 w-full rounded-sm border border-paper-300 bg-paper-50 px-2 py-2 text-xs">
                                <option value="">-- Pilih satuan baku --</option>
                                @foreach ($daftarSatuan as $sat)
                                    <option value="{{ $sat }}">{{ $sat }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="button" onclick="simpanKomoditasBaru()" class="mt-2 rounded-sm bg-sawah-600 px-3 py-2 text-xs font-semibold text-paper-50">
                            Simpan &amp; Pilih Komoditas
                        </button>
                        <p id="komoditas-baru-error" class="mt-2 hidden text-xs text-merah-600"></p>
                    </div>
                </div>

                <div class="rounded-sm border border-paper-200 bg-paper-100/60 p-3">
                    <p id="potensi-satuan-keterangan" class="text-xs text-ink-700">Pilih komoditas untuk melihat satuan bakunya.</p>
                    <input type="hidden" name="satuan" id="potensi-satuan-value">
                    <div id="atur-satuan-baku" class="mt-2 hidden">
                        <label for="set-satuan-baku" class="block text-xs text-ink-700">Komoditas lama belum memiliki satuan baku:</label>
                        <div class="mt-1 flex flex-wrap gap-2">
                            <select id="set-satuan-baku" class="rounded-sm border border-paper-300 bg-paper-50 px-2 py-2 text-xs">
                                <option value="">-- Pilih satuan baku --</option>
                                @foreach ($daftarSatuan as $sat)
                                    <option value="{{ $sat }}">{{ $sat }}</option>
                                @endforeach
                            </select>
                            <button type="button" onclick="tetapkanSatuanBaku()" class="rounded-sm border border-paper-300 px-3 py-2 text-xs font-semibold text-ink-700 hover:border-merah-400">
                                Tetapkan Satuan Baku
                            </button>
                        </div>
                        <p id="satuan-baku-error" class="mt-2 hidden text-xs text-merah-600"></p>
                        <p class="mt-2 text-[11px] text-ink-600">Satuan hanya dapat ditetapkan jika catatan lama sudah memakai satuan tersebut. Jumlah tidak dikonversi otomatis.</p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-mono text-xs text-ink-700">Jumlah Panen:</label>
                        <input type="number" step="0.0001" min="0" name="jumlah_produksi" required placeholder="Contoh: 15000"
                               class="mt-1 w-full rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-xs font-semibold focus:border-merah-400 focus:outline-none">
                    </div>

                    <div>
                        <label class="block font-mono text-xs text-ink-700">Satuan baku:</label>
                        <div class="mt-1 rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs font-medium text-ink-700">
                            Ditentukan oleh komoditas yang dipilih
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-paper-200 pt-3">
                    <button type="button" onclick="document.getElementById('modal-tambah').classList.add('hidden')"
                            class="rounded-sm border border-paper-300 px-4 py-2 text-xs font-medium text-ink-700 hover:bg-paper-100">
                        Batal
                    </button>
                    <button id="btn-simpan-produksi" type="submit"
                            class="rounded-sm bg-merah-500 px-5 py-2 text-xs font-semibold text-paper-50 shadow-xs hover:bg-merah-600">
                        Simpan Data
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Edit Single Record --}}
    <div id="modal-edit" class="fixed inset-0 z-50 flex hidden items-center justify-center bg-ink-950/70 p-4 backdrop-blur-xs">
        <div class="w-full max-w-sm rounded-sm border border-paper-300 bg-paper-50 p-6 shadow-2xl">
            <div class="flex items-center justify-between border-b border-paper-200 pb-3">
                <h3 class="font-display text-base font-semibold text-ink-900">Ubah Produksi Panen</h3>
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')" class="text-ink-600 hover:text-ink-950">
                    ✕
                </button>
            </div>

            <form id="form-edit" method="POST" class="mt-4 space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block font-mono text-xs text-ink-700">Komoditas &amp; Bulan:</label>
                    <input type="text" id="edit-nama-komoditas" readonly
                           class="mt-1 w-full rounded-sm border border-paper-300 bg-paper-200 px-3 py-2 font-mono text-xs font-semibold text-ink-800">
                </div>

                <div>
                    <label class="block font-mono text-xs text-ink-700">Sektor:</label>
                    <select name="kategori" id="edit-kategori" required
                            class="mt-1 w-full rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 text-xs font-medium focus:border-merah-400 focus:outline-none">
                        <option value="pertanian">Pertanian</option>
                        <option value="perkebunan">Perkebunan</option>
                        <option value="peternakan">Peternakan</option>
                        <option value="perikanan">Perikanan</option>
                    </select>
                </div>

                <div>
                    <label class="block font-mono text-xs text-ink-700">Jumlah Panen:</label>
                    <input type="number" step="0.0001" min="0" name="jumlah_produksi" id="edit-jumlah-produksi" required
                           class="mt-1 w-full rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm font-semibold focus:border-merah-400 focus:outline-none">
                </div>

                <div>
                    <label class="block font-mono text-xs text-ink-700">Satuan:</label>
                    <select name="satuan" id="edit-satuan" required
                            class="mt-1 w-full rounded-sm border border-paper-300 bg-paper-100 px-3 py-2 font-mono text-xs uppercase focus:border-merah-400 focus:outline-none">
                        @foreach ($daftarSatuan as $sat)
                            <option value="{{ $sat }}">{{ $sat }}</option>
                        @endforeach
                    </select>
                    <p id="edit-satuan-info" class="mt-1 text-[11px] text-ink-600">Jika satuan diubah, sesuaikan jumlah secara manual. Sistem tidak mengonversi jumlah.</p>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-paper-200 pt-3">
                    <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')"
                            class="rounded-sm border border-paper-300 px-4 py-2 text-xs font-medium text-ink-700 hover:bg-paper-100">
                        Batal
                    </button>
                    <button type="submit"
                            class="rounded-sm bg-merah-500 px-5 py-2 text-xs font-semibold text-paper-50 shadow-xs hover:bg-merah-600">
                        Perbarui
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endunless

    <script>
        function openTambahModal() {
            document.getElementById('modal-tambah').classList.remove('hidden');
            updateSatuanKomoditas();
        }

        function openKomoditasBaru() {
            document.getElementById('komoditas-baru').classList.toggle('hidden');
            document.getElementById('komoditas-baru-nama').focus();
        }

        async function simpanKomoditasBaru() {
            const nama = document.getElementById('komoditas-baru-nama').value.trim();
            const kategori = document.getElementById('komoditas-baru-kategori').value;
            const satuanStandar = document.getElementById('komoditas-baru-satuan').value;
            const error = document.getElementById('komoditas-baru-error');
            error.classList.add('hidden');
            if (!nama) {
                error.textContent = 'Nama komoditas wajib diisi.';
                error.classList.remove('hidden');
                return;
            }
            if (!satuanStandar) {
                error.textContent = 'Satuan baku wajib dipilih.';
                error.classList.remove('hidden');
                return;
            }

            const response = await fetch('{{ route('perencanaan.potensi-produksi.komoditas.store') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({ nama, kategori, satuan_standar: satuanStandar })
            });
            const data = await response.json();
            if (!response.ok) {
                error.textContent = data.errors?.satuan_standar?.[0] || data.message || 'Komoditas gagal disimpan.';
                error.classList.remove('hidden');
                return;
            }

            const select = document.getElementById('potensi-komoditas');
            let option = Array.from(select.options).find(item => item.value === String(data.id));
            if (!option) {
                option = new Option(`${data.nama} (${data.kategori}) — ${data.satuan_standar}`, data.id);
                select.add(option);
            }
            option.dataset.satuan = data.satuan_standar;
            select.value = data.id;
            updateSatuanKomoditas();
            document.getElementById('komoditas-baru').classList.add('hidden');
            document.getElementById('komoditas-baru-nama').value = '';
            document.getElementById('komoditas-baru-satuan').value = '';
        }

        function updateSatuanKomoditas() {
            const select = document.getElementById('potensi-komoditas');
            const option = select.options[select.selectedIndex];
            const satuan = option?.dataset.satuan || '';
            const keterangan = document.getElementById('potensi-satuan-keterangan');
            const inputSatuan = document.getElementById('potensi-satuan-value');
            const panelAtur = document.getElementById('atur-satuan-baku');
            const tombolSimpan = document.getElementById('btn-simpan-produksi');

            inputSatuan.value = satuan;
            if (satuan) {
                const labelKomoditas = option.textContent.replace(/ — .*/, '');
                option.textContent = `${labelKomoditas} — ${satuan}`;
                keterangan.textContent = 'Satuan baku komoditas: ' + satuan;
                panelAtur.classList.add('hidden');
                tombolSimpan.disabled = false;
                tombolSimpan.classList.remove('opacity-50', 'cursor-not-allowed');
                return;
            }

            keterangan.textContent = option?.value
                ? 'Satuan baku komoditas ini belum ditetapkan.'
                : 'Pilih komoditas untuk melihat satuan bakunya.';
            panelAtur.classList.toggle('hidden', !option?.value);
            tombolSimpan.disabled = true;
            tombolSimpan.classList.add('opacity-50', 'cursor-not-allowed');
        }

        async function tetapkanSatuanBaku() {
            const selectKomoditas = document.getElementById('potensi-komoditas');
            const satuanStandar = document.getElementById('set-satuan-baku').value;
            const error = document.getElementById('satuan-baku-error');
            error.classList.add('hidden');

            if (!selectKomoditas.value || !satuanStandar) {
                error.textContent = 'Pilih komoditas dan satuan baku terlebih dahulu.';
                error.classList.remove('hidden');
                return;
            }

            const response = await fetch(`{{ url('perencanaan/potensi-produksi/komoditas') }}/${selectKomoditas.value}/satuan`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({ satuan_standar: satuanStandar })
            });
            const data = await response.json();
            if (!response.ok) {
                error.textContent = data.errors?.satuan_standar?.[0] || data.message || 'Satuan baku gagal ditetapkan.';
                error.classList.remove('hidden');
                return;
            }

            const option = selectKomoditas.options[selectKomoditas.selectedIndex];
            option.dataset.satuan = data.satuan_standar;
            option.textContent = option.textContent.replace(/ — .*/, '') + ' — ' + data.satuan_standar;
            document.getElementById('set-satuan-baku').value = '';
            updateSatuanKomoditas();
        }

        function openEditModal(id, namaKomoditas, kategori, bulan, jumlah, satuan, satuanBaku) {
            const form = document.getElementById('form-edit');
            form.action = "{{ url('perencanaan/potensi-produksi') }}/" + id;
            const namaBulanMap = {
                1: 'Januari', 2: 'Februari', 3: 'Maret', 4: 'April',
                5: 'Mei', 6: 'Juni', 7: 'Juli', 8: 'Agustus',
                9: 'September', 10: 'Oktober', 11: 'November', 12: 'Desember'
            };
            document.getElementById('edit-nama-komoditas').value = namaKomoditas + ' (' + (namaBulanMap[bulan] || 'Bulan ' + bulan) + ')';
            document.getElementById('edit-kategori').value = kategori;
            document.getElementById('edit-jumlah-produksi').value = jumlah;
            const editSatuan = document.getElementById('edit-satuan');
            const normalizedSatuan = String(satuan || '').toUpperCase();
            if (!Array.from(editSatuan.options).some(option => option.value === normalizedSatuan)) {
                editSatuan.add(new Option(normalizedSatuan, normalizedSatuan));
            }
            editSatuan.value = normalizedSatuan;
            document.getElementById('edit-satuan-info').textContent = satuanBaku
                ? 'Satuan baku komoditas: ' + satuanBaku + '. Jika jumlah dicatat dalam satuan lain, sesuaikan jumlah secara manual.'
                : 'Satuan baku komoditas belum ditetapkan. Perubahan satuan tidak mengubah jumlah.';
            document.getElementById('modal-edit').classList.remove('hidden');
        }
    </script>
</x-layouts.app>
