@php
    $isEdit = isset($potensi) && $potensi !== null;

    $kategoriJson = $kategoriList->map(function ($k) {
        return [
            'id' => (string) $k->id,
            'nama' => $k->nama,
            'kode' => $k->kode,
            'profil' => \App\Support\KomoditasHelper::detectKategoriProfil($k->kode, $k->nama),
        ];
    })->values();

    $masterJson = $masterList->map(function ($m) {
        return [
            'id' => (string) $m->id,
            'nama' => $m->nama,
            'kategori_id' => (string) $m->id_kategori,
        ];
    })->values();

    $itemJson = $itemList->map(function ($it) {
        $katKode = $it->masterKomoditas?->kategori?->kode;
        $katNama = $it->masterKomoditas?->kategori?->nama ?? 'Pertanian';
        $profil = \App\Support\KomoditasHelper::detectKategoriProfil($katKode, $katNama);

        return [
            'id' => (string) $it->id,
            'nama' => $it->nama,
            'master_id' => (string) $it->id_master_komoditas,
            'master_nama' => $it->masterKomoditas?->nama ?? '-',
            'kategori_id' => (string) ($it->masterKomoditas?->id_kategori ?? ''),
            'kategori_nama' => $katNama,
            'profil' => $profil,
            'satuan_standar' => \App\Support\KomoditasHelper::satuanUntukKategori($katKode, $katNama),
        ];
    })->values();

    $petaniJson = $petaniList->map(function ($p) {
        return [
            'id' => (string) $p->id,
            'nama_lengkap' => $p->nama_lengkap,
            'nomor_hp' => $p->nomor_hp ?: '',
            'alamat' => $p->alamat ?: '',
            'rt' => $p->rt ?: '',
            'rw' => $p->rw ?: '',
        ];
    })->values();

    $initialKategoriId = (string) old(
        'new_item_kategori_id',
        $prefillKategoriId ?: ($kategoriList->first()?->id ?? '')
    );
    $initialItemId = (string) old('item_komoditas_id', $prefillItemId ?? '');
    $initialPetaniId = (string) old('petani_id', $prefillPetaniId ?? '');

    $defaultVolume = '';
    if ($isEdit && $potensi->estimasi_volume_panen !== null) {
        $vFloat = (float) $potensi->estimasi_volume_panen;
        $defaultVolume = $vFloat == (int) $vFloat ? (string) (int) $vFloat : (string) $vFloat;
    }

    $defaultTanggal = old(
        'tanggal_pendataan',
        $isEdit && $potensi->tanggal_pendataan
            ? $potensi->tanggal_pendataan->format('Y-m-d')
            : date('Y-m-d')
    );

    $rawPeriode = old(
        'periode_panen',
        $isEdit && $potensi->periode_panen
            ? $potensi->periode_panen
            : 'Per 3 Bulan'
    );
    $defaultIntervalTahun = old('interval_tahun', $isEdit && $potensi->interval_tahun ? (string) $potensi->interval_tahun : '1');
    if (preg_match('/^Per\s+(\d+)\s+Tahun$/i', trim((string) $rawPeriode), $pm)) {
        $defaultPeriode = 'Tahunan';
        $defaultIntervalTahun = old('interval_tahun', $pm[1]);
    } else {
        $defaultPeriode = $rawPeriode;
    }

    $backUrl = ! empty($redirectTo)
        ? $redirectTo
        : request('redirect_to', route('pendataan.komoditas.index'));

    $oldBatchRows = old('produsen_rows', []);
@endphp

