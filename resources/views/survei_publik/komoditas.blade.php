<x-layouts.survei-publik :title="$title" :desa="$desa" :sesi="$sesi">

    @php
        $kategoriJson = $kategoriList->map(fn ($k) => [
            'id' => (string) $k->id,
            'nama' => $k->nama,
            'kode' => $k->kode,
            'profil' => \App\Support\KomoditasHelper::detectKategoriProfil($k->kode, $k->nama),
        ])->values();

        $itemJson = $itemList->map(function ($it) {
            $katKode = $it->masterKomoditas?->kategori?->kode;
            $katNama = $it->masterKomoditas?->kategori?->nama ?? 'Pertanian';
            $profil = \App\Support\KomoditasHelper::detectKategoriProfil($katKode, $katNama);
            $satuanBaku = \App\Support\KomoditasHelper::satuanUntukKategori($katKode, $katNama);

            return [
                'id' => (string) $it->id,
                'nama' => $it->nama,
                'master_nama' => $it->masterKomoditas?->nama ?? '-',
                'kategori_id' => (string) ($it->masterKomoditas?->id_kategori ?? ''),
                'kategori_nama' => $katNama,
                'profil' => $profil,
                'satuan_standar' => $satuanBaku,
            ];
        })->values();

        $presetItems = $pertanyaans->map(function ($p) {
            $it = $p->item;
            if (! $it) {
                return null;
            }
            $katKode = $it->masterKomoditas?->kategori?->kode;
            $katNama = $it->masterKomoditas?->kategori?->nama ?? 'Pertanian';
            $profil = \App\Support\KomoditasHelper::detectKategoriProfil($katKode, $katNama);
            $satuanBaku = \App\Support\KomoditasHelper::satuanUntukKategori($katKode, $katNama);

            return [
                'id' => (string) $it->id,
                'nama' => $it->nama,
                'master_nama' => $it->masterKomoditas?->nama ?? '-',
                'kategori_id' => (string) ($it->masterKomoditas?->id_kategori ?? ''),
                'kategori_nama' => $katNama,
                'profil' => $profil,
                'satuan_standar' => $satuanBaku,
                'teks_pertanyaan' => $p->teks_pertanyaan,
            ];
        })->filter()->values();

        $petaniJson = ($petaniList ?? collect())->map(fn ($pt) => [
            'id' => (string) $pt->id,
            'nama_lengkap' => $pt->nama_lengkap,
            'nomor_hp' => $pt->nomor_hp ?: '',
            'alamat' => $pt->alamat ?: '',
            'rt' => $pt->rt ?: '',
            'rw' => $pt->rw ?: '',
        ])->values();

        $oldEntri = old('entri', []);
    @endphp

    @if($errors->any())
        <div class="mb-5 rounded-xl bg-red-50 border border-red-200 p-4 text-xs text-red-800 shadow-xs space-y-1">
            <p class="font-semibold">Mohon periksa kembali isian berikut:</p>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-paper-200 border-t-4 border-t-ink-950 shadow-xs">
        <div class="px-4 py-4 sm:px-7 sm:py-5 border-b border-paper-200 bg-paper-50/60 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="min-w-0">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-semibold mb-1">
                    Survei Tingkat Desa
                </span>
                <div class="flex flex-col sm:flex-row sm:items-center gap-2 mt-0.5">
                    <h1 class="text-base sm:text-lg font-sans font-bold text-ink-900 leading-snug">
                        Pendataan Komoditas {{ $desa?->nama ?? 'Desa' }}
                    </h1>
                    <x-tts-button
                        class="self-start sm:self-auto"
                        :text="'Pendataan Komoditas ' . ($desa?->nama ?? 'Desa') . '. Pilih jenis komoditas desa, lalu catat siapa yang mengusahakan atau memproduksi beserta jumlah hasil panen atau produksinya.'"
                        label="Bacakan Panduan"
                    />
                </div>
                <p class="text-xs text-paper-500 mt-0.5">
                    Pilih jenis komoditas desa, lalu catat siapa yang mengusahakan/memproduksi beserta jumlah hasil panen atau produksinya.
                </p>
            </div>
            <div class="shrink-0 sm:text-right">
                <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-white border border-paper-200 text-xs font-medium text-ink-800 shadow-2xs">
                    {{ $desa?->nama ?? '-' }}
                </span>
                <p class="text-[11px] text-paper-500 mt-1">
                    Kec. {{ $desa?->parent?->nama ?? 'Juwana' }}, Kab. {{ $desa?->parent?->parent?->nama ?? 'Pati' }}
                </p>
            </div>
        </div>

        <form action="{{ route('survei-publik.komoditas.store', $sesi->token_komoditas) }}" method="POST"
              x-data="surveiKomoditasDesaForm()"
              @submit="distributeQuickRows(true)">
            @csrf

            <datalist id="publik-petani-list">
                @foreach(($petaniList ?? collect()) as $pt)
                    <option value="{{ $pt->nama_lengkap }}"></option>
                @endforeach
            </datalist>

            <div class="p-4 sm:p-7 space-y-6">
                @if($sesi->catatan)
                    <div class="p-3 sm:p-3.5 rounded-xl bg-paper-50 border border-paper-200 text-xs text-ink-800 leading-relaxed flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                        <div class="min-w-0"><strong class="font-semibold">Catatan:</strong> {{ $sesi->catatan }}</div>
                        <x-tts-button class="self-start sm:self-auto" :text="'Catatan: ' . $sesi->catatan" label="Dengar" />
                    </div>
                @endif

                {{-- Mode Input Cepat per Orang (Tampung Dulu -> Sebar Otomatis ke Komoditas) --}}
                <div class="rounded-2xl border border-padi-500/40 bg-padi-100/35 p-4 sm:p-5 space-y-3.5">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2 py-0.5 rounded bg-padi-500 text-ink-950 text-[10px] font-bold uppercase tracking-wider">
                                    Input Cepat
                                </span>
                                <h2 class="text-xs sm:text-sm font-sans font-bold text-ink-900">
                                    Catat per Orang, Sebar ke Komoditas
                                </h2>
                            </div>
                            <p class="text-[11px] text-paper-600 mt-0.5">
                                Isi orang &amp; komoditasnya, lalu klik <strong>Sebar ke Komoditas</strong>.
                            </p>
                        </div>
                        <button type="button" @click="showQuickMode = !showQuickMode"
                                class="self-start sm:self-auto px-3 py-1.5 rounded-lg border border-paper-300 bg-white hover:bg-paper-50 text-xs font-semibold text-ink-900 cursor-pointer shrink-0">
                            <span x-text="showQuickMode ? 'Sembunyikan' : 'Buka Input Cepat'"></span>
                        </button>
                    </div>

                    <div x-show="quickNotice" x-cloak
                         class="rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-900 flex items-center justify-between gap-2">
                        <span x-text="quickNotice"></span>
                        <button type="button" @click="quickNotice = ''" class="text-emerald-700 hover:text-emerald-950 font-bold cursor-pointer">&times;</button>
                    </div>

                    <div x-show="showQuickMode" x-cloak class="space-y-3 pt-2 border-t border-padi-500/20">
                        <template x-for="(qRow, qIdx) in quickRows" :key="qRow.uid">
                            <div class="p-3 sm:p-3.5 rounded-xl border border-paper-300 bg-white space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-mono font-semibold text-paper-600" x-text="'Catatan #' + (qIdx + 1)"></span>
                                    <button type="button" x-show="quickRows.length > 1" @click="removeQuickRow(qIdx)"
                                            class="text-[11px] text-red-600 hover:underline font-medium cursor-pointer">
                                        Hapus Baris
                                    </button>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                                    <div class="sm:col-span-6">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">Nama Petani / Produsen</label>
                                        <div x-data="speechInput('')" class="relative flex items-center">
                                            <input type="text" x-ref="inputField" x-model="qRow.nama_lengkap"
                                                   @input="autoFillPetani(qRow)" @change="autoFillPetani(qRow)"
                                                   list="publik-petani-list"
                                                   placeholder="Contoh: Pak Eko"
                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                            <x-speech-mic />
                                        </div>
                                    </div>

                                    <div class="sm:col-span-6 relative" @click.outside="qRow.showDropdown = false">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">Komoditas yang Dihasilkan</label>
                                        <template x-if="qRow.selectedItem && !qRow.isNewItem">
                                            <div class="h-9 px-2.5 rounded-lg border border-emerald-300 bg-emerald-50/50 flex items-center justify-between gap-2">
                                                <span class="text-xs font-semibold text-ink-900 truncate" x-text="qRow.selectedItem.nama + ' (' + qRow.satuan + ')'"></span>
                                                <button type="button" @click="resetQuickItem(qRow)" class="text-[11px] text-paper-600 hover:text-ink-900 underline cursor-pointer shrink-0">Ganti</button>
                                            </div>
                                        </template>
                                        <div x-show="!qRow.selectedItem && !qRow.isNewItem" class="relative">
                                            <div x-data="speechInput('')" class="relative flex items-center">
                                                <input type="text" x-ref="inputField" x-model="qRow.searchTerm"
                                                       @focus="qRow.showDropdown = true" @input="qRow.showDropdown = true"
                                                       placeholder="Cari / ketik komoditas..."
                                                       class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                                <x-speech-mic />
                                            </div>
                                            <div x-show="qRow.showDropdown" x-cloak
                                                 class="absolute z-30 left-0 right-0 mt-1 max-h-52 overflow-y-auto bg-white rounded-xl border border-paper-300 shadow-lg divide-y divide-paper-100">
                                                <template x-for="it in filterItems(qRow.searchTerm)" :key="it.id">
                                                    <button type="button" @mousedown.prevent="selectQuickItem(qRow, it)"
                                                            class="w-full text-left px-3 py-2 hover:bg-paper-50 flex items-center justify-between gap-2 cursor-pointer">
                                                        <span class="text-xs font-semibold text-ink-900 truncate" x-text="it.nama"></span>
                                                        <span class="text-[10px] font-mono text-paper-500 bg-paper-100 px-1.5 py-0.5 rounded shrink-0" x-text="it.satuan_standar"></span>
                                                    </button>
                                                </template>
                                                <button type="button" @mousedown.prevent="startQuickNewItem(qRow)"
                                                        class="w-full text-left px-3 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-950 text-xs font-semibold cursor-pointer">
                                                    + Komoditas Baru: <span x-text="qRow.searchTerm.trim() || 'Baru'"></span>
                                                </button>
                                            </div>
                                        </div>
                                        <div x-show="qRow.isNewItem" x-cloak class="flex flex-wrap sm:flex-nowrap items-center gap-1.5">
                                            <select x-model="qRow.kategoriId" @change="onQuickKategoriChange(qRow)"
                                                    class="h-9 rounded-lg border border-paper-300 bg-white px-2 text-[11px] text-ink-900">
                                                <template x-for="kat in allKategori" :key="kat.id">
                                                    <option :value="kat.id" x-text="kat.nama" :selected="kat.id === String(qRow.kategoriId)"></option>
                                                </template>
                                            </select>
                                            <div x-data="speechInput('')" class="relative flex items-center flex-1 min-w-[120px]">
                                                <input type="text" x-ref="inputField" x-model="qRow.newItemNama" placeholder="Nama baru..."
                                                       class="w-full h-9 rounded-lg border border-emerald-300 bg-white pl-2 pr-8 text-xs text-ink-900">
                                                <x-speech-mic />
                                            </div>
                                            <button type="button" @click="resetQuickItem(qRow)" class="text-xs text-paper-500 hover:text-ink-900 px-1 cursor-pointer">&times;</button>
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                                    <div class="sm:col-span-4">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">No. HP</label>
                                        <div x-data="speechInput('')" class="relative flex items-center">
                                            <input type="tel" x-ref="inputField" x-model="qRow.nomor_hp" placeholder="0812..."
                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                            <x-speech-mic />
                                        </div>
                                    </div>
                                    <div class="sm:col-span-4">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">Alamat</label>
                                        <div x-data="speechInput('')" class="relative flex items-center">
                                            <input type="text" x-ref="inputField" x-model="qRow.alamat" placeholder="Dusun / Jalan..."
                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                            <x-speech-mic />
                                        </div>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">RT</label>
                                        <div x-data="speechInput('RT')" class="relative flex items-center">
                                            <input type="text" maxlength="10" x-ref="inputField" x-model="qRow.rt" placeholder="01"
                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                            <x-speech-mic />
                                        </div>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">RW</label>
                                        <div x-data="speechInput('RW')" class="relative flex items-center">
                                            <input type="text" maxlength="10" x-ref="inputField" x-model="qRow.rw" placeholder="02"
                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                            <x-speech-mic />
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                                    <div class="sm:col-span-5">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">
                                            Hasil (<span class="font-mono" x-text="qRow.satuan"></span>)
                                        </label>
                                        <div x-data="speechInput('')" class="relative flex items-center">
                                            <input type="number" step="0.01" min="0" x-ref="inputField"
                                                   x-model="qRow.estimasi_volume_panen" @input="onProdVolumeChange(qRow)"
                                                   placeholder="0"
                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                            <x-speech-mic />
                                        </div>
                                    </div>
                                    <div class="sm:col-span-7">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">Periode Produksi</label>
                                        <div class="flex items-center gap-1.5">
                                            <select x-model="qRow.periodePanen"
                                                    class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                                @foreach(\App\Support\KomoditasHelper::PERIODE_PRODUKSI_OPTIONS as $pr)
                                                    <option value="{{ $pr }}">{{ $pr }}</option>
                                                @endforeach
                                            </select>
                                            <div x-show="qRow.periodePanen === 'Tahunan'" x-cloak class="flex items-center gap-1 shrink-0">
                                                <input type="number" min="1" max="50" step="1" x-model="qRow.intervalTahun"
                                                       class="w-16 h-9 rounded-lg border border-paper-300 bg-white px-1.5 text-xs font-mono text-center text-ink-900">
                                                <span class="text-[11px] text-paper-600">Thn</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pt-1">
                            <button type="button" @click="addQuickRow()"
                                    class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg border border-paper-300 bg-white hover:bg-paper-50 text-xs font-semibold text-ink-900 cursor-pointer">
                                + Tambah Orang ke Penampungan
                            </button>
                            <button type="button" @click="distributeQuickRows(false)"
                                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold shadow-xs cursor-pointer">
                                Sebar &amp; Kelompokkan ke Komoditas (<span x-text="readyQuickCount()"></span>)
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Daftar Blok Komoditas Desa --}}
                <div class="space-y-4" data-tts-section>
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <h2 class="text-xs font-semibold text-ink-900 uppercase tracking-wider">1. Daftar Komoditas &amp; Hasil Produksi Desa</h2>
                        <x-tts-button class="self-start sm:self-auto" :guided="true" text="Bagian satu, pilih komoditas desa, lalu isi nama produsen, nomor HP, alamat, RT, RW, jumlah hasil panen atau produksi, serta harga." label="Dengar Bagian 1" />
                    </div>
                    <div class="space-y-5">
                    <template x-for="(block, bIdx) in blocks" :key="block.uid">
                        <div class="rounded-2xl border border-paper-300 bg-paper-50/40 p-4 sm:p-5 space-y-4">
                            {{-- Header Blok Komoditas --}}
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-paper-200">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded bg-ink-900 text-white font-mono text-[11px] font-semibold" x-text="'Komoditas #' + (bIdx + 1)"></span>
                                    <span class="text-xs font-semibold text-emerald-800" x-text="getConfig(block).badge"></span>
                                </div>
                                <button type="button" x-show="blocks.length > 1" @click="removeBlock(bIdx)"
                                        class="text-xs text-red-600 hover:underline font-medium cursor-pointer">
                                    Hapus Komoditas
                                </button>
                            </div>

                            {{-- Pilih Komoditas Terdaftar atau Tambah Baru --}}
                            <div class="space-y-3">
                                <template x-if="block.selectedItem && !block.isNewItem">
                                    <div class="p-3 bg-white border border-paper-300 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-sm font-bold text-ink-900" x-text="block.selectedItem.nama"></span>
                                                <span class="px-2 py-0.5 rounded text-[10px] bg-paper-100 text-ink-800 font-medium" x-text="block.selectedItem.kategori_nama"></span>
                                            </div>
                                        </div>
                                        <button type="button" @click="resetBlockItem(block)"
                                                class="px-3 py-1.5 rounded-lg border border-paper-300 bg-paper-50 text-xs font-medium text-paper-700 hover:bg-paper-100 cursor-pointer shrink-0">
                                            Ganti Komoditas
                                        </button>
                                    </div>
                                </template>

                                <div x-show="!block.selectedItem && !block.isNewItem" class="relative" @click.outside="block.showDropdown = false" data-tts-step data-tts-prompt="Pilih atau sebutkan nama komoditas desa.">
                                    <label class="block text-xs font-medium text-paper-700 mb-1">
                                        Nama Komoditas Desa <span class="text-red-500">*</span>
                                    </label>
                                    <div x-data="speechInput('')" class="relative flex items-center">
                                        <input type="text" x-ref="inputField" x-model="block.searchTerm"
                                               @focus="block.showDropdown = true"
                                               @input="block.showDropdown = true"
                                               placeholder="Ketik atau pilih komoditas (mis. Bebek Madura, Padi, Jagung, Ikan Lele)..."
                                               class="w-full h-10 rounded-lg border border-paper-300 bg-white pl-3 pr-10 text-sm text-ink-900 focus:border-ink-800 focus:outline-none">
                                        <x-speech-mic />
                                    </div>

                                    <div x-show="block.showDropdown" x-cloak
                                         class="absolute z-30 left-0 right-0 mt-1 max-h-60 overflow-y-auto bg-white rounded-xl border border-paper-300 shadow-lg divide-y divide-paper-100">
                                        <template x-for="it in filterItems(block.searchTerm)" :key="it.id">
                                            <button type="button" @mousedown.prevent="selectItem(block, it)"
                                                    class="w-full text-left px-4 py-2.5 hover:bg-paper-50 transition flex items-center justify-between gap-2 cursor-pointer">
                                                <div class="min-w-0">
                                                    <p class="text-xs font-semibold text-ink-900 truncate" x-text="it.nama"></p>
                                                    <p class="text-[11px] text-paper-500 truncate" x-text="it.kategori_nama + ' · ' + it.master_nama"></p>
                                                </div>
                                                <span class="text-[10px] font-mono text-paper-500 bg-paper-100 px-2 py-0.5 rounded shrink-0" x-text="it.satuan_standar"></span>
                                            </button>
                                        </template>

                                        <button type="button" @mousedown.prevent="startNewItem(block)"
                                                class="w-full text-left px-4 py-2.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-950 transition flex items-center gap-2 border-t border-paper-200 cursor-pointer">
                                            <svg class="w-4 h-4 text-emerald-700 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                            <span class="text-xs font-semibold">
                                                Tambah Komoditas Baru: <strong x-text="block.searchTerm.trim() ? '&quot;' + block.searchTerm.trim() + '&quot;' : 'Komoditas Baru'"></strong>
                                            </span>
                                        </button>
                                    </div>
                                </div>

                                {{-- Input Cepat Komoditas Baru --}}
                                <div x-show="block.isNewItem" x-cloak class="p-3.5 rounded-xl border border-emerald-200 bg-white space-y-3">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-semibold text-ink-900">Komoditas Baru</span>
                                        <button type="button" @click="cancelNewItem(block)" class="text-xs text-paper-500 hover:text-ink-900 hover:underline cursor-pointer">
                                            Pilih dari Daftar
                                        </button>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-xs font-medium text-paper-700 mb-1">Kategori <span class="text-red-500">*</span></label>
                                            <select :name="'entri[' + bIdx + '][new_item_kategori_id]'" x-model="block.kategoriId" @change="onKategoriChange(block)"
                                                    class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                                <template x-for="kat in allKategori" :key="kat.id">
                                                    <option :value="kat.id" x-text="kat.nama" :selected="kat.id === String(block.kategoriId)"></option>
                                                </template>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-paper-700 mb-1">Nama Komoditas <span class="text-red-500">*</span></label>
                                            <div x-data="speechInput('')" class="relative flex items-center">
                                                <input type="text" x-ref="inputField" :name="'entri[' + bIdx + '][new_item_nama]'" x-model="block.newItemNama"
                                                       placeholder="Contoh: Bebek Madura, Padi, Jagung"
                                                       class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-3 pr-9 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                                <x-speech-mic />
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <input type="hidden" :name="'entri[' + bIdx + '][item_komoditas_id]'" :value="block.isNewItem ? '' : (block.selectedItem ? block.selectedItem.id : '')">

                                {{-- Satuan & Periode untuk Komoditas Ini --}}
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1" x-text="getConfig(block).profil === 'ekraf' ? 'Satuan Produksi' : 'Satuan'"></label>
                                        <input type="hidden" :name="'entri[' + bIdx + '][satuan]'" :value="block.satuan">
                                        <div class="w-full h-9 rounded-lg border border-paper-200 bg-paper-100/80 px-3 flex items-center justify-between text-xs text-ink-800 font-mono">
                                            <span class="font-semibold" x-text="block.satuan"></span>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">Periode Produksi</label>
                                        <div class="flex items-center gap-2">
                                            <select :name="'entri[' + bIdx + '][periode_panen]'" x-model="block.periodePanen"
                                                    class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                                @foreach(\App\Support\KomoditasHelper::PERIODE_PRODUKSI_OPTIONS as $pr)
                                                    <option value="{{ $pr }}">{{ $pr }}</option>
                                                @endforeach
                                            </select>
                                            <div x-show="block.periodePanen === 'Tahunan'" x-cloak class="flex items-center gap-1.5 shrink-0">
                                                <span class="text-[11px] text-paper-600">Tiap</span>
                                                <input type="number" min="1" max="50" step="1"
                                                       :name="'entri[' + bIdx + '][interval_tahun]'"
                                                       x-model="block.intervalTahun"
                                                       class="w-16 h-9 rounded-lg border border-paper-300 bg-white px-2 text-xs font-mono text-ink-900 text-center focus:border-ink-800 focus:outline-none">
                                                <span class="text-[11px] text-paper-600">Thn</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Daftar Produsen untuk Komoditas Ini --}}
                            <div class="pt-3 border-t border-paper-200 space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <p class="text-xs font-semibold text-ink-900" x-show="block.teksPertanyaan" x-text="block.teksPertanyaan"></p>
                                        <p class="text-xs font-semibold text-ink-900" x-show="!block.teksPertanyaan">
                                            Siapa saja <span x-text="getConfig(block).profil === 'peternakan' ? 'peternaknya' : (getConfig(block).profil === 'ekraf' ? 'pelaku usahanya' : 'petani / produsennya')"></span> &amp; berapa <span x-text="getConfig(block).profil === 'ekraf' ? 'jumlah produksinya' : 'jumlah panennya'"></span>?
                                        </p>
                                    </div>
                                    <button type="button" @click="addProducer(block)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-900 border border-emerald-300 text-[11px] font-semibold cursor-pointer shrink-0">
                                        + Tambah Orang
                                    </button>
                                </div>

                                <template x-for="(p, pIdx) in block.produsen" :key="p.uid">
                                    <div class="p-3 rounded-xl border border-paper-200 bg-white space-y-2.5">
                                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                                            <div class="sm:col-span-6" data-tts-step data-tts-prompt="Sebutkan nama petani atau pelaku usaha.">
                                                <label class="block text-[11px] font-medium text-paper-700 mb-1">
                                                    <span x-text="getConfig(block).produsen_label"></span> <span class="text-red-500">*</span>
                                                </label>
                                                <div x-data="speechInput('')" class="relative flex items-center">
                                                    <input type="text" x-ref="inputField"
                                                           :name="'entri[' + bIdx + '][produsen][' + pIdx + '][nama_lengkap]'"
                                                           x-model="p.nama_lengkap"
                                                           @input="autoFillPetani(p)"
                                                           @change="autoFillPetani(p)"
                                                           list="publik-petani-list"
                                                           placeholder="Nama petani / pelaku usaha..."
                                                           class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                                    <x-speech-mic />
                                                </div>
                                            </div>
                                            <div class="sm:col-span-6" data-tts-step data-tts-prompt="Sebutkan nomor HP atau WhatsApp.">
                                                <label class="block text-[11px] font-medium text-paper-700 mb-1">No. Telepon / HP</label>
                                                <div x-data="speechInput('')" class="relative flex items-center">
                                                    <input type="tel" x-ref="inputField"
                                                           :name="'entri[' + bIdx + '][produsen][' + pIdx + '][nomor_hp]'"
                                                           x-model="p.nomor_hp"
                                                           placeholder="0812..."
                                                           class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                    <x-speech-mic />
                                                </div>
                                            </div>
                                        </div>

                                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                                            <div class="sm:col-span-6" data-tts-step data-tts-prompt="Sebutkan alamat atau dusun.">
                                                <label class="block text-[11px] font-medium text-paper-700 mb-1">Alamat</label>
                                                <div x-data="speechInput('')" class="relative flex items-center">
                                                    <input type="text" x-ref="inputField"
                                                           :name="'entri[' + bIdx + '][produsen][' + pIdx + '][alamat]'"
                                                           x-model="p.alamat"
                                                           placeholder="Jalan / Gang..."
                                                           class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                                    <x-speech-mic />
                                                </div>
                                            </div>
                                            <div class="sm:col-span-3">
                                                <label class="block text-[11px] font-medium text-paper-700 mb-1">RT</label>
                                                <div x-data="speechInput('RT')" class="relative flex items-center">
                                                    <input type="text" maxlength="10" x-ref="inputField"
                                                           :name="'entri[' + bIdx + '][produsen][' + pIdx + '][rt]'"
                                                           x-model="p.rt"
                                                           placeholder="01"
                                                           class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                    <x-speech-mic />
                                                </div>
                                            </div>
                                            <div class="sm:col-span-3">
                                                <label class="block text-[11px] font-medium text-paper-700 mb-1">RW</label>
                                                <div x-data="speechInput('RW')" class="relative flex items-center">
                                                    <input type="text" maxlength="10" x-ref="inputField"
                                                           :name="'entri[' + bIdx + '][produsen][' + pIdx + '][rw]'"
                                                           x-model="p.rw"
                                                           placeholder="02"
                                                           class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                    <x-speech-mic />
                                                </div>
                                            </div>
                                        </div>

                                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                                            <div class="sm:col-span-4" data-tts-step data-tts-prompt="Berapa jumlah hasil panen atau produksinya?">
                                                <label class="block text-[11px] font-medium text-paper-700 mb-1 truncate">
                                                    <span x-text="getConfig(block).profil === 'ekraf' ? 'Hasil Produksi' : 'Hasil Panen'"></span> (<span class="font-mono" x-text="block.satuan"></span>) <span class="text-red-500">*</span>
                                                </label>
                                                <div x-data="speechInput('')" class="relative flex items-center">
                                                    <input type="number" step="0.01" min="0" x-ref="inputField"
                                                           :name="'entri[' + bIdx + '][produsen][' + pIdx + '][estimasi_volume_panen]'"
                                                           x-model="p.estimasi_volume_panen"
                                                           @input="onProdVolumeChange(p)"
                                                           placeholder="0"
                                                           class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                    <x-speech-mic />
                                                </div>
                                            </div>
                                            <div class="sm:col-span-4" data-tts-step data-tts-prompt="Berapa harga satuannya?">
                                                <label class="block text-[11px] font-medium text-paper-700 mb-1 truncate">
                                                    Harga Satuan (Rp/<span class="font-mono" x-text="block.satuan"></span>)
                                                </label>
                                                <div x-data="speechInput('')" class="relative flex items-center">
                                                    <input type="number" step="1" min="0" x-ref="inputField"
                                                           :name="'entri[' + bIdx + '][produsen][' + pIdx + '][harga_satuan]'"
                                                           x-model="p.harga_satuan"
                                                           @input="onProdHargaSatuanChange(p)"
                                                           placeholder="Opsional"
                                                           class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                    <x-speech-mic />
                                                </div>
                                            </div>
                                            <div class="sm:col-span-4 flex items-end gap-1.5" data-tts-step data-tts-prompt="Berapa harga totalnya?">
                                                <div class="flex-1 min-w-0">
                                                    <label class="block text-[11px] font-medium text-paper-700 mb-1 truncate">Harga Total (Rp)</label>
                                                    <div x-data="speechInput('')" class="relative flex items-center">
                                                        <input type="number" step="1" min="0" x-ref="inputField"
                                                               :name="'entri[' + bIdx + '][produsen][' + pIdx + '][total_nilai]'"
                                                               x-model="p.total_nilai"
                                                               @input="onProdTotalNilaiChange(p)"
                                                               placeholder="Otomatis"
                                                               class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                        <x-speech-mic />
                                                    </div>
                                                </div>
                                                <button type="button" x-show="block.produsen.length > 1" @click="removeProducer(block, pIdx)"
                                                        title="Hapus baris"
                                                        class="h-9 px-2 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 text-xs font-bold cursor-pointer shrink-0">
                                                    &times;
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
                </div>

                <div>
                    <button type="button" @click="addBlock()"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl border-2 border-dashed border-paper-300 hover:border-ink-800 bg-paper-50/50 hover:bg-paper-100 text-ink-900 text-xs font-semibold transition cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        Tambah Komoditas Desa Lain
                    </button>
                </div>

                {{-- Seksi Pertanyaan Komoditas Spesifik (dari Daftar Pertanyaan Komoditas Admin) --}}
                <template x-if="specificBlocks.length > 0">
                    <div class="pt-5 border-t border-paper-200 space-y-4" data-tts-section>
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                            <div>
                                <span class="inline-flex items-center px-2 py-0.5 rounded bg-ink-900 text-white text-[10px] font-semibold uppercase tracking-wider">
                                    Pertanyaan Komoditas Spesifik
                                </span>
                                <h2 class="text-sm font-sans font-bold text-ink-900 mt-1.5">
                                    2. Daftar Pertanyaan Komoditas
                                </h2>
                                <p class="text-xs text-paper-500 mt-0.5">
                                    Catat siapa saja petani/pelaku usaha yang memproduksi komoditas spesifik berikut di desa (kosongkan jika tidak ada).
                                </p>
                            </div>
                            <x-tts-button class="self-start sm:self-auto" :guided="true" text="Bagian dua, daftar pertanyaan komoditas spesifik. Catat siapa saja produsen dan jumlah hasil produksinya." label="Dengar Bagian 2" />
                        </div>

                        <div class="space-y-4">
                            <template x-for="(sBlock, sIdx) in specificBlocks" :key="sBlock.uid">
                                <div class="rounded-2xl border border-emerald-200 bg-emerald-50/25 p-4 sm:p-5 space-y-4">
                                    <div class="flex flex-wrap items-start justify-between gap-2 pb-3 border-b border-emerald-200/70">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="px-2 py-0.5 rounded bg-emerald-800 text-white font-mono text-[11px] font-semibold" x-text="'Pertanyaan #' + (sIdx + 1)"></span>
                                                <span class="text-sm font-bold text-ink-900" x-text="sBlock.selectedItem.nama"></span>
                                                <span class="px-2 py-0.5 rounded text-[10px] bg-white border border-emerald-200 text-emerald-800 font-medium" x-text="sBlock.selectedItem.kategori_nama"></span>
                                            </div>
                                            <p class="text-xs font-semibold text-ink-900 mt-2" x-text="sBlock.teksPertanyaan"></p>
                                        </div>
                                        <span class="px-2.5 py-1 rounded-lg bg-white border border-paper-200 text-[11px] font-mono font-semibold text-ink-800 shrink-0"
                                              x-text="'Satuan: ' + sBlock.satuan"></span>
                                    </div>

                                    <input type="hidden" :name="'entri[' + (blocks.length + sIdx) + '][item_komoditas_id]'" :value="sBlock.selectedItem.id">
                                    <input type="hidden" :name="'entri[' + (blocks.length + sIdx) + '][satuan]'" :value="sBlock.satuan">

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-[11px] font-medium text-paper-700 mb-1" x-text="getConfig(sBlock).profil === 'ekraf' ? 'Satuan Produksi' : 'Satuan'"></label>
                                            <div class="w-full h-9 rounded-lg border border-paper-200 bg-paper-100/80 px-3 flex items-center text-xs text-ink-800 font-mono font-semibold"
                                                 x-text="sBlock.satuan"></div>
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-medium text-paper-700 mb-1">Periode Produksi</label>
                                            <div class="flex items-center gap-2">
                                                <select :name="'entri[' + (blocks.length + sIdx) + '][periode_panen]'" x-model="sBlock.periodePanen"
                                                        class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                                    @foreach(\App\Support\KomoditasHelper::PERIODE_PRODUKSI_OPTIONS as $pr)
                                                        <option value="{{ $pr }}">{{ $pr }}</option>
                                                    @endforeach
                                                </select>
                                                <div x-show="sBlock.periodePanen === 'Tahunan'" x-cloak class="flex items-center gap-1.5 shrink-0">
                                                    <span class="text-[11px] text-paper-600">Tiap</span>
                                                    <input type="number" min="1" max="50" step="1"
                                                           :name="'entri[' + (blocks.length + sIdx) + '][interval_tahun]'"
                                                           x-model="sBlock.intervalTahun"
                                                           class="w-16 h-9 rounded-lg border border-paper-300 bg-white px-2 text-xs font-mono text-ink-900 text-center focus:border-ink-800 focus:outline-none">
                                                    <span class="text-[11px] text-paper-600">Thn</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="space-y-2.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <p class="text-[11px] font-semibold uppercase tracking-wider text-paper-600">
                                                Daftar Produsen (<span x-text="sBlock.selectedItem.nama"></span>)
                                            </p>
                                            <button type="button" @click="addProducer(sBlock)"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-900 border border-emerald-300 text-[11px] font-semibold cursor-pointer shrink-0">
                                                + Tambah Orang
                                            </button>
                                        </div>

                                        <template x-for="(p, pIdx) in sBlock.produsen" :key="p.uid">
                                            <div class="p-3 rounded-xl border border-paper-200 bg-white space-y-2.5">
                                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                                                    <div class="sm:col-span-6" data-tts-step data-tts-prompt="Sebutkan nama petani atau pelaku usaha.">
                                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">
                                                            <span x-text="getConfig(sBlock).produsen_label"></span>
                                                        </label>
                                                        <div x-data="speechInput('')" class="relative flex items-center">
                                                            <input type="text" x-ref="inputField"
                                                                   :name="'entri[' + (blocks.length + sIdx) + '][produsen][' + pIdx + '][nama_lengkap]'"
                                                                   x-model="p.nama_lengkap"
                                                                   @input="autoFillPetani(p)"
                                                                   @change="autoFillPetani(p)"
                                                                   list="publik-petani-list"
                                                                   placeholder="Nama petani / pelaku usaha..."
                                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                                            <x-speech-mic />
                                                        </div>
                                                    </div>
                                                    <div class="sm:col-span-6" data-tts-step data-tts-prompt="Sebutkan nomor HP atau WhatsApp.">
                                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">No. Telepon / HP</label>
                                                        <div x-data="speechInput('')" class="relative flex items-center">
                                                            <input type="tel" x-ref="inputField"
                                                                   :name="'entri[' + (blocks.length + sIdx) + '][produsen][' + pIdx + '][nomor_hp]'"
                                                                   x-model="p.nomor_hp"
                                                                   placeholder="0812..."
                                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                            <x-speech-mic />
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                                                    <div class="sm:col-span-6" data-tts-step data-tts-prompt="Sebutkan alamat atau dusun.">
                                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">Alamat</label>
                                                        <div x-data="speechInput('')" class="relative flex items-center">
                                                            <input type="text" x-ref="inputField"
                                                                   :name="'entri[' + (blocks.length + sIdx) + '][produsen][' + pIdx + '][alamat]'"
                                                                   x-model="p.alamat"
                                                                   placeholder="Jalan / Gang..."
                                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                                            <x-speech-mic />
                                                        </div>
                                                    </div>
                                                    <div class="sm:col-span-3">
                                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">RT</label>
                                                        <div x-data="speechInput('RT')" class="relative flex items-center">
                                                            <input type="text" maxlength="10" x-ref="inputField"
                                                                   :name="'entri[' + (blocks.length + sIdx) + '][produsen][' + pIdx + '][rt]'"
                                                                   x-model="p.rt"
                                                                   placeholder="01"
                                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                            <x-speech-mic />
                                                        </div>
                                                    </div>
                                                    <div class="sm:col-span-3">
                                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">RW</label>
                                                        <div x-data="speechInput('RW')" class="relative flex items-center">
                                                            <input type="text" maxlength="10" x-ref="inputField"
                                                                   :name="'entri[' + (blocks.length + sIdx) + '][produsen][' + pIdx + '][rw]'"
                                                                   x-model="p.rw"
                                                                   placeholder="02"
                                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                            <x-speech-mic />
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                                                    <div class="sm:col-span-4" data-tts-step data-tts-prompt="Berapa jumlah hasil panen atau produksinya?">
                                                        <label class="block text-[11px] font-medium text-paper-700 mb-1 truncate">
                                                            <span x-text="getConfig(sBlock).profil === 'ekraf' ? 'Hasil Produksi' : 'Hasil Panen'"></span> (<span class="font-mono" x-text="sBlock.satuan"></span>)
                                                        </label>
                                                        <div x-data="speechInput('')" class="relative flex items-center">
                                                            <input type="number" step="0.01" min="0" x-ref="inputField"
                                                                   :name="'entri[' + (blocks.length + sIdx) + '][produsen][' + pIdx + '][estimasi_volume_panen]'"
                                                                   x-model="p.estimasi_volume_panen"
                                                                   @input="onProdVolumeChange(p)"
                                                                   placeholder="0"
                                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                            <x-speech-mic />
                                                        </div>
                                                    </div>
                                                    <div class="sm:col-span-4" data-tts-step data-tts-prompt="Berapa harga satuannya?">
                                                        <label class="block text-[11px] font-medium text-paper-700 mb-1 truncate">
                                                            Harga Satuan (Rp/<span class="font-mono" x-text="sBlock.satuan"></span>)
                                                        </label>
                                                        <div x-data="speechInput('')" class="relative flex items-center">
                                                            <input type="number" step="1" min="0" x-ref="inputField"
                                                                   :name="'entri[' + (blocks.length + sIdx) + '][produsen][' + pIdx + '][harga_satuan]'"
                                                                   x-model="p.harga_satuan"
                                                                   @input="onProdHargaSatuanChange(p)"
                                                                   placeholder="Opsional"
                                                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                            <x-speech-mic />
                                                        </div>
                                                    </div>
                                                    <div class="sm:col-span-4 flex items-end gap-1.5" data-tts-step data-tts-prompt="Berapa harga totalnya?">
                                                        <div class="flex-1 min-w-0">
                                                            <label class="block text-[11px] font-medium text-paper-700 mb-1 truncate">Harga Total (Rp)</label>
                                                            <div x-data="speechInput('')" class="relative flex items-center">
                                                                <input type="number" step="1" min="0" x-ref="inputField"
                                                                       :name="'entri[' + (blocks.length + sIdx) + '][produsen][' + pIdx + '][total_nilai]'"
                                                                       x-model="p.total_nilai"
                                                                       @input="onProdTotalNilaiChange(p)"
                                                                       placeholder="Otomatis"
                                                                       class="w-full h-9 rounded-lg border border-paper-300 bg-white pl-2.5 pr-9 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                                                                <x-speech-mic />
                                                            </div>
                                                        </div>
                                                        <button type="button" x-show="sBlock.produsen.length > 1" @click="removeProducer(sBlock, pIdx)"
                                                                title="Hapus baris"
                                                                class="h-9 px-2 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 text-xs font-bold cursor-pointer shrink-0">
                                                            &times;
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                @if(($pertanyaanCustom ?? collect())->isNotEmpty())
                    @include('survei_publik._custom_questions', ['pertanyaanCustom' => $pertanyaanCustom])
                @endif
                {{-- Pastikan engine speechInput() selalu termuat untuk seluruh input dinamis --}}
                <template x-if="false">
                    <x-speech-input name="_speech_engine_init" />
                </template>
            </div>

            <div class="px-4 sm:px-7 py-4 border-t border-paper-200 bg-paper-50/70 rounded-b-2xl flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <p class="text-xs text-paper-600">
                    Data langsung masuk ke rekapitulasi komoditas <strong>{{ $desa?->nama ?? 'Desa' }}</strong>.
                </p>
                <button type="submit"
                        class="w-full sm:w-auto px-6 py-2.5 rounded-xl bg-ink-900 hover:bg-ink-800 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                    Kirim Data Komoditas Desa
                </button>
            </div>
        </form>
    </div>

    <script>
        function surveiKomoditasDesaForm() {
            const allKategori = {{ Js::from($kategoriJson) }};
            const allItems = {{ Js::from($itemJson) }};
            const allPetani = {{ Js::from($petaniJson) }};
            const presetItems = {{ Js::from($presetItems) }};
            const configs = {{ Js::from($kategoriConfigs) }};
            const oldEntri = {{ Js::from($oldEntri) }};

            let uidSeed = 1;
            const makeProdusen = (p = {}) => ({
                uid: uidSeed++,
                nama_lengkap: p.nama_lengkap || '',
                nomor_hp: p.nomor_hp || '',
                alamat: p.alamat || '',
                rt: p.rt || '',
                rw: p.rw || '',
                estimasi_volume_panen: p.estimasi_volume_panen || '',
                harga_satuan: p.harga_satuan || '',
                total_nilai: p.total_nilai || '',
            });

            const makeBlock = (itemObj = null, oldBlock = null) => {
                const defaultKatId = itemObj?.kategori_id || oldBlock?.new_item_kategori_id || (allKategori[0]?.id ?? '');
                const katObj = allKategori.find(k => String(k.id) === String(defaultKatId));
                const profil = itemObj?.profil || katObj?.profil || 'pertanian';
                const satuanBaku = profil === 'ekraf' ? 'pcs' : 'kg';

                const prodRows = Array.isArray(oldBlock?.produsen) && oldBlock.produsen.length > 0
                    ? oldBlock.produsen.map(r => makeProdusen(r))
                    : [makeProdusen()];

                return {
                    uid: uidSeed++,
                    selectedItem: itemObj,
                    teksPertanyaan: itemObj?.teks_pertanyaan || '',
                    isNewItem: Boolean(!itemObj && oldBlock?.new_item_nama),
                    searchTerm: itemObj ? itemObj.nama : (oldBlock?.new_item_nama || ''),
                    showDropdown: false,
                    kategoriId: String(defaultKatId),
                    newItemNama: oldBlock?.new_item_nama || '',
                    satuan: satuanBaku,
                    periodePanen: oldBlock?.periode_panen || (profil === 'ekraf' ? 'Bulanan' : 'Per 3 Bulan'),
                    intervalTahun: oldBlock?.interval_tahun || '1',
                    produsen: prodRows,
                };
            };

            const presetIds = new Set(presetItems.map(pi => String(pi.id)));
            let initBlocks = [];
            let initSpecificBlocks = presetItems.map(pi => makeBlock(pi, null));

            if (Array.isArray(oldEntri) && oldEntri.length > 0) {
                const generalOld = [];
                const specificOldMap = new Map();
                oldEntri.forEach(ob => {
                    const obId = ob.item_komoditas_id ? String(ob.item_komoditas_id) : '';
                    if (obId && presetIds.has(obId) && !specificOldMap.has(obId)) {
                        specificOldMap.set(obId, ob);
                    } else {
                        generalOld.push(ob);
                    }
                });
                initBlocks = generalOld.length > 0
                    ? generalOld.map(ob => {
                        const matched = ob.item_komoditas_id ? allItems.find(it => it.id === String(ob.item_komoditas_id)) : null;
                        return makeBlock(matched || null, ob);
                    })
                    : [makeBlock(null, null)];
                initSpecificBlocks = presetItems.map(pi => makeBlock(pi, specificOldMap.get(String(pi.id)) || null));
            } else {
                initBlocks = [makeBlock(null, null)];
            }

            return {
                allKategori,
                allItems,
                allPetani,
                configs,
                blocks: initBlocks,
                specificBlocks: initSpecificBlocks,
                showQuickMode: true,
                quickNotice: '',
                quickRows: [
                    (() => {
                        const defaultKat = allKategori[0]?.id ? String(allKategori[0].id) : '';
                        return {
                            uid: uidSeed++,
                            nama_lengkap: '',
                            nomor_hp: '',
                            alamat: '',
                            rt: '',
                            rw: '',
                            selectedItem: null,
                            isNewItem: false,
                            searchTerm: '',
                            showDropdown: false,
                            kategoriId: defaultKat,
                            newItemNama: '',
                            satuan: 'kg',
                            periodePanen: 'Per 3 Bulan',
                            intervalTahun: '1',
                            estimasi_volume_panen: '',
                            harga_satuan: '',
                            total_nilai: '',
                        };
                    })(),
                ],

                makeEmptyQuickRow() {
                    const defaultKat = this.allKategori[0]?.id ? String(this.allKategori[0].id) : '';
                    return {
                        uid: uidSeed++,
                        nama_lengkap: '',
                        nomor_hp: '',
                        alamat: '',
                        rt: '',
                        rw: '',
                        selectedItem: null,
                        isNewItem: false,
                        searchTerm: '',
                        showDropdown: false,
                        kategoriId: defaultKat,
                        newItemNama: '',
                        satuan: 'kg',
                        periodePanen: 'Per 3 Bulan',
                        intervalTahun: '1',
                        estimasi_volume_panen: '',
                        harga_satuan: '',
                        total_nilai: '',
                    };
                },
                addQuickRow() {
                    this.quickRows.push(this.makeEmptyQuickRow());
                },
                removeQuickRow(idx) {
                    if (this.quickRows.length > 1) {
                        this.quickRows.splice(idx, 1);
                    }
                },
                selectQuickItem(qRow, it) {
                    qRow.selectedItem = it;
                    qRow.isNewItem = false;
                    qRow.searchTerm = it.nama;
                    qRow.kategoriId = String(it.kategori_id);
                    qRow.showDropdown = false;
                    qRow.satuan = it.profil === 'ekraf' ? 'pcs' : 'kg';
                    qRow.periodePanen = it.profil === 'ekraf' ? 'Bulanan' : 'Per 3 Bulan';
                },
                resetQuickItem(qRow) {
                    qRow.selectedItem = null;
                    qRow.isNewItem = false;
                    qRow.newItemNama = '';
                    qRow.searchTerm = '';
                    qRow.showDropdown = true;
                },
                startQuickNewItem(qRow) {
                    qRow.isNewItem = true;
                    qRow.selectedItem = null;
                    qRow.newItemNama = (qRow.searchTerm || '').trim();
                    qRow.showDropdown = false;
                    this.onQuickKategoriChange(qRow);
                },
                onQuickKategoriChange(qRow) {
                    const kat = this.allKategori.find(k => String(k.id) === String(qRow.kategoriId));
                    const isEkraf = kat?.profil === 'ekraf';
                    qRow.satuan = isEkraf ? 'pcs' : 'kg';
                    qRow.periodePanen = isEkraf ? 'Bulanan' : 'Per 3 Bulan';
                },
                readyQuickCount() {
                    return this.quickRows.filter(r =>
                        (r.nama_lengkap || '').trim() !== ''
                        && (r.selectedItem || (r.isNewItem && (r.newItemNama || '').trim() !== ''))
                    ).length;
                },
                distributeQuickRows(silent = false) {
                    const ready = [];
                    const remaining = [];
                    this.quickRows.forEach(r => {
                        const hasPerson = (r.nama_lengkap || '').trim() !== '';
                        const hasCommodity = Boolean(r.selectedItem || (r.isNewItem && (r.newItemNama || '').trim() !== ''));
                        if (hasPerson && hasCommodity) {
                            ready.push(r);
                        } else {
                            remaining.push(r);
                        }
                    });

                    if (ready.length === 0) {
                        if (!silent) {
                            this.quickNotice = 'Isi minimal nama produsen dan komoditasnya pada salah satu baris penampungan.';
                        }
                        return;
                    }

                    const touchedBlocks = new Set();
                    ready.forEach(r => {
                        let targetBlock = null;
                        if (r.selectedItem) {
                            targetBlock = this.specificBlocks.find(b => b.selectedItem && String(b.selectedItem.id) === String(r.selectedItem.id))
                                || this.blocks.find(b => !b.isNewItem && b.selectedItem && String(b.selectedItem.id) === String(r.selectedItem.id));
                        } else {
                            const newNameLower = (r.newItemNama || '').trim().toLowerCase();
                            targetBlock = this.blocks.find(b =>
                                b.isNewItem
                                && String(b.kategoriId) === String(r.kategoriId)
                                && (b.newItemNama || '').trim().toLowerCase() === newNameLower
                            );
                        }

                        if (!targetBlock) {
                            const emptyBlock = this.blocks.find(b =>
                                !b.selectedItem
                                && !b.isNewItem
                                && b.produsen.length === 1
                                && !(b.produsen[0].nama_lengkap || '').trim()
                                && !(b.produsen[0].estimasi_volume_panen || '').toString().trim()
                            );
                            if (emptyBlock) {
                                targetBlock = emptyBlock;
                            } else {
                                targetBlock = makeBlock(null, null);
                                this.blocks.push(targetBlock);
                            }

                            if (r.selectedItem) {
                                this.selectItem(targetBlock, r.selectedItem);
                            } else {
                                targetBlock.isNewItem = true;
                                targetBlock.selectedItem = null;
                                targetBlock.kategoriId = String(r.kategoriId);
                                targetBlock.newItemNama = (r.newItemNama || '').trim();
                                targetBlock.satuan = r.satuan;
                            }
                            targetBlock.periodePanen = r.periodePanen || targetBlock.periodePanen;
                            targetBlock.intervalTahun = r.intervalTahun || targetBlock.intervalTahun;
                        }

                        const prodData = makeProdusen(r);
                        if (
                            targetBlock.produsen.length === 1
                            && !(targetBlock.produsen[0].nama_lengkap || '').trim()
                            && !(targetBlock.produsen[0].estimasi_volume_panen || '').toString().trim()
                        ) {
                            targetBlock.produsen.splice(0, 1, prodData);
                        } else {
                            targetBlock.produsen.push(prodData);
                        }
                        touchedBlocks.add(targetBlock.uid);
                    });

                    this.quickRows = remaining.length > 0 ? remaining : [this.makeEmptyQuickRow()];
                    if (!silent) {
                        this.quickNotice = `Berhasil mengelompokkan ${ready.length} produsen ke ${touchedBlocks.size} komoditas di bawah.`;
                    }
                },

                getConfig(block) {
                    const kat = this.allKategori.find(k => String(k.id) === String(block.kategoriId));
                    const prof = (!block.isNewItem && block.selectedItem) ? block.selectedItem.profil : (kat?.profil || 'pertanian');
                    return this.configs[prof] || this.configs.pertanian;
                },
                getSatuanOptions(block) {
                    const opts = this.getConfig(block).satuan_produksi_options || { kg: 'kg (Kilogram)' };
                    const list = Object.entries(opts).map(([value, label]) => ({ value, label }));
                    if (block.satuan && !list.some(o => o.value === block.satuan)) {
                        list.unshift({ value: block.satuan, label: block.satuan });
                    }
                    return list;
                },
                filterItems(term) {
                    const q = (term || '').trim().toLowerCase();
                    if (!q) return this.allItems.slice(0, 20);
                    return this.allItems.filter(it =>
                        it.nama.toLowerCase().includes(q)
                        || it.master_nama.toLowerCase().includes(q)
                        || it.kategori_nama.toLowerCase().includes(q)
                    ).slice(0, 20);
                },
                selectItem(block, it) {
                    block.selectedItem = it;
                    block.teksPertanyaan = it.teks_pertanyaan || '';
                    block.isNewItem = false;
                    block.searchTerm = it.nama;
                    block.kategoriId = String(it.kategori_id);
                    block.showDropdown = false;
                    const isEkraf = this.getConfig(block).profil === 'ekraf';
                    block.satuan = isEkraf ? 'pcs' : 'kg';
                    block.periodePanen = isEkraf ? 'Bulanan' : 'Per 3 Bulan';
                },
                resetBlockItem(block) {
                    block.selectedItem = null;
                    block.teksPertanyaan = '';
                    block.isNewItem = false;
                    block.searchTerm = '';
                    block.showDropdown = true;
                },
                startNewItem(block) {
                    block.isNewItem = true;
                    block.selectedItem = null;
                    block.newItemNama = (block.searchTerm || '').trim();
                    block.showDropdown = false;
                    this.onKategoriChange(block);
                },
                cancelNewItem(block) {
                    block.isNewItem = false;
                    block.newItemNama = '';
                    block.searchTerm = '';
                },
                onKategoriChange(block) {
                    const isEkraf = this.getConfig(block).profil === 'ekraf';
                    block.satuan = isEkraf ? 'pcs' : 'kg';
                    block.periodePanen = isEkraf ? 'Bulanan' : 'Per 3 Bulan';
                },
                addBlock() {
                    this.blocks.push(makeBlock(null, null));
                },
                removeBlock(idx) {
                    if (this.blocks.length > 1) {
                        this.blocks.splice(idx, 1);
                    }
                },
                addProducer(block) {
                    block.produsen.push(makeProdusen());
                },
                removeProducer(block, pIdx) {
                    if (block.produsen.length > 1) {
                        block.produsen.splice(pIdx, 1);
                    }
                },
                autoFillPetani(p) {
                    const nameLower = (p.nama_lengkap || '').trim().toLowerCase();
                    if (!nameLower) return;
                    const found = this.allPetani.find(pt => pt.nama_lengkap.trim().toLowerCase() === nameLower);
                    if (found) {
                        p.nomor_hp = found.nomor_hp || '';
                        p.alamat = found.alamat || '';
                        p.rt = found.rt || '';
                        p.rw = found.rw || '';
                    }
                },
                onProdVolumeChange(p) {
                    const v = parseFloat(p.estimasi_volume_panen);
                    const h = parseFloat(p.harga_satuan);
                    const t = parseFloat(p.total_nilai);
                    if (!isNaN(v) && v > 0) {
                        if (!isNaN(h) && h > 0) p.total_nilai = String(Math.round(v * h));
                        else if (!isNaN(t) && t > 0) p.harga_satuan = String(Math.round(t / v));
                    }
                },
                onProdHargaSatuanChange(p) {
                    const v = parseFloat(p.estimasi_volume_panen);
                    const h = parseFloat(p.harga_satuan);
                    if (!isNaN(v) && v > 0 && !isNaN(h) && h >= 0) {
                        p.total_nilai = String(Math.round(v * h));
                    } else if (!p.harga_satuan) {
                        p.total_nilai = '';
                    }
                },
                onProdTotalNilaiChange(p) {
                    const v = parseFloat(p.estimasi_volume_panen);
                    const t = parseFloat(p.total_nilai);
                    if (!isNaN(v) && v > 0 && !isNaN(t) && t >= 0) {
                        p.harga_satuan = String(Math.round(t / v));
                    } else if (!p.total_nilai) {
                        p.harga_satuan = '';
                    }
                },
            };
        }
    </script>

</x-layouts.survei-publik>
