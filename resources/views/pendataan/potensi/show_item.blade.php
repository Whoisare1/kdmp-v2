<x-layouts.app :title="$title" eyebrow="Detail Komoditas Desa">

    @if(session('success'))
        <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-800 shadow-xs">
            {{ session('success') }}
        </div>
    @endif

    {{-- Header Detail Komoditas --}}
    <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <a href="{{ route('pendataan.komoditas.index', ['kategori_id' => $item->masterKomoditas?->id_kategori]) }}"
               class="text-xs text-paper-500 hover:text-ink-900 inline-flex items-center gap-1 font-medium">
                &larr; Kembali ke Data Komoditas
            </a>
            <div class="flex flex-wrap items-center gap-2 mt-1.5">
                <h2 class="text-xl sm:text-2xl font-sans font-bold text-ink-900">{{ $item->nama }}</h2>
                <span class="px-2.5 py-0.5 rounded-md text-xs font-medium bg-paper-200 text-ink-800">
                    {{ $item->masterKomoditas?->kategori?->nama ?? 'Komoditas' }}
                </span>
                <span class="text-xs text-paper-500">
                    Kelompok: {{ $item->masterKomoditas?->nama ?? '-' }}
                </span>
            </div>
            <p class="text-xs text-paper-500 mt-0.5">
                Data komoditas tingkat desa di <strong>{{ $desaAktif?->nama ?? 'Desa' }}</strong>, Kec. {{ $desaAktif?->parent?->nama ?? 'Juwana' }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('pendataan.komoditas.edit-item', $item) }}"
               class="inline-flex items-center justify-center px-3.5 py-2 rounded-lg border border-paper-300 bg-white hover:bg-paper-50 text-xs font-medium text-ink-800 shadow-2xs transition">
                Edit Komoditas
            </a>
            <a href="{{ route('pendataan.potensi.create', ['item_id' => $item->id, 'redirect_to' => route('pendataan.komoditas.show', $item)]) }}"
               class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium shadow-xs transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Tambah Produsen
            </a>
        </div>
    </div>

    {{-- Kartu Ringkasan Komoditas Desa --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 mb-6">
        <div class="p-4 rounded-xl bg-white border border-paper-200 shadow-xs">
            <span class="text-[10px] font-mono uppercase tracking-wider text-paper-500">Jumlah Produsen</span>
            <p class="text-xl sm:text-2xl font-sans font-bold text-ink-900 mt-1">{{ number_format($jumlahProdusen, 0, ',', '.') }} Orang</p>
            <p class="text-[11px] text-paper-500 mt-0.5">Produsen di {{ $desaAktif?->nama ?? 'desa' }}</p>
        </div>

        <div class="p-4 rounded-xl bg-white border border-paper-200 shadow-xs">
            <span class="text-[10px] font-mono uppercase tracking-wider text-paper-500">Total Produksi Desa</span>
            <p class="text-xl sm:text-2xl font-sans font-bold text-emerald-800 mt-1">{{ $ringkasanProduksi }}</p>
            <p class="text-[11px] text-paper-500 mt-0.5">Akumulasi seluruh produsen</p>
        </div>

        <div class="p-4 rounded-xl bg-white border border-paper-200 shadow-xs">
            <span class="text-[10px] font-mono uppercase tracking-wider text-paper-500">Rata-rata Harga</span>
            <p class="text-lg sm:text-xl font-sans font-bold text-ink-900 mt-1">{{ $ringkasanHarga }}</p>
            <p class="text-[11px] text-paper-500 mt-0.5">
                @if($totalNilai > 0)
                    Total nilai: Rp {{ number_format($totalNilai, 0, ',', '.') }}
                @else
                    Harga komoditas tingkat desa
                @endif
            </p>
        </div>
    </div>

    {{-- Tabel Daftar Produsen Komoditas Ini --}}
    <div class="bg-white rounded-xl border border-paper-200 shadow-xs overflow-hidden">
        <div class="px-4 sm:px-5 py-3.5 border-b border-paper-200 bg-paper-50/70 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
            <div class="flex items-center gap-2">
                <h3 class="text-sm font-sans font-semibold text-ink-900">
                    Daftar Produsen Penghasil {{ $item->nama }}
                </h3>
                <span class="text-xs text-paper-500 font-mono">({{ $potensiRows->count() }} Data)</span>
            </div>

            <form method="GET" action="{{ route('pendataan.komoditas.show', $item) }}" class="flex flex-wrap items-center gap-2">
                <select name="periode_survei" onchange="this.form.submit()"
                        class="h-8 rounded-lg border border-paper-300 bg-white px-2.5 text-xs font-medium text-ink-900 focus:border-ink-800 focus:outline-none">
                    <option value="">Semua Periode Survei</option>
                    @foreach($periodeSurveiOptions ?? [] as $pKey => $pLabel)
                        <option value="{{ $pKey }}" @selected(($periodeSurvei ?? '') === $pKey)>{{ $pLabel }}</option>
                    @endforeach
                </select>
                <div class="flex items-center gap-1.5">
                    <label for="sort-produsen" class="text-[11px] font-medium text-paper-600 whitespace-nowrap">Urutkan:</label>
                    <select id="sort-produsen" name="sort" onchange="this.form.submit()"
                            class="h-8 rounded-lg border border-paper-300 bg-white px-2.5 text-xs font-medium text-ink-900 focus:border-ink-800 focus:outline-none">
                        <option value="termurah" @selected(($sort ?? 'termurah') === 'termurah')>Harga Termurah</option>
                        <option value="termahal" @selected(($sort ?? 'termurah') === 'termahal')>Harga Termahal</option>
                        <option value="produksi_terbanyak" @selected(($sort ?? 'termurah') === 'produksi_terbanyak')>Hasil Terbanyak</option>
                        <option value="terbaru" @selected(($sort ?? 'termurah') === 'terbaru')>Input Terbaru</option>
                    </select>
                </div>
            </form>
        </div>

        <div class="table-responsive-wrapper">
            <table class="w-full min-w-[860px] text-left text-sm">
                <thead class="border-b border-paper-100 bg-paper-50/40 text-[10px] uppercase tracking-wider text-paper-500 font-medium">
                    <tr>
                        <th class="px-4 sm:px-5 py-2.5">Nama Produsen</th>
                        <th class="px-3 sm:px-4 py-2.5 whitespace-nowrap">Kontak &amp; RT/RW</th>
                        <th class="px-3 sm:px-4 py-2.5 text-right whitespace-nowrap">Hasil Produksi</th>
                        <th class="px-3 sm:px-4 py-2.5 text-right whitespace-nowrap">Harga Satuan</th>
                        <th class="px-3 sm:px-4 py-2.5 text-right whitespace-nowrap">Harga Total</th>
                        <th class="px-3 sm:px-4 py-2.5 whitespace-nowrap">Periode Produksi</th>
                        <th class="px-3 sm:px-4 py-2.5 whitespace-nowrap">Periode Survei</th>
                        <th class="px-4 sm:px-5 py-2.5 text-right whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-paper-100">
                    @forelse($potensiRows as $row)
                        @php
                            $hargaSat = (float) ($row->harga_satuan ?? 0);
                            $hargaTot = (float) ($row->total_nilai ?? 0);
                            if ($hargaTot <= 0 && $hargaSat > 0) {
                                $hargaTot = (float) $row->estimasi_volume_panen * $hargaSat;
                            }
                        @endphp
                        <tr class="hover:bg-paper-50/60 text-xs">
                            <td class="px-4 sm:px-5 py-3 font-medium text-ink-900">
                                @if($row->petani)
                                    <a href="{{ route('pendataan.petani.show', $row->petani) }}" class="font-semibold text-ink-900 hover:underline">
                                        {{ $row->petani->nama_lengkap }}
                                    </a>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-paper-700 whitespace-nowrap">
                                <span class="block font-mono text-ink-800">{{ $row->petani?->nomor_hp ?: '-' }}</span>
                                @if($row->petani && ($row->petani->alamat || $row->petani->rt || $row->petani->rw))
                                    <span class="block text-[11px] text-paper-500">
                                        {{ $row->petani->alamat ?: '' }}@if($row->petani->alamat && ($row->petani->rt || $row->petani->rw)), @endif
                                        @if($row->petani->rt || $row->petani->rw)
                                            RT {{ $row->petani->rt ?: '-' }}/RW {{ $row->petani->rw ?: '-' }}
                                        @endif
                                    </span>
                                @endif
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-right font-mono font-semibold text-ink-900 whitespace-nowrap">
                                {{ \App\Support\KomoditasHelper::formatVolume((float) $row->estimasi_volume_panen, $row->satuan) }}
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-right font-mono text-paper-700 whitespace-nowrap">
                                @if($hargaSat > 0)
                                    <span>Rp {{ number_format($hargaSat, 0, ',', '.') }}/{{ $row->satuan }}</span>
                                    @if(isset($hargaTermurah) && $hargaTermurah !== null && abs($hargaSat - (float) $hargaTermurah) < 0.01)
                                        <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-sans text-[10px] font-semibold">
                                            Termurah
                                        </span>
                                    @endif
                                @else
                                    <span class="text-paper-400">-</span>
                                @endif
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-right font-mono font-semibold text-emerald-800 whitespace-nowrap">
                                @if($hargaTot > 0)
                                    Rp {{ number_format($hargaTot, 0, ',', '.') }}
                                @else
                                    <span class="text-paper-400 font-normal">-</span>
                                @endif
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-paper-700 whitespace-nowrap">
                                {{ $row->periode_panen ?: '-' }}
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-xs text-paper-600 whitespace-nowrap">
                                {{ \App\Support\KomoditasHelper::formatPeriodeSurvei($row->tanggal_pendataan) }}
                            </td>
                            <td class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-2.5 text-xs">
                                    <a href="{{ route('pendataan.potensi.edit', ['potensi' => $row->id, 'redirect_to' => route('pendataan.komoditas.show', $item)]) }}"
                                       class="text-ink-800 hover:underline font-medium">
                                        Ubah
                                    </a>
                                    <form action="{{ route('pendataan.potensi.destroy', $row) }}" method="POST"
                                          data-confirm="Hapus catatan produksi {{ $item->nama }} milik {{ $row->petani?->nama_lengkap ?? 'produsen ini' }}?"
                                          data-confirm-title="Hapus Catatan Produksi"
                                          class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-paper-400 hover:text-red-600 hover:underline cursor-pointer">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-10 text-center text-xs text-paper-500">
                                Belum ada petani atau peternak yang dicatat menghasilkan komoditas <strong>{{ $item->nama }}</strong> di desa ini.
                                <div class="mt-3">
                                    <a href="{{ route('pendataan.potensi.create', ['item_id' => $item->id, 'redirect_to' => route('pendataan.komoditas.show', $item)]) }}"
                                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-ink-900 text-white text-xs font-medium hover:bg-ink-800 transition">
                                        + Input Produsen Pertama
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</x-layouts.app>