<div class="max-w-4xl mx-auto bg-white rounded-2xl border border-paper-200 shadow-xs"
     x-data="dynamicKomoditasForm()">

    {{-- Header Form --}}
    <div class="px-5 sm:px-7 py-4 sm:py-5 border-b border-paper-200 bg-paper-50/60 rounded-t-2xl flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ $backUrl }}" class="text-xs text-paper-500 hover:text-ink-900 inline-flex items-center gap-1.5 font-medium transition">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                Kembali ke Data Komoditas
            </a>
            <h2 class="text-base sm:text-lg font-sans font-semibold text-ink-900 mt-1">
                {{ $isEdit ? 'Ubah Data Pendataan Komoditas' : 'Input Data Komoditas Tingkat Desa' }}
            </h2>
            <p class="text-xs text-paper-500 mt-0.5">
                {{ $isEdit
                    ? 'Perbarui data jumlah hasil produksi atau harga komoditas produsen.'
                    : 'Pilih atau tambah komoditas desa, lalu langsung catat satu atau beberapa petani/peternak penghasilnya dalam satu langkah.' }}
            </p>
        </div>
        <div class="shrink-0 sm:text-right">
            <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-white border border-paper-200 text-xs font-medium text-ink-800 shadow-2xs">
                {{ $desaAktif?->nama ?? 'Desa' }}
            </span>
            <p class="text-[11px] text-paper-500 mt-1">
                Kec. {{ $desaAktif?->parent?->nama ?? 'Juwana' }}, Kab. {{ $desaAktif?->parent?->parent?->nama ?? 'Pati' }}
            </p>
        </div>
    </div>

    <form action="{{ $isEdit ? route('pendataan.potensi.update', $potensi) : route('pendataan.potensi.store') }}" method="POST">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif
        @if(!empty($redirectTo) || request('redirect_to'))
            <input type="hidden" name="redirect_to" value="{{ !empty($redirectTo) ? $redirectTo : request('redirect_to') }}">
        @endif

        <datalist id="petani-desa-list">
            @foreach($petaniList as $pt)
                <option value="{{ $pt->nama_lengkap }}"></option>
            @endforeach
        </datalist>

        <div class="p-5 sm:p-7 space-y-6">
            @if($errors->any())
                <div class="rounded-xl bg-red-50 border border-red-200 p-4 text-xs text-red-800 space-y-1">
                    <p class="font-semibold">Mohon periksa isian berikut:</p>
                    <ul class="list-disc pl-4 space-y-0.5">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- BAGIAN 1: KATEGORI & NAMA KOMODITAS DESA --}}
            <div class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-paper-600 mb-2">
                        1. Kategori &amp; Nama Komoditas Desa
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="kat in allKategori" :key="kat.id">
                            <button type="button"
                                    @click="pickKategori(kat.id)"
                                    class="px-3.5 py-2 rounded-xl border text-xs font-semibold transition cursor-pointer"
                                    :class="String(selectedKategoriId) === String(kat.id)
                                        ? 'bg-ink-900 text-white border-ink-900 shadow-xs'
                                        : 'bg-paper-50 text-paper-700 border-paper-200 hover:bg-paper-100 hover:text-ink-900'">
                                <span x-text="kat.nama"></span>
                            </button>
                        </template>
                    </div>
                </div>

                {{-- Pilih atau Ketik Komoditas Baru --}}
                <div class="relative">
                    <label class="block text-xs font-medium text-paper-700 mb-1.5">
                        Nama Komoditas <span class="text-red-500">*</span>
                    </label>

                    <template x-if="selectedItem && !isNewItem">
                        <div class="p-3.5 bg-paper-50 border border-paper-300 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-ink-900" x-text="selectedItem.nama"></span>
                                    <span class="px-2 py-0.5 rounded text-[10px] bg-emerald-50 text-emerald-800 border border-emerald-200 font-semibold" x-text="selectedItem.kategori_nama"></span>
                                    <span class="text-xs text-paper-500" x-text="'Kelompok: ' + selectedItem.master_nama"></span>
                                </div>
                            </div>
                            <button type="button" @click="resetItem()"
                                    class="w-full sm:w-auto px-3 py-1.5 rounded-lg border border-paper-300 bg-white text-xs font-medium text-paper-700 hover:bg-paper-100 hover:text-ink-900 transition shrink-0 cursor-pointer">
                                Ganti Komoditas
                            </button>
                        </div>
                    </template>

                    <div x-show="!selectedItem && !isNewItem" class="relative" @click.outside="showItemDropdown = false">
                        <div @click="openItemDropdown()">
                            <x-speech-input
                                name="item_search_display"
                                label=""
                                placeholder="Ketik atau pilih nama komoditas (contoh: Bebek Madura, Padi, Jagung, Ikan Lele)..."
                                xmodel="itemSearch"
                                @input="onItemSearch()"
                                @focus="openItemDropdown()"
                            />
                        </div>

                        <div x-show="showItemDropdown" x-cloak
                             class="absolute z-30 left-0 right-0 mt-1.5 max-h-64 overflow-y-auto bg-white rounded-xl border border-paper-300 shadow-lg divide-y divide-paper-100 custom-scrollbar">
                            <div class="px-3.5 py-2 bg-paper-50 text-[10px] uppercase tracking-wider text-paper-500 font-medium flex items-center justify-between sticky top-0 border-b border-paper-100">
                                <span x-text="activeKategori ? ('Komoditas ' + activeKategori.nama) : 'Komoditas Terdaftar'"></span>
                                <span x-text="filteredItems.length + ' tersedia'"></span>
                            </div>

                            <template x-for="it in filteredItems" :key="it.id">
                                <button type="button" @mousedown.prevent="selectItem(it)"
                                        class="w-full text-left px-4 py-2.5 hover:bg-paper-50 transition flex items-center justify-between gap-3 cursor-pointer">
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold text-ink-900 truncate" x-text="it.nama"></p>
                                        <p class="text-[11px] text-paper-500 truncate">
                                            <span x-text="it.kategori_nama"></span> &rarr; <span x-text="it.master_nama"></span>
                                        </p>
                                    </div>
                                    <span class="text-[10px] font-mono text-paper-600 bg-paper-100 px-2 py-0.5 rounded shrink-0" x-text="it.satuan_standar"></span>
                                </button>
                            </template>

                            <button type="button" @mousedown.prevent="startNewItem()"
                                    class="w-full text-left px-4 py-2.5 bg-emerald-50/70 hover:bg-emerald-100/70 text-emerald-950 transition flex items-center gap-2 border-t border-paper-200 cursor-pointer">
                                <svg class="w-4 h-4 text-emerald-700 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                <span class="text-xs font-semibold">
                                    Tambah Komoditas Baru: <strong x-text="itemSearch.trim() ? '&quot;' + itemSearch.trim() + '&quot;' : 'Komoditas Baru'"></strong>
                                </span>
                            </button>
                        </div>
                    </div>

                    {{-- Panel Ringkas Tambah Komoditas Baru --}}
                    <div x-show="isNewItem" x-cloak class="p-4 rounded-xl border border-emerald-200 bg-emerald-50/40 space-y-3.5">
                        <div class="flex items-center justify-between border-b border-emerald-200/70 pb-2">
                            <span class="text-xs font-semibold text-ink-900">
                                Komoditas Baru pada Kategori <strong class="text-emerald-800" x-text="activeKategori ? activeKategori.nama : '-'"></strong>
                            </span>
                            <button type="button" @click="cancelNewItem()" class="text-xs text-paper-600 hover:text-ink-900 hover:underline cursor-pointer">
                                Pilih Komoditas Terdaftar
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-start">
                            <div class="sm:col-span-2">
                                <x-speech-input
                                    name="new_item_nama"
                                    label="Nama Komoditas Baru"
                                    :required="false"
                                    placeholder="Contoh: Bebek Madura, Padi Inpari 32"
                                    xmodel="newItemNama"
                                />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-paper-700 mb-1.5">Master / Kelompok (Opsional)</label>
                                <select name="new_item_master_id" x-model="newItemMasterId"
                                        class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                    <option value="">Belum dikelompokkan (Antrean Lainnya)</option>
                                    <template x-for="m in filteredMasters" :key="m.id">
                                        <option :value="m.id" x-text="m.nama"></option>
                                    </template>
                                </select>
                            </div>
                        </div>
                        <input type="hidden" name="new_item_kategori_id" :value="selectedKategoriId">
                        <input type="hidden" name="new_item_satuan" :value="satuanProduksi">
                    </div>

                    <input type="hidden" name="item_komoditas_id" :value="isNewItem ? '' : (selectedItem ? selectedItem.id : '')">
                    <input type="hidden" name="is_new_item" :value="isNewItem ? '1' : '0'">
                </div>

                {{-- Satuan, Periode Produksi & Periode Survei --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-1">
                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1" x-text="activeConfig.profil === 'ekraf' ? 'Satuan Produksi (Otomatis)' : 'Satuan Panen (Otomatis)'"></label>
                        <input type="hidden" name="satuan" :value="satuanProduksi">
                        <div class="w-full h-9 rounded-lg border border-paper-200 bg-paper-100/80 px-3 flex items-center text-xs font-mono font-semibold text-ink-800">
                            <span x-text="satuanProduksi"></span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1">Periode Produksi</label>
                        <div class="flex items-center gap-2">
                            <select name="periode_panen" x-model="periodePanen"
                                    class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                @php
                                    $presetPeriodes = \App\Support\KomoditasHelper::PERIODE_PRODUKSI_OPTIONS;
                                @endphp
                                @foreach($presetPeriodes as $pr)
                                    <option value="{{ $pr }}">{{ $pr }}</option>
                                @endforeach
                            </select>
                            <div x-show="periodePanen === 'Tahunan'" x-cloak class="flex items-center gap-1.5 shrink-0">
                                <span class="text-xs text-paper-600">Tiap</span>
                                <input type="number" min="1" max="50" step="1" name="interval_tahun" x-model="intervalTahun"
                                       class="w-16 h-9 rounded-lg border border-paper-300 bg-white px-2 text-xs font-mono text-ink-900 text-center focus:border-ink-800 focus:outline-none">
                                <span class="text-xs text-paper-600">Thn</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1">Periode Survei</label>
                        <input type="hidden" name="tanggal_pendataan" :value="computedTanggalPendataan">
                        <select x-model="jadwalSurvei"
                                class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                            <option value="awal_tahun">Survei Awal Tahun</option>
                            <option value="akhir_tahun">Survei Akhir Tahun</option>
                            <option value="khusus">Jadwal Khusus</option>
                        </select>
                    </div>

                    <div class="grid gap-2" :class="jadwalSurvei === 'khusus' ? 'grid-cols-2' : 'grid-cols-1'">
                        <div x-show="jadwalSurvei === 'khusus'" x-cloak>
                            <label class="block text-xs font-medium text-paper-700 mb-1">Bulan</label>
                            <select x-model="bulanSurvei"
                                    class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                @foreach(\App\Support\KomoditasHelper::BULAN_PANJANG as $bNum => $bNama)
                                    @if($bNum >= 2 && $bNum <= 11)
                                        <option value="{{ $bNum }}">{{ $bNama }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-paper-700 mb-1">Tahun</label>
                            <input type="number" x-model="tahunSurvei" min="2020" max="2100"
                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                        </div>
                    </div>
                </div>
            </div>

            @if(!$isEdit)
                {{-- BAGIAN 2 (MODE INPUT BARU): DAFTAR PRODUSEN (BISA 1 ATAU BANYAK SEKALIGUS) --}}
                <div class="pt-5 border-t border-paper-200 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-paper-600">
                                2. Daftar <span x-text="activeConfig.produsen_label || 'Petani / Peternak'"></span> &amp; Hasil Produksi
                            </label>
                            <p class="text-[11px] text-paper-500 mt-0.5">
                                Langsung sebutkan siapa saja yang memproduksi komoditas ini dan berapa <span x-text="activeConfig.profil === 'ekraf' ? 'jumlah produksinya' : 'hasil panennya'"></span>.
                            </p>
                        </div>
                        <button type="button" @click="addProducerRow()"
                                class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-900 border border-emerald-300 text-xs font-semibold transition cursor-pointer shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            Tambah <span x-text="activeConfig.profil === 'peternakan' ? 'Peternak' : 'Produsen'"></span> Lain
                        </button>
                    </div>

                    <div class="space-y-3">
                        <template x-for="(row, idx) in producerRows" :key="row.uid">
                            <div class="p-4 rounded-xl border border-paper-200 bg-paper-50/60 space-y-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-ink-900">
                                        <span class="px-2 py-0.5 rounded bg-ink-900 text-white font-mono text-[10px]" x-text="'#' + (idx + 1)"></span>
                                        <span x-text="activeConfig.produsen_label || 'Petani / Peternak'"></span>
                                    </span>
                                    <button type="button" x-show="producerRows.length > 1" @click="removeProducerRow(idx)"
                                            class="text-xs text-red-600 hover:underline font-medium cursor-pointer">
                                        Hapus Baris
                                    </button>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-start">
                                    <div class="sm:col-span-4">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">
                                            <span x-text="activeConfig.produsen_label || 'Nama Petani / Pelaku Usaha'"></span> <span class="text-red-500">*</span>
                                        </label>
                                        <input type="text"
                                               :name="'produsen_rows[' + idx + '][nama_produsen]'"
                                               x-model="row.nama_produsen"
                                               @input="matchProducerInfo(row)"
                                               @change="matchProducerInfo(row)"
                                               list="petani-desa-list"
                                               required
                                               placeholder="Ketik atau pilih nama..."
                                               class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                        <input type="hidden" :name="'produsen_rows[' + idx + '][petani_id]'" :value="row.petani_id || ''">
                                    </div>

                                    <div class="sm:col-span-3">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">No. Telepon / HP</label>
                                        <input type="tel"
                                               :name="'produsen_rows[' + idx + '][nomor_hp]'"
                                               x-model="row.nomor_hp"
                                               placeholder="0812..."
                                               class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                    </div>

                                    <div class="sm:col-span-3">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">Alamat</label>
                                        <input type="text"
                                               :name="'produsen_rows[' + idx + '][alamat]'"
                                               x-model="row.alamat"
                                               placeholder="Jalan / Gang..."
                                               class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                    </div>

                                    <div class="sm:col-span-2 grid grid-cols-2 gap-1.5">
                                        <div>
                                            <label class="block text-[11px] font-medium text-paper-700 mb-1">RT</label>
                                            <input type="text" maxlength="10"
                                                   :name="'produsen_rows[' + idx + '][rt]'"
                                                   x-model="row.rt"
                                                   placeholder="01"
                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-medium text-paper-700 mb-1">RW</label>
                                            <input type="text" maxlength="10"
                                                   :name="'produsen_rows[' + idx + '][rw]'"
                                                   x-model="row.rw"
                                                   placeholder="02"
                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 items-start">
                                    <div>
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1 truncate">
                                            <span x-text="activeConfig.profil === 'ekraf' ? 'Hasil Produksi' : 'Hasil Panen'"></span> (<span class="font-mono" x-text="satuanProduksi"></span>) <span class="text-red-500">*</span>
                                        </label>
                                        <input type="number" step="0.01" min="0" required
                                               :name="'produsen_rows[' + idx + '][estimasi_volume_panen]'"
                                               x-model="row.estimasi_volume_panen"
                                               @input="onRowVolumeChange(row)"
                                               :placeholder="activeConfig.produksi_placeholder || '0'"
                                               class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1 truncate">
                                            Harga Satuan (Rp/<span class="font-mono" x-text="satuanProduksi"></span>)
                                        </label>
                                        <input type="number" step="1" min="0"
                                               :name="'produsen_rows[' + idx + '][harga_satuan]'"
                                               x-model="row.harga_satuan"
                                               @input="onRowHargaSatuanChange(row)"
                                               placeholder="Contoh: 12000"
                                               class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1 truncate">
                                            Harga Total (Rp)
                                        </label>
                                        <input type="number" step="1" min="0"
                                               :name="'produsen_rows[' + idx + '][total_nilai]'"
                                               x-model="row.total_nilai"
                                               @input="onRowTotalNilaiChange(row)"
                                               placeholder="Otomatis terhitung"
                                               class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    {{-- Pratinjau Otomatis Total Desa Sebelum Disimpan --}}
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs">
                        <div class="text-emerald-950">
                            <span class="font-semibold">Ringkasan Input Desa:</span>
                            <span x-text="selectedItem ? selectedItem.nama : (newItemNama || 'Komoditas Baru')" class="font-semibold underline"></span>
                        </div>
                        <div class="flex flex-wrap items-center gap-3 font-mono font-semibold text-emerald-900">
                            <span x-text="batchSummary.count + ' Produsen'"></span>
                            <span x-text="'• Total Produksi: ' + formatNum(batchSummary.totalProduksi) + ' ' + satuanProduksi"></span>
                            <template x-if="batchSummary.totalNilai > 0">
                                <span x-text="'• Total Nilai: Rp ' + formatNum(batchSummary.totalNilai)"></span>
                            </template>
                        </div>
                    </div>
                </div>
            @else
                {{-- BAGIAN 2 (MODE UBAH 1 DATA PRODUKSI) --}}
                <div class="pt-5 border-t border-paper-200 space-y-4">
                    <label class="block text-xs font-semibold uppercase tracking-wider text-paper-600">
                        2. Data Produsen &amp; Produksi
                    </label>

                    <div class="p-3.5 bg-paper-50 border border-paper-300 rounded-xl space-y-3">
                        <div>
                            <label class="block text-xs font-medium text-paper-700 mb-1">Produsen</label>
                            <select name="petani_id" required
                                    class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                @foreach($petaniList as $pt)
                                    <option value="{{ $pt->id }}" @selected((string) old('petani_id', $potensi->petani_id) === (string) $pt->id)>
                                        {{ $pt->nama_lengkap }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5 pt-2">
                            <div>
                                <label class="block text-xs font-medium text-paper-700 mb-1">
                                    <span x-text="activeConfig.produksi_label || 'Jumlah Produksi'"></span> (<span class="font-mono" x-text="satuanProduksi"></span>) <span class="text-red-500">*</span>
                                </label>
                                <input type="number" step="0.01" min="0" name="estimasi_volume_panen" x-model="volume" @input="onEditVolumeChange()" required
                                       class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-paper-700 mb-1">
                                    Harga Satuan (Rp/<span class="font-mono" x-text="satuanProduksi"></span>)
                                </label>
                                <input type="number" step="1" min="0" name="harga_satuan" x-model="hargaSatuan" @input="onEditHargaSatuanChange()"
                                       class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-paper-700 mb-1">
                                    Harga Total (Rp)
                                </label>
                                <input type="number" step="1" min="0" name="total_nilai" x-model="totalNilai" @input="onEditTotalNilaiChange()"
                                       class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Footer Aksi --}}
        <div class="px-5 sm:px-7 py-4 border-t border-paper-200 bg-paper-50/60 rounded-b-2xl flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5">
            <a href="{{ $backUrl }}"
               class="w-full sm:w-auto text-center px-4 py-2.5 rounded-lg border border-paper-300 bg-white text-xs font-medium text-ink-700 hover:bg-paper-100 transition">
                Batal
            </a>
            <button type="submit"
                    class="w-full sm:w-auto text-center px-5 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-semibold shadow-xs transition cursor-pointer">
                {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Data' }}
            </button>
        </div>
    </form>
</div>

<script>
    function dynamicKomoditasForm() {
        const allKategori = {{ Js::from($kategoriJson) }};
        const allMasters = {{ Js::from($masterJson) }};
        const allItems = {{ Js::from($itemJson) }};
        const allPetani = {{ Js::from($petaniJson) }};
        const configs = {{ Js::from($kategoriConfigs) }};
        const oldBatchRows = {{ Js::from($oldBatchRows) }};

        const initItem = allItems.find(it => it.id === '{{ $initialItemId }}') || null;
        const initPetani = allPetani.find(p => p.id === '{{ $initialPetaniId }}') || null;
        const initKatId = initItem ? initItem.kategori_id : ('{{ $initialKategoriId }}' || (allKategori[0]?.id ?? ''));

        let rowSeed = 1;
        const makeRow = (preset = {}) => ({
            uid: rowSeed++,
            petani_id: preset.petani_id || '',
            nama_produsen: preset.nama_produsen || '',
            nomor_hp: preset.nomor_hp || '',
            alamat: preset.alamat || '',
            rt: preset.rt || '',
            rw: preset.rw || '',
            estimasi_volume_panen: preset.estimasi_volume_panen || '',
            harga_satuan: preset.harga_satuan || '',
            total_nilai: preset.total_nilai || '',
        });

        const initialRows = Array.isArray(oldBatchRows) && oldBatchRows.length > 0
            ? oldBatchRows.map(r => makeRow(r))
            : [makeRow(initPetani ? {
                petani_id: initPetani.id,
                nama_produsen: initPetani.nama_lengkap,
                nomor_hp: initPetani.nomor_hp,
                alamat: initPetani.alamat,
                rt: initPetani.rt,
                rw: initPetani.rw,
            } : {})];

        return {
            allKategori,
            allMasters,
            allItems,
            allPetani,
            configs,

            selectedKategoriId: String(initKatId),
            selectedItem: initItem,
            isNewItem: {{ old('new_item_nama') ? 'true' : 'false' }},
            itemSearch: initItem ? initItem.nama : '{{ old('new_item_nama', '') }}',
            showItemDropdown: false,
            newItemNama: '{{ old('new_item_nama', '') }}',
            newItemMasterId: '{{ old('new_item_master_id', $prefillMasterId ?? '') }}',

            producerRows: initialRows,
            volume: '{{ old('estimasi_volume_panen', $defaultVolume) }}',
            satuanProduksi: '{{ old('satuan', $isEdit ? ($potensi->satuan ?: 'kg') : '') }}',
            hargaSatuan: '{{ old('harga_satuan', $isEdit && (float) $potensi->harga_satuan > 0 ? (string) round((float) $potensi->harga_satuan) : '') }}',
            @php
                $parsedTgl = \Illuminate\Support\Carbon::parse($defaultTanggal ?: date('Y-m-d'));
                $initBulan = (int) $parsedTgl->month;
                $initTahun = (int) $parsedTgl->year;
                $initJadwal = $initBulan === 1 ? 'awal_tahun' : ($initBulan === 12 ? 'akhir_tahun' : 'khusus');
                $initBulanKhusus = ($initBulan >= 2 && $initBulan <= 11) ? $initBulan : 6;
            @endphp
            jadwalSurvei: '{{ $initJadwal }}',
            bulanSurvei: '{{ $initBulanKhusus }}',
            tahunSurvei: '{{ $initTahun }}',

            get computedTanggalPendataan() {
                const y = String(parseInt(this.tahunSurvei, 10) || new Date().getFullYear()).padStart(4, '0');
                if (this.jadwalSurvei === 'awal_tahun') return `${y}-01-01`;
                if (this.jadwalSurvei === 'akhir_tahun') return `${y}-12-01`;
                const m = String(Math.max(2, Math.min(11, parseInt(this.bulanSurvei, 10) || 6))).padStart(2, '0');
                return `${y}-${m}-01`;
            },
            totalNilai: '{{ old('total_nilai', $isEdit && (float) $potensi->total_nilai > 0 ? (string) round((float) $potensi->total_nilai) : ($isEdit && (float) $potensi->harga_satuan > 0 ? (string) round((float) $potensi->estimasi_volume_panen * (float) $potensi->harga_satuan) : '')) }}',
            periodePanen: {{ Js::from($defaultPeriode) }},
            intervalTahun: {{ Js::from((string) $defaultIntervalTahun) }},

            init() {
                this.ensureValidUnits(false);
                if (this.selectedItem && !'{{ old('satuan') }}' && !{{ $isEdit ? 'true' : 'false' }}) {
                    this.satuanProduksi = this.selectedItem.satuan_standar || this.activeConfig.satuan_produksi_default;
                }
            },

            get activeKategori() {
                return this.allKategori.find(k => String(k.id) === String(this.selectedKategoriId)) || this.allKategori[0] || null;
            },

            get activeConfig() {
                const prof = this.activeKategori ? this.activeKategori.profil : 'pertanian';
                return this.configs[prof] || this.configs.pertanian;
            },

            get filteredMasters() {
                if (!this.selectedKategoriId) return this.allMasters;
                return this.allMasters.filter(m => String(m.kategori_id) === String(this.selectedKategoriId));
            },

            get filteredItems() {
                const q = (this.itemSearch || '').trim().toLowerCase();
                let list = this.selectedKategoriId
                    ? this.allItems.filter(it => String(it.kategori_id) === String(this.selectedKategoriId))
                    : this.allItems;

                if (q) {
                    const inCategory = list.filter(it =>
                        it.nama.toLowerCase().includes(q) || it.master_nama.toLowerCase().includes(q)
                    );
                    if (inCategory.length > 0) {
                        return inCategory.slice(0, 20);
                    }
                    return this.allItems.filter(it =>
                        it.nama.toLowerCase().includes(q) || it.master_nama.toLowerCase().includes(q)
                    ).slice(0, 20);
                }
                return list.slice(0, 20);
            },

            get satuanOptionsList() {
                const opts = this.activeConfig.satuan_produksi_options || { kg: 'kg (Kilogram)' };
                const entries = Object.entries(opts).map(([value, label]) => ({ value, label }));
                if (this.satuanProduksi && !entries.some(e => e.value === this.satuanProduksi)) {
                    entries.unshift({ value: this.satuanProduksi, label: this.satuanProduksi });
                }
                return entries;
            },

            get batchSummary() {
                let count = 0;
                let totalProduksi = 0;
                let totalNilai = 0;
                for (const r of this.producerRows) {
                    if ((r.nama_produsen || '').trim() !== '' || parseFloat(r.estimasi_volume_panen) > 0) {
                        count++;
                    }
                    const v = parseFloat(r.estimasi_volume_panen);
                    const h = parseFloat(r.harga_satuan);
                    const t = parseFloat(r.total_nilai);
                    if (!isNaN(v) && v > 0) totalProduksi += v;
                    if (!isNaN(t) && t > 0) {
                        totalNilai += t;
                    } else if (!isNaN(v) && v > 0 && !isNaN(h) && h > 0) {
                        totalNilai += Math.round(v * h);
                    }
                }
                return { count, totalProduksi, totalNilai };
            },

            formatNum(num) {
                return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(num || 0);
            },

            ensureValidUnits(resetToCategoryDefault = true) {
                const isEkraf = this.activeConfig.profil === 'ekraf';
                this.satuanProduksi = isEkraf ? 'pcs' : 'kg';
                if (resetToCategoryDefault) {
                    if (isEkraf && this.periodePanen === 'Per 3 Bulan') {
                        this.periodePanen = 'Bulanan';
                    } else if (!isEkraf && this.periodePanen === 'Bulanan') {
                        this.periodePanen = 'Per 3 Bulan';
                    }
                }
            },

            pickKategori(katId) {
                this.selectedKategoriId = String(katId);
                if (this.selectedItem && String(this.selectedItem.kategori_id) !== String(katId)) {
                    this.selectedItem = null;
                    this.itemSearch = '';
                }
                this.ensureValidUnits(true);
            },

            openItemDropdown() {
                this.showItemDropdown = true;
            },
            onItemSearch() {
                this.showItemDropdown = true;
            },
            selectItem(it) {
                this.selectedItem = it;
                this.isNewItem = false;
                this.itemSearch = it.nama;
                this.showItemDropdown = false;
                if (it.kategori_id) {
                    this.selectedKategoriId = String(it.kategori_id);
                }
                this.ensureValidUnits(true);
                const prodKeys = Object.keys(this.activeConfig.satuan_produksi_options || {});
                if (it.satuan_standar && prodKeys.includes(it.satuan_standar)) {
                    this.satuanProduksi = it.satuan_standar;
                } else {
                    this.satuanProduksi = this.activeConfig.satuan_produksi_default || it.satuan_standar || 'kg';
                }
            },
            startNewItem() {
                this.isNewItem = true;
                this.selectedItem = null;
                this.newItemNama = (this.itemSearch || '').trim();
                this.showItemDropdown = false;
                this.ensureValidUnits(true);
            },
            cancelNewItem() {
                this.isNewItem = false;
                this.newItemNama = '';
                this.itemSearch = '';
            },
            resetItem() {
                this.selectedItem = null;
                this.isNewItem = false;
                this.itemSearch = '';
                this.showItemDropdown = true;
            },

            addProducerRow() {
                this.producerRows.push(makeRow());
            },
            removeProducerRow(idx) {
                if (this.producerRows.length > 1) {
                    this.producerRows.splice(idx, 1);
                }
            },
            matchProducerInfo(row) {
                const nameLower = (row.nama_produsen || '').trim().toLowerCase();
                if (!nameLower) {
                    row.petani_id = '';
                    return;
                }
                const found = this.allPetani.find(p => p.nama_lengkap.trim().toLowerCase() === nameLower);
                if (found) {
                    row.petani_id = found.id;
                    row.nomor_hp = found.nomor_hp || '';
                    row.alamat = found.alamat || '';
                    row.rt = found.rt || '';
                    row.rw = found.rw || '';
                } else {
                    row.petani_id = '';
                }
            },
            onRowVolumeChange(row) {
                const v = parseFloat(row.estimasi_volume_panen);
                const h = parseFloat(row.harga_satuan);
                const t = parseFloat(row.total_nilai);
                if (!isNaN(v) && v > 0) {
                    if (!isNaN(h) && h > 0) row.total_nilai = String(Math.round(v * h));
                    else if (!isNaN(t) && t > 0) row.harga_satuan = String(Math.round(t / v));
                }
            },
            onRowHargaSatuanChange(row) {
                const v = parseFloat(row.estimasi_volume_panen);
                const h = parseFloat(row.harga_satuan);
                if (!isNaN(v) && v > 0 && !isNaN(h) && h >= 0) {
                    row.total_nilai = String(Math.round(v * h));
                } else if (!row.harga_satuan) {
                    row.total_nilai = '';
                }
            },
            onRowTotalNilaiChange(row) {
                const v = parseFloat(row.estimasi_volume_panen);
                const t = parseFloat(row.total_nilai);
                if (!isNaN(v) && v > 0 && !isNaN(t) && t >= 0) {
                    row.harga_satuan = String(Math.round(t / v));
                } else if (!row.total_nilai) {
                    row.harga_satuan = '';
                }
            },
            onEditVolumeChange() {
                const v = parseFloat(this.volume);
                const h = parseFloat(this.hargaSatuan);
                const t = parseFloat(this.totalNilai);
                if (!isNaN(v) && v > 0) {
                    if (!isNaN(h) && h > 0) this.totalNilai = String(Math.round(v * h));
                    else if (!isNaN(t) && t > 0) this.hargaSatuan = String(Math.round(t / v));
                }
            },
            onEditHargaSatuanChange() {
                const v = parseFloat(this.volume);
                const h = parseFloat(this.hargaSatuan);
                if (!isNaN(v) && v > 0 && !isNaN(h) && h >= 0) {
                    this.totalNilai = String(Math.round(v * h));
                } else if (!this.hargaSatuan) {
                    this.totalNilai = '';
                }
            },
            onEditTotalNilaiChange() {
                const v = parseFloat(this.volume);
                const t = parseFloat(this.totalNilai);
                if (!isNaN(v) && v > 0 && !isNaN(t) && t >= 0) {
                    this.hargaSatuan = String(Math.round(t / v));
                } else if (!this.totalNilai) {
                    this.hargaSatuan = '';
                }
            },
        };
    }
</script>
