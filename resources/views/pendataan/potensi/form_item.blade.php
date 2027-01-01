<x-layouts.app :title="$title" eyebrow="Data Komoditas Desa">

    @php
        $isEdit = $item !== null;
        $kategoriJson = $kategoriList->map(fn ($k) => [
            'id' => (string) $k->id,
            'nama' => $k->nama,
            'kode' => $k->kode,
            'profil' => \App\Support\KomoditasHelper::detectKategoriProfil($k->kode, $k->nama),
        ])->values();

        $masterJson = $masterList->map(fn ($m) => [
            'id' => (string) $m->id,
            'nama' => $m->nama,
            'kategori_id' => (string) $m->id_kategori,
        ])->values();

        $initialKatId = (string) old('kategori_id', $prefillKategoriId ?: ($kategoriList->first()?->id ?? ''));
        $initialMasterId = (string) old('id_master_komoditas', $item?->id_master_komoditas ?? '');
        $initialSatuan = (string) old('satuan_standar', $item?->satuan_standar ?? 'kg');
    @endphp

    <div class="max-w-2xl mx-auto bg-white rounded-2xl border border-paper-200 shadow-xs"
         x-data="{
            kategoris: {{ Js::from($kategoriJson) }},
            masters: {{ Js::from($masterJson) }},
            configs: {{ Js::from($kategoriConfigs) }},
            kategoriId: '{{ $initialKatId }}',
            masterId: '{{ $initialMasterId }}',
            newMasterNama: '{{ old('new_master_nama', '') }}',
            showAdvancedMaster: {{ old('new_master_nama') ? 'true' : 'false' }},
            satuan: '{{ $initialSatuan }}',
            get activeKategori() {
                return this.kategoris.find(k => k.id === String(this.kategoriId)) || this.kategoris[0] || null;
            },
            get activeConfig() {
                const prof = this.activeKategori ? this.activeKategori.profil : 'pertanian';
                return this.configs[prof] || this.configs.pertanian;
            },
            get filteredMasters() {
                if (!this.kategoriId) return this.masters;
                return this.masters.filter(m => m.kategori_id === String(this.kategoriId));
            },
            onKategoriChange() {
                const validMaster = this.filteredMasters.find(m => m.id === String(this.masterId));
                if (!validMaster) {
                    this.masterId = '';
                }
                this.satuan = this.activeConfig.profil === 'ekraf' ? 'pcs' : 'kg';
            }
         }">

        <div class="px-5 sm:px-7 py-4 sm:py-5 border-b border-paper-200 bg-paper-50/50 rounded-t-2xl flex items-center justify-between gap-3">
            <div>
                <a href="{{ $isEdit ? route('pendataan.komoditas.show', $item) : route('pendataan.komoditas.index') }}"
                   class="text-xs text-paper-500 hover:text-ink-900 inline-flex items-center gap-1 font-medium">
                    &larr; Kembali
                </a>
                <h2 class="text-base sm:text-lg font-sans font-semibold text-ink-900 mt-1">
                    {{ $isEdit ? 'Ubah Informasi Komoditas' : 'Tambah Komoditas Baru' }}
                </h2>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-white border border-paper-200 text-xs font-medium text-ink-800">
                {{ $desaAktif?->nama ?? 'Desa' }}
            </span>
        </div>

        <form action="{{ $isEdit ? route('pendataan.komoditas.update-item', $item) : route('pendataan.komoditas.store-item') }}" method="POST">
            @csrf
            @if($isEdit)
                @method('PUT')
            @endif

            <div class="p-5 sm:p-7 space-y-5">
                @if($errors->any())
                    <div class="rounded-xl bg-red-50 border border-red-200 p-3.5 text-xs text-red-800 space-y-1">
                        @foreach($errors->all() as $err)
                            <p>&bull; {{ $err }}</p>
                        @endforeach
                    </div>
                @endif

                {{-- 1. Kategori Komoditas --}}
                <div>
                    <label class="block text-xs font-medium text-paper-700 mb-1.5">
                        Kategori Komoditas <span class="text-red-500">*</span>
                    </label>
                    <select name="kategori_id" x-model="kategoriId" @change="onKategoriChange()" required
                            class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm text-ink-900 focus:border-ink-800 focus:outline-none">
                        @foreach($kategoriList as $kat)
                            <option value="{{ $kat->id }}">{{ $kat->nama }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- 2. Nama Komoditas --}}
                <div>
                    <x-speech-input
                        name="nama"
                        label="Nama Komoditas"
                        :required="true"
                        :value="old('nama', $item?->nama ?? '')"
                        placeholder="Contoh: Bebek Madura, Padi Inpari 32, Jagung Hibrida"
                    />
                </div>

                {{-- 3. Satuan Produksi Default & Kelompok Opsional --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1.5">
                            Satuan Produksi Utama (Otomatis)
                        </label>
                        <input type="hidden" name="satuan_standar" :value="satuan">
                        <div class="w-full h-10 rounded-lg border border-paper-200 bg-paper-100/80 px-3 flex items-center text-xs font-mono font-semibold text-ink-800">
                            <span x-text="satuan"></span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1.5">
                            Kelompok Komoditas <span class="text-paper-400 font-normal">(Otomatis bila dikosongkan)</span>
                        </label>
                        <div x-show="!showAdvancedMaster">
                            <select name="id_master_komoditas" x-model="masterId"
                                    class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm text-ink-900 focus:border-ink-800 focus:outline-none">
                                <option value="">Otomatis Sesuai Nama Komoditas</option>
                                <template x-for="m in filteredMasters" :key="m.id">
                                    <option :value="m.id" x-text="m.nama" :selected="m.id === String(masterId)"></option>
                                </template>
                            </select>
                            <button type="button" @click="showAdvancedMaster = true" class="mt-1 text-[11px] text-paper-600 hover:text-ink-900 hover:underline cursor-pointer">
                                + Buat kelompok baru
                            </button>
                        </div>
                        <div x-show="showAdvancedMaster" x-cloak>
                            <input type="text" name="new_master_nama" x-model="newMasterNama"
                                   placeholder="Contoh: Bebek, Padi, Ikan"
                                   class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm text-ink-900 focus:border-ink-800 focus:outline-none">
                            <button type="button" @click="showAdvancedMaster = false; newMasterNama = ''" class="mt-1 text-[11px] text-paper-600 hover:text-ink-900 hover:underline cursor-pointer">
                                &larr; Pilih kelompok yang ada
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="px-5 sm:px-7 py-4 border-t border-paper-200 bg-paper-50/60 rounded-b-2xl flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5">
                <a href="{{ $isEdit ? route('pendataan.komoditas.show', $item) : route('pendataan.komoditas.index') }}"
                   class="w-full sm:w-auto text-center px-4 py-2.5 rounded-lg border border-paper-300 bg-white text-xs font-medium text-ink-700 hover:bg-paper-100 transition">
                    Batal
                </a>
                @if(!$isEdit)
                    <button type="submit" name="lanjut_input_produsen" value="1"
                            class="w-full sm:w-auto text-center px-4 py-2.5 rounded-lg border border-ink-900 bg-white hover:bg-paper-100 text-ink-900 text-xs font-semibold transition cursor-pointer">
                        Simpan &amp; Input Produsen
                    </button>
                @endif
                <button type="submit"
                        class="w-full sm:w-auto text-center px-5 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-semibold shadow-xs transition cursor-pointer">
                    {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Komoditas' }}
                </button>
            </div>
        </form>
    </div>

</x-layouts.app>
