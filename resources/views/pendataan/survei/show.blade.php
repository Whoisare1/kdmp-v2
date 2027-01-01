<x-layouts.app :title="$title">

    @php
        $labelStatus = $sesi->statusLabel();
        $badgeClass = match($labelStatus) {
            'Aktif' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'Belum Dibuka' => 'bg-amber-50 text-amber-700 border-amber-200',
            'Berakhir' => 'bg-paper-100 text-paper-600 border-paper-300',
            default => 'bg-red-50 text-red-700 border-red-200',
        };
        $portalUrl = route('survei-publik.portal', $sesi->token);
        $komoditasUrl = route('survei-publik.komoditas.create', $sesi->token_komoditas);
        $pendudukUrl = route('survei-publik.penduduk.create', $sesi->token_penduduk);

        $itemJson = $itemList->map(function ($it) {
            $katKode = $it->masterKomoditas?->kategori?->kode;
            $katNama = $it->masterKomoditas?->kategori?->nama ?? 'Pertanian';

            return [
                'id' => $it->id,
                'nama' => $it->nama,
                'master_nama' => $it->masterKomoditas?->nama ?? '-',
                'kategori_nama' => $katNama,
                'satuan_standar' => \App\Support\KomoditasHelper::satuanUntukKategori($katKode, $katNama),
            ];
        })->values();

        $masterJson = $masterList->map(fn ($m) => [
            'id' => $m->id,
            'kode' => $m->kode,
            'nama' => $m->nama,
            'kategori_id' => $m->id_kategori,
            'kategori_nama' => $m->kategori?->nama ?? 'Pertanian',
        ])->values();

        $kategoriJson = $kategoriList->map(fn ($k) => [
            'id' => $k->id,
            'nama' => $k->nama,
            'kode' => $k->kode,
        ])->values();

        $referensiJson = \App\Support\AcuanPanenKomoditas::referensiUntukDropdown();
        $hasSessionFormErrors = $errors->hasAny([
            'judul', 'tahun', 'bulan', 'periode_jadwal', 'jenis_survei',
            'status', 'tanggal_mulai', 'tanggal_selesai', 'catatan',
        ]);
        $showEditPanel = ($openEditPanel ?? false) || $hasSessionFormErrors;
    @endphp

    <div x-data="{ showEditForm: {{ $showEditPanel ? 'true' : 'false' }} }">

    @if(session('success'))
        <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-800 shadow-xs">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="mb-4 rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-800 shadow-xs">
            {{ session('error') }}
        </div>
    @endif
    @if($errors->any())
        <div class="mb-4 rounded-xl bg-red-50 border border-red-200 p-4 text-xs text-red-800 shadow-xs space-y-1">
            <p class="font-semibold">Terdapat kesalahan pengisian:</p>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Top Header --}}
    <div class="mb-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="min-w-0">
            <a href="{{ route('pendataan.survei.index') }}" class="text-xs text-paper-500 hover:text-ink-900 inline-flex items-center gap-1.5 font-medium transition mb-2">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                Kembali ke Daftar Survei
            </a>
            <div class="flex flex-wrap items-center gap-2.5">
                <h2 class="text-lg sm:text-xl font-sans font-semibold text-ink-900">{{ $sesi->judul }}</h2>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full border text-[11px] font-medium {{ $badgeClass }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $labelStatus === 'Aktif' ? 'bg-emerald-500' : ($labelStatus === 'Belum Dibuka' ? 'bg-amber-500' : ($labelStatus === 'Ditutup' ? 'bg-red-500' : 'bg-ink-600')) }}"></span>
                    {{ $labelStatus }}
                </span>
                <span class="px-2.5 py-0.5 rounded-full bg-paper-100 border border-paper-200 text-[11px] font-medium text-ink-800">
                    {{ $sesi->periodeLabel() }}
                </span>
            </div>
            <p class="text-xs text-paper-500 mt-1">
                {{ $desaAktif?->nama ?? 'Desa' }} &bull; {{ $sesi->jenisLabel() }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <form action="{{ route('pendataan.survei.toggle-status', $sesi) }}" method="POST" class="inline">
                @csrf
                @method('PATCH')
                <button type="submit" class="px-3.5 py-2 rounded-lg border border-paper-300 bg-white hover:bg-paper-50 text-ink-900 text-xs font-medium shadow-xs transition cursor-pointer">
                    {{ $sesi->status === 'aktif' ? 'Tutup Survei' : 'Buka Kembali Survei' }}
                </button>
            </form>
            <button type="button"
                    @click="showEditForm = !showEditForm; if (showEditForm) { $nextTick(() => document.getElementById('pengaturan-sesi')?.scrollIntoView({ behavior: 'smooth', block: 'start' })) }"
                    :class="showEditForm ? 'border-ink-900 bg-ink-900 text-white' : 'border-paper-300 bg-white hover:bg-paper-50 text-ink-900'"
                    class="px-3.5 py-2 rounded-lg border text-xs font-medium shadow-xs transition cursor-pointer">
                <span x-text="showEditForm ? 'Tutup Edit Sesi' : 'Edit Sesi'">Edit Sesi</span>
            </button>
            <form action="{{ route('pendataan.survei.destroy', $sesi) }}" method="POST"
                  data-confirm="Hapus sesi survei ini? Data petani dan penduduk yang sudah tersimpan di menu Pendataan tidak akan ikut terhapus."
                  data-confirm-title="Hapus Sesi Survei"
                  class="inline">
                @csrf
                @method('DELETE')
                <button type="submit" class="px-3.5 py-2 rounded-lg border border-red-200 bg-white hover:bg-red-50 text-red-600 text-xs font-medium shadow-xs transition cursor-pointer">
                    Hapus
                </button>
            </form>
        </div>
    </div>

    @if(! $sesi->isTerbuka())
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">
            <strong class="font-semibold">Tautan survei saat ini tidak menerima kiriman baru</strong> ({{ $labelStatus }}).
            @if($sesi->status !== 'aktif')
                Klik "Buka Kembali Survei" agar kuesioner survei desa dapat diisi kembali.
            @endif
        </div>
    @endif

    {{-- Inline Edit Pengaturan Sesi Survei (1 Halaman) --}}
    <div id="pengaturan-sesi" x-show="showEditForm" x-cloak class="mb-6 bg-white rounded-2xl border border-paper-200 shadow-xs">
        <div class="px-5 sm:px-7 py-4 border-b border-paper-200 flex items-center justify-between gap-3">
            <h3 class="text-base font-sans font-semibold text-ink-900">Edit Pengaturan Sesi Survei</h3>
            <button type="button" @click="showEditForm = false" class="text-xs font-medium text-paper-500 hover:text-ink-900 cursor-pointer">
                Tutup
            </button>
        </div>

        <form action="{{ route('pendataan.survei.update', $sesi) }}" method="POST">
            @csrf
            @method('PUT')

            @include('pendataan.survei._form', ['sesi' => $sesi, 'inline' => true])

            <div class="px-5 sm:px-7 py-4 border-t border-paper-200 bg-paper-50/60 rounded-b-2xl flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5">
                <button type="button" @click="showEditForm = false"
                        class="w-full sm:w-auto text-center px-4 py-2.5 rounded-lg border border-paper-300 bg-white text-xs font-medium text-ink-700 hover:bg-paper-100 transition cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        class="w-full sm:w-auto text-center px-5 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium shadow-xs transition cursor-pointer">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

    {{-- Link Publik Mandiri --}}
    <div class="bg-white rounded-2xl border border-paper-200 shadow-xs p-5 sm:p-6 mb-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-4 border-b border-paper-200 mb-5">
            <h3 class="text-base font-sans font-semibold text-ink-900">Tautan Kuesioner</h3>
            <form action="{{ route('pendataan.survei.regenerate-token', $sesi) }}" method="POST"
                  data-confirm="Perbarui semua token link publik? Tautan lama tidak akan bisa diakses lagi."
                  data-confirm-title="Perbarui Link Publik"
                  data-confirm-button="Ya, Perbarui"
                  data-confirm-variant="info">
                @csrf
                <button type="submit" class="px-3 py-1.5 rounded-lg border border-paper-300 bg-paper-50 hover:bg-paper-100 text-[11px] font-medium text-ink-700 transition cursor-pointer shrink-0">
                    Generate Ulang Token
                </button>
            </form>
        </div>

        @php
            $linkCards = [];
            if ($sesi->mengizinkanKomoditas()) {
                $linkCards[] = [
                    'judul' => 'Survei Potensi Komoditas Desa',
                    'url' => $komoditasUrl,
                    'badge' => 'Komoditas Desa',
                ];
            }
            if ($sesi->mengizinkanPenduduk()) {
                $linkCards[] = [
                    'judul' => 'Survei Jumlah Warga & Kebutuhan Dasar',
                    'url' => $pendudukUrl,
                    'badge' => 'Warga Desa',
                ];
            }
        @endphp

        <div class="space-y-4">
            @foreach($linkCards as $card)
                <div class="rounded-xl border border-paper-200 bg-paper-50/70 p-4" x-data="{ copied: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <h4 class="text-xs sm:text-sm font-semibold text-ink-900">{{ $card['judul'] }}</h4>
                        <span class="px-2 py-0.5 rounded bg-white border border-paper-200 text-[10px] font-mono text-paper-600">{{ $card['badge'] }}</span>
                    </div>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                        <input type="text" readonly value="{{ $card['url'] }}" onclick="this.select()"
                               class="flex-1 min-w-0 h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-mono text-ink-800 select-all focus:outline-none focus:border-ink-800">
                        <div class="flex items-center gap-2 shrink-0">
                            <button type="button"
                                    @click="window.__kdmpCopyLink('{{ $card['url'] }}', () => { copied = true; setTimeout(() => copied = false, 2000); })"
                                    class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 h-9 px-3.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium transition cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                <span x-text="copied ? 'Tersalin!' : 'Salin'"></span>
                            </button>
                            <a href="{{ $card['url'] }}" target="_blank" rel="noopener"
                               class="inline-flex items-center justify-center gap-1 h-9 px-3 rounded-lg border border-paper-300 bg-white hover:bg-paper-100 text-ink-800 text-xs font-medium transition">
                                Buka
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            </a>
                            <a href="https://wa.me/?text={{ urlencode('Silakan isi ' . $card['judul'] . ' (' . ($desaAktif?->nama ?? 'Desa') . ') melalui tautan berikut: ' . $card['url']) }}"
                               target="_blank" rel="noopener"
                               class="inline-flex items-center justify-center h-9 px-3 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-medium transition">
                                WhatsApp
                            </a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Penyusun Pertanyaan Komoditas --}}
    @if($sesi->mengizinkanKomoditas())
        <div class="bg-white rounded-2xl border border-paper-200 shadow-xs p-5 sm:p-6 mb-6" x-data="pertanyaanMasterForm()">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-4 border-b border-paper-200 mb-5">
                <h3 class="text-base font-sans font-semibold text-ink-900">Daftar Pertanyaan Komoditas</h3>
                <button type="button" @click="showForm = !showForm"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium transition cursor-pointer shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span x-text="showForm ? 'Tutup Form' : 'Tambah Pertanyaan Komoditas'"></span>
                </button>
            </div>

            <form x-show="showForm" x-cloak action="{{ route('pendataan.survei.pertanyaan.store', $sesi) }}" method="POST"
                  class="mb-6 p-4 sm:p-5 rounded-xl border border-paper-200 bg-paper-50/70 space-y-4">
                @csrf

                <div class="relative">
                    <label class="block text-xs font-medium text-paper-700 mb-1.5">
                        Komoditas <span class="text-red-500">*</span>
                    </label>

                    <template x-if="selectedItem && !isNewItem">
                        <div class="p-3 bg-white border border-paper-300 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-ink-900" x-text="selectedItem.nama"></span>
                                    <span class="px-2 py-0.5 rounded text-[10px] bg-paper-100 text-ink-700 font-medium" x-text="selectedItem.kategori_nama"></span>
                                    <span class="text-xs text-paper-500" x-text="selectedItem.master_nama"></span>
                                </div>
                            </div>
                            <button type="button" @click="resetSelection()" class="px-3 py-1.5 rounded-lg border border-paper-300 bg-paper-50 text-xs font-medium text-paper-700 hover:bg-paper-100 cursor-pointer shrink-0">
                                Ganti Komoditas
                            </button>
                        </div>
                    </template>

                    <div x-show="!selectedItem && !isNewItem" class="relative" @click.outside="showDropdown = false">
                        <input type="text" x-model="searchTerm" @input="filterItems()" @focus="openDropdown()" @click="openDropdown()"
                               placeholder="Cari komoditas atau ketik komoditas baru (mis. Ayam Kampung, Lele)..."
                               class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm text-ink-900 focus:border-ink-800 focus:outline-none">

                        <div x-show="showDropdown && (filteredList.length > 0 || filteredRefList.length > 0 || searchTerm.trim().length > 0)" x-cloak
                             class="absolute z-30 left-0 right-0 mt-1.5 max-h-72 overflow-y-auto bg-white rounded-xl border border-paper-300 shadow-lg divide-y divide-paper-100 custom-scrollbar">
                            <template x-for="it in filteredList" :key="'ex-' + it.id">
                                <button type="button" @mousedown.prevent="selectExisting(it)"
                                        class="w-full text-left px-4 py-2.5 hover:bg-paper-50 transition flex items-center justify-between gap-3 cursor-pointer">
                                    <div class="min-w-0">
                                        <p class="text-xs font-medium text-ink-900 truncate" x-text="it.nama"></p>
                                        <p class="text-[11px] text-paper-500 truncate">
                                            <span x-text="it.kategori_nama"></span> &rarr; <span x-text="it.master_nama"></span>
                                        </p>
                                    </div>
                                    <span class="text-[10px] font-mono text-paper-500 bg-paper-50 px-2 py-0.5 rounded shrink-0" x-text="it.satuan_standar"></span>
                                </button>
                            </template>
                            <template x-for="ref in filteredRefList" :key="'ref-' + ref.slug">
                                <button type="button" @mousedown.prevent="selectReferensi(ref)"
                                        class="w-full text-left px-4 py-2.5 hover:bg-emerald-50/50 transition flex items-center justify-between gap-3 cursor-pointer">
                                    <div class="min-w-0">
                                        <p class="text-xs font-medium text-ink-900 truncate" x-text="ref.nama"></p>
                                        <p class="text-[11px] text-paper-500 truncate">
                                            <span x-text="ref.kelompok_nama"></span>
                                            <span class="text-emerald-700 font-medium" x-text="' · Siklus ' + ref.lama_panen_teks"></span>
                                        </p>
                                    </div>
                                    <span class="text-[10px] font-mono text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded shrink-0" x-text="ref.satuan_standar"></span>
                                </button>
                            </template>
                            <button type="button" @mousedown.prevent="startNewItem()"
                                    class="w-full text-left px-4 py-2.5 bg-paper-50/80 hover:bg-paper-100 text-ink-900 transition flex items-center gap-2 border-t border-paper-200 cursor-pointer">
                                <svg class="w-4 h-4 text-paper-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                <span class="text-xs font-medium">
                                    Tambah Baru ke Master Data &amp; Survei: <strong x-text="searchTerm.trim() ? '&quot;' + searchTerm.trim() + '&quot;' : 'Komoditas Baru'"></strong>
                                </span>
                            </button>
                        </div>
                    </div>

                    <input type="hidden" name="item_komoditas_id" :value="isNewItem ? '' : (selectedItem ? selectedItem.id : '')">
                    <input type="hidden" name="is_new_item" :value="isNewItem ? '1' : '0'">
                </div>

                <div x-show="isNewItem" x-cloak class="p-4 rounded-xl border border-paper-200 bg-white space-y-3.5">
                    <div class="flex items-center justify-between border-b border-paper-100 pb-2">
                        <span class="text-xs font-semibold text-ink-900">Komoditas Baru</span>
                        <button type="button" @click="cancelNewItem()" class="text-xs text-paper-500 hover:text-ink-900 hover:underline cursor-pointer">
                            Pilih Dari Daftar
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-start">
                        <div>
                            <label class="block text-xs font-medium text-paper-700 mb-1">1. Kategori <span class="text-red-500">*</span></label>
                            <select name="new_item_kategori_id" x-model="newItem.kategori_id" @change="onKategoriSelect()"
                                    class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                                <option value="">Pilih Kategori...</option>
                                <template x-for="kat in allKategori" :key="kat.id">
                                    <option :value="kat.id" x-text="kat.nama" :selected="kat.id == newItem.kategori_id"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-paper-700 mb-1">2. Kelompok / Master <span class="text-red-500">*</span></label>
                            <div x-show="!newItem.isNewMaster">
                                <select name="new_item_master_id" x-model="newItem.id_master_komoditas"
                                        class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                                    <option value="">Pilih Kelompok...</option>
                                    <template x-for="m in filteredMasters" :key="m.id">
                                        <option :value="m.id" x-text="m.nama + ' (' + m.kategori_nama + ')'" :selected="m.id == newItem.id_master_komoditas"></option>
                                    </template>
                                </select>
                                <button type="button" @click="newItem.isNewMaster = true" class="text-[11px] text-paper-600 hover:text-ink-900 hover:underline mt-1 block cursor-pointer">
                                    + Ketik Master Baru
                                </button>
                            </div>
                            <div x-show="newItem.isNewMaster" x-cloak>
                                <input type="text" name="new_master_nama" x-model="newItem.newMasterNama" placeholder="Nama Kelompok Baru"
                                       class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                                <button type="button" @click="newItem.isNewMaster = false; newItem.newMasterNama = ''" class="text-[11px] text-paper-600 hover:text-ink-900 hover:underline mt-1 block cursor-pointer">
                                    &larr; Pilih Dari Daftar
                                </button>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-paper-700 mb-1">Satuan Standar</label>
                            <input type="hidden" name="new_item_satuan" :value="newItem.satuan_standar">
                            <div class="w-full h-10 rounded-lg border border-paper-200 bg-paper-100/80 px-3 flex items-center text-xs font-mono font-semibold text-ink-800">
                                <span x-text="newItem.satuan_standar"></span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1">3. Nama Komoditas Baru <span class="text-red-500">*</span></label>
                        <input type="text" name="new_item_nama" x-model="newItem.nama" @input="syncSuggestedQuestion()"
                               placeholder="Contoh: Telur Asin"
                               class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-paper-700 mb-1">
                        Pertanyaan yang Ditampilkan ke Responden <span class="text-red-500">*</span>
                    </label>
                    <input type="text" name="teks_pertanyaan" x-model="teksPertanyaan" required
                           placeholder="Contoh: Siapa saja yang memproduksi Kopi Robusta di desa ini?"
                           class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showForm = false" class="px-4 py-2 rounded-lg border border-paper-300 bg-white text-xs font-medium text-ink-700 hover:bg-paper-100 cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium cursor-pointer">
                        Simpan Pertanyaan
                    </button>
                </div>
            </form>

            @if($rekapPertanyaan->isEmpty())
                <p class="text-xs text-paper-400 py-2">
                    Belum ada pertanyaan komoditas.
                </p>
            @else
                <div class="space-y-3">
                    @foreach($rekapPertanyaan as $rekap)
                        @php $p = $rekap['pertanyaan']; @endphp
                        <div class="rounded-xl border border-paper-200 bg-paper-50/40 p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="px-2 py-0.5 rounded bg-ink-900 text-white text-[11px] font-medium">{{ $p->item?->nama ?? '-' }}</span>
                                    <span class="text-[11px] text-emerald-700 font-medium">{{ $rekap['jumlah_ya'] }} Produsen Terdata</span>
                                    <span class="text-paper-300">&bull;</span>
                                    <span class="text-[11px] font-mono font-semibold text-ink-900">Total: {{ $rekap['total_format']['formatted'] }}</span>
                                </div>
                                <p class="text-sm font-medium text-ink-900 mt-1">{{ $p->teks_pertanyaan }}</p>
                            </div>
                            <form action="{{ route('pendataan.survei.pertanyaan.destroy', $p) }}" method="POST"
                                  data-confirm="Hapus pertanyaan komoditas '{{ $p->item?->nama }}' dari sesi ini?"
                                  data-confirm-title="Hapus Pertanyaan"
                                  class="inline shrink-0">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs text-paper-400 hover:text-red-600 hover:underline cursor-pointer">
                                    Hapus
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    {{-- Pertanyaan Custom Tambahan --}}
    <div class="bg-white rounded-2xl border border-paper-200 shadow-xs p-5 sm:p-6 mb-6"
         x-data="{ showCustomForm: {{ $errors->hasAny(['custom_teks', 'custom_tipe', 'custom_deskripsi', 'custom_opsi']) ? 'true' : 'false' }} }">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-4 border-b border-paper-200 mb-5">
            <h3 class="text-base font-sans font-semibold text-ink-900">Pertanyaan Custom Tambahan</h3>
            <button type="button" @click="showCustomForm = !showCustomForm"
                    class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium transition cursor-pointer shrink-0">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span x-text="showCustomForm ? 'Tutup Form' : 'Tambah Pertanyaan Custom'"></span>
            </button>
        </div>

        <div x-show="showCustomForm" x-cloak class="mb-6">
            @include('pendataan.survei._custom_question_editor', [
                'action' => route('pendataan.survei.custom.store', $sesi),
                'method' => 'POST',
                'prefix' => 'custom',
                'teksValue' => old('custom_teks', ''),
                'deskripsiValue' => old('custom_deskripsi', ''),
                'tipeValue' => old('custom_tipe', 'teks_singkat'),
                'wajibValue' => (bool) old('custom_wajib', false),
                'opsiValues' => old('custom_opsi', ['', '']),
                'tipeCustomLabels' => $tipeCustomLabels,
                'cancelExpr' => 'showCustomForm = false',
                'submitLabel' => 'Simpan Pertanyaan Custom',
            ])
        </div>

        @if($rekapCustomPertanyaan->isEmpty())
            <p class="text-xs text-paper-400 py-2">
                Belum ada pertanyaan custom tambahan.
            </p>
        @else
            <div class="space-y-3">
                @foreach($rekapCustomPertanyaan as $idx => $rekapC)
                    @php
                        /** @var \App\Models\Pendataan\SurveiPertanyaanCustom $qc */
                        $qc = $rekapC['pertanyaan'];
                        $isEditingThis = (int) session('edit_custom_id') === (int) $qc->id;
                    @endphp
                    <div class="rounded-xl border border-paper-200 bg-paper-50/40 p-4 space-y-3"
                         x-data="{ editing: {{ $isEditingThis ? 'true' : 'false' }} }">
                        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded bg-ink-900 text-white text-[10px] font-mono font-semibold">#{{ $idx + 1 }}</span>
                                    <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-medium">
                                        {{ $qc->tipeLabel() }}
                                    </span>
                                    @if($qc->wajib)
                                        <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-medium">Wajib</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded bg-paper-100 text-paper-500 text-[10px]">Opsional</span>
                                    @endif
                                    <span class="text-[11px] text-paper-500">&bull; {{ $rekapC['terjawab_count'] }} terjawab</span>
                                </div>
                                <p class="text-sm font-medium text-ink-900">{{ $qc->teks_pertanyaan }}</p>
                                @if($qc->deskripsi)
                                    <p class="text-[11px] text-paper-500">{{ $qc->deskripsi }}</p>
                                @endif
                            </div>

                            <div class="flex items-center gap-2 shrink-0 text-xs">
                                @if(! $loop->first)
                                    <form action="{{ route('pendataan.survei.custom.move', $qc) }}" method="POST" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="direction" value="up">
                                        <button type="submit" class="px-2 py-1 rounded border border-paper-300 bg-white hover:bg-paper-100 text-ink-700 cursor-pointer" title="Naikkan urutan">&uarr;</button>
                                    </form>
                                @endif
                                @if(! $loop->last)
                                    <form action="{{ route('pendataan.survei.custom.move', $qc) }}" method="POST" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="direction" value="down">
                                        <button type="submit" class="px-2 py-1 rounded border border-paper-300 bg-white hover:bg-paper-100 text-ink-700 cursor-pointer" title="Turunkan urutan">&darr;</button>
                                    </form>
                                @endif
                                <button type="button" @click="editing = !editing"
                                        class="px-2.5 py-1 rounded border border-paper-300 bg-white hover:bg-paper-100 text-ink-800 font-medium cursor-pointer">
                                    <span x-text="editing ? 'Tutup' : 'Edit'"></span>
                                </button>
                                <form action="{{ route('pendataan.survei.custom.destroy', $qc) }}" method="POST"
                                      data-confirm="Hapus pertanyaan custom '{{ $qc->teks_pertanyaan }}' dari sesi ini?"
                                      data-confirm-title="Hapus Pertanyaan Custom"
                                      class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-paper-400 hover:text-red-600 hover:underline cursor-pointer">
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        </div>

                        {{-- Rekap singkat jawaban pertanyaan custom --}}
                        @if(! empty($rekapC['opsi_counts']))
                            <div class="flex flex-wrap gap-1.5 pt-1">
                                @foreach($rekapC['opsi_counts'] as $optLabel => $optCount)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-paper-200 text-[11px] text-ink-800">
                                        <span>{{ $optLabel }}</span>
                                        <span class="font-mono font-semibold text-ink-950 bg-paper-100 px-1.5 rounded">{{ $optCount }}</span>
                                    </span>
                                @endforeach
                            </div>
                        @elseif($qc->tipe_jawaban === 'angka' && $rekapC['angka_total'] !== null)
                            <div class="text-xs text-ink-800 font-mono bg-white border border-paper-200 rounded-lg px-3 py-2 inline-flex flex-wrap gap-4">
                                <span>Total: <strong>{{ \App\Support\KomoditasHelper::formatDecimal((float) $rekapC['angka_total'], 2) }}</strong></span>
                                <span>Rata-rata: <strong>{{ \App\Support\KomoditasHelper::formatDecimal((float) $rekapC['angka_rata'], 2) }}</strong></span>
                            </div>
                        @elseif(! empty($rekapC['contoh_jawaban']))
                            <div class="space-y-1 pt-1">
                                @foreach($rekapC['contoh_jawaban'] as $sample)
                                    <div class="text-[11px] bg-white border border-paper-200 rounded-lg px-3 py-1.5 text-ink-800">
                                        <strong class="text-ink-900">{{ $sample['pengisi'] }}:</strong> {{ $sample['jawaban'] }}
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        {{-- Inline Edit Form --}}
                        <div x-show="editing" x-cloak class="pt-2">
                            @include('pendataan.survei._custom_question_editor', [
                                'action' => route('pendataan.survei.custom.update', $qc),
                                'method' => 'PATCH',
                                'prefix' => 'edit_custom',
                                'teksValue' => $isEditingThis ? old('edit_custom_teks', $qc->teks_pertanyaan) : $qc->teks_pertanyaan,
                                'deskripsiValue' => $isEditingThis ? old('edit_custom_deskripsi', $qc->deskripsi) : $qc->deskripsi,
                                'tipeValue' => $isEditingThis ? old('edit_custom_tipe', $qc->tipe_jawaban) : $qc->tipe_jawaban,
                                'wajibValue' => $isEditingThis ? (bool) old('edit_custom_wajib', $qc->wajib) : $qc->wajib,
                                'opsiValues' => $isEditingThis ? old('edit_custom_opsi', $qc->opsi_pilihan ?? ['', '']) : ($qc->opsi_pilihan ?? ['', '']),
                                'tipeCustomLabels' => $tipeCustomLabels,
                                'cancelExpr' => 'editing = false',
                                'submitLabel' => 'Simpan Perubahan',
                            ])
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Rekap Agregasi Komoditas Desa dalam Ton --}}
    @if($ringkasanTon->isNotEmpty())
        <div class="bg-white rounded-2xl border border-paper-200 shadow-xs p-5 sm:p-6 mb-6">
            <h3 class="text-base font-sans font-semibold text-ink-900 mb-4">Rekap Total Komoditas (Ton)</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($ringkasanTon as $r)
                    <div class="rounded-xl border border-paper-200 bg-paper-50/70 p-3.5 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-ink-900 truncate">{{ $r['nama_item'] }}</p>
                            <p class="text-[11px] text-paper-500">{{ $r['respon_count'] }} kiriman petani</p>
                        </div>
                        <span class="font-mono text-sm font-bold text-ink-900 shrink-0">{{ $r['total_format']['formatted'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Monitoring Respon Masuk --}}
    <div class="bg-white rounded-2xl border border-paper-200 shadow-xs overflow-hidden">
        <div class="p-5 sm:p-6 border-b border-paper-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <h3 class="text-base font-sans font-semibold text-ink-900">Respon Survei Masuk</h3>
                <p class="text-xs text-paper-500 mt-0.5">
                    Total <strong>{{ number_format($totalRespon) }}</strong> kiriman ({{ $sesi->mengizinkanPenduduk() ? number_format($totalPenduduk) . ' Warga' : number_format($totalKomoditas) . ' Petani/Komoditas' }}).
                </p>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">

                <form method="GET" action="{{ route('pendataan.survei.show', $sesi) }}" class="flex items-center gap-2">
                    @if($jenisRespon)
                        <input type="hidden" name="jenis" value="{{ $jenisRespon }}">
                    @endif
                    <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama / komoditas..."
                           class="w-full sm:w-52 rounded-lg border border-paper-300 bg-white px-3 py-1.5 text-xs focus:border-ink-800 focus:outline-none">
                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-ink-900 text-white text-xs font-medium hover:bg-ink-800 transition cursor-pointer">
                        Cari
                    </button>
                </form>
            </div>
        </div>

        <div class="table-responsive-wrapper">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="border-b border-paper-100 bg-paper-50/70 text-[10px] uppercase tracking-wider text-paper-500 font-medium">
                    <tr>
                        <th class="px-5 py-3 whitespace-nowrap">Waktu Kirim</th>
                        <th class="px-5 py-3 whitespace-nowrap">Jenis</th>
                        <th class="px-5 py-3">Pengisi &amp; Kontak</th>
                        <th class="px-5 py-3">Ringkasan Data</th>
                        <th class="px-5 py-3 whitespace-nowrap">Data Pendataan</th>
                        <th class="px-5 py-3 text-right whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-paper-100">
                    @forelse($responList as $respon)
                        <tr class="hover:bg-paper-50/50 text-xs" x-data="{ openDetail: false }">
                            <td class="px-5 py-3.5 font-mono text-paper-600 whitespace-nowrap align-top">
                                {{ $respon->created_at?->format('d M Y') }}
                                <span class="block text-[10px] text-paper-400">{{ $respon->created_at?->format('H:i') }}</span>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap align-top">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md border text-[11px] font-medium {{ $respon->jenis === 'penduduk' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200' }}">
                                    {{ $respon->jenisLabel() }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5 align-top">
                                <span class="font-semibold text-ink-900 block">{{ $respon->nama_pengisi }}</span>
                                <span class="text-[11px] font-mono text-paper-500">{{ $respon->kontak_pengisi ?: '-' }}</span>
                            </td>
                            <td class="px-5 py-3.5 align-top">
                                <p class="text-ink-800 font-medium">{{ $respon->ringkasan ?: '-' }}</p>
                                @if(!empty($respon->data_snapshot))
                                    <button type="button" @click="openDetail = !openDetail" class="mt-1 text-[11px] text-paper-500 hover:text-ink-900 underline cursor-pointer">
                                        <span x-text="openDetail ? 'Sembunyikan rincian' : 'Lihat rincian kiriman'"></span>
                                    </button>
                                    <div x-show="openDetail" x-cloak class="mt-2 p-3 rounded-lg bg-paper-50 border border-paper-200 text-[11px] space-y-1.5">
                                        @php $snap = $respon->data_snapshot; @endphp
                                        @if($respon->jenis === 'komoditas')
                                            @foreach(array_merge($snap['pertanyaan'] ?? [], $snap['komoditas'] ?? []) as $k)
                                                <div class="pt-1 border-t border-paper-200/70">
                                                    <strong class="text-ink-900">{{ $k['nama_item'] ?? '-' }}</strong>@if(!empty($k['nama_produsen'])) ({{ $k['nama_produsen'] }})@endif:
                                                    @if(array_key_exists('memproduksi', $k) && empty($k['memproduksi']))
                                                        <span class="text-paper-500">Tidak memproduksi</span>
                                                    @else
                                                        {{ \App\Support\KomoditasHelper::formatDecimal((float)($k['estimasi_volume_panen'] ?? 0), 2) }} {{ $k['satuan'] ?? 'kg' }}
                                                        &bull; {{ $k['periode_panen'] ?? '-' }}
                                                        @if(!empty($k['harga_satuan']))
                                                            &bull; Rp {{ number_format((float)$k['harga_satuan'], 0, ',', '.') }}/{{ $k['satuan'] ?? 'kg' }}
                                                        @endif
                                                    @endif
                                                </div>
                                            @endforeach
                                        @else
                                            <div class="grid grid-cols-5 gap-2 text-center font-mono">
                                                <div><span class="block text-[9px] text-paper-400">Balita</span>{{ number_format((int)($snap['balita'] ?? 0)) }}</div>
                                                <div><span class="block text-[9px] text-paper-400">Anak</span>{{ number_format((int)($snap['anak'] ?? 0)) }}</div>
                                                <div><span class="block text-[9px] text-paper-400">Remaja</span>{{ number_format((int)($snap['remaja'] ?? 0)) }}</div>
                                                <div><span class="block text-[9px] text-paper-400">Dewasa</span>{{ number_format((int)($snap['dewasa'] ?? 0)) }}</div>
                                                <div><span class="block text-[9px] text-paper-400">Lansia</span>{{ number_format((int)($snap['lansia'] ?? 0)) }}</div>
                                            </div>
                                        @endif

                                        @php
                                            $customAnswers = array_values(array_filter($snap['custom'] ?? [], fn ($c) => ! empty($c['tampilan'])));
                                        @endphp
                                        @if(! empty($customAnswers))
                                            <div class="pt-2 mt-1.5 border-t border-paper-200 space-y-1">
                                                <span class="block text-[10px] font-semibold uppercase tracking-wider text-indigo-700">Jawaban Pertanyaan Custom</span>
                                                @foreach($customAnswers as $ca)
                                                    <div>
                                                        <strong class="text-ink-900">{{ $ca['teks_pertanyaan'] ?? '-' }}:</strong>
                                                        <span class="text-ink-800">{{ $ca['tampilan'] ?? '-' }}</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap align-top">
                                @if($respon->jenis === 'komoditas' && $respon->petani)
                                    <a href="{{ route('pendataan.petani.show', $respon->petani) }}" class="text-ink-900 font-medium hover:underline">
                                        Lihat Data Petani &rarr;
                                    </a>
                                @elseif($respon->jenis === 'penduduk')
                                    @if($respon->isMenungguVerifikasi())
                                        <div class="space-y-2">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800 text-[11px] font-medium">
                                                Menunggu Persetujuan
                                            </span>
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <form action="{{ route('pendataan.penduduk.approve', $respon) }}" method="POST" class="inline">
                                                    @csrf
                                                    <button type="submit" class="px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-medium cursor-pointer transition">
                                                        Setujui
                                                    </button>
                                                </form>
                                                <form action="{{ route('pendataan.penduduk.reject', $respon) }}" method="POST"
                                                      data-confirm="Tolak kiriman data penduduk dari {{ $respon->nama_pengisi }}?"
                                                      data-confirm-title="Tolak Kiriman Survei"
                                                      class="inline">
                                                    @csrf
                                                    <button type="submit" class="px-2.5 py-1 rounded border border-red-200 bg-white hover:bg-red-50 text-red-700 text-[11px] font-medium cursor-pointer transition">
                                                        Tolak
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    @elseif($respon->isDitolak())
                                        <span class="inline-flex items-center px-2 py-0.5 rounded bg-red-50 border border-red-200 text-red-700 text-[11px] font-medium">
                                            Ditolak
                                        </span>
                                    @else
                                        <div class="space-y-1">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-medium">
                                                Disetujui
                                            </span>
                                            @if($respon->pendudukDesa)
                                                <a href="{{ route('pendataan.penduduk.index') }}" class="block text-ink-900 font-medium hover:underline">
                                                    Lihat Data Penduduk &rarr;
                                                </a>
                                            @endif
                                        </div>
                                    @endif
                                @else
                                    <span class="text-paper-400 italic">Tidak ada produksi tercatat</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap align-top">
                                <form action="{{ route('pendataan.survei.respon.destroy', $respon) }}" method="POST"
                                      data-confirm="Hapus catatan log respon ini? Data utama di Pendataan tidak akan dihapus."
                                      data-confirm-title="Hapus Log Respon"
                                      class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-paper-400 hover:text-red-600 hover:underline cursor-pointer">
                                        Hapus Log
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-paper-400 text-xs">
                                Belum ada respon masuk pada sesi survei ini. Bagikan tautan publik di atas untuk mulai mengumpulkan data.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($responList->hasPages())
            <div class="p-4 border-t border-paper-100">
                {{ $responList->links() }}
            </div>
        @endif
    </div>
    </div>

    @push('scripts')
    <script>
        window.__kdmpCopyLink = window.__kdmpCopyLink || function (url, onDone) {
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(url);
            } else {
                const ta = document.createElement('textarea');
                ta.value = url;
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
            }
            if (typeof onDone === 'function') onDone();
        };

        function pertanyaanMasterForm() {
            const allItems = @json($itemJson, JSON_UNESCAPED_UNICODE);
            const allMasters = @json($masterJson, JSON_UNESCAPED_UNICODE);
            const allKategori = @json($kategoriJson, JSON_UNESCAPED_UNICODE);
            const allReferensi = @json($referensiJson, JSON_UNESCAPED_UNICODE);
            const hasOldErrors = {{ $errors->hasAny(['item_komoditas_id', 'new_item_nama', 'new_item_kategori_id', 'new_item_master_id', 'teks_pertanyaan']) ? 'true' : 'false' }};

            return {
                showForm: hasOldErrors,
                allItems,
                allMasters,
                allKategori,
                filteredMasters: allMasters,
                searchTerm: '',
                filteredList: allItems.slice(0, 12),
                filteredRefList: allReferensi.slice(0, 12),
                showDropdown: false,
                selectedItem: null,
                isNewItem: {{ old('is_new_item') ? 'true' : 'false' }},
                teksPertanyaan: {{ Js::from(old('teks_pertanyaan', '')) }},
                newItem: {
                    kategori_id: {{ Js::from(old('new_item_kategori_id', '')) }},
                    id_master_komoditas: {{ Js::from(old('new_item_master_id', '')) }},
                    isNewMaster: {{ old('new_master_nama') ? 'true' : 'false' }},
                    newMasterNama: {{ Js::from(old('new_master_nama', '')) }},
                    nama: {{ Js::from(old('new_item_nama', '')) }},
                    satuan_standar: {{ Js::from(old('new_item_satuan', 'kg')) }},
                },
                openDropdown() {
                    this.filterItems();
                    this.showDropdown = true;
                },
                filterItems() {
                    const q = (this.searchTerm || '').trim().toLowerCase();
                    if (!q) {
                        this.filteredList = this.allItems.slice(0, 12);
                        const existingNames = new Set(this.allItems.map(it => String(it.nama || '').trim().toLowerCase()));
                        this.filteredRefList = allReferensi.filter(r => !existingNames.has(String(r.nama || '').trim().toLowerCase())).slice(0, 12);
                    } else {
                        this.filteredList = this.allItems.filter(it =>
                            (it.nama && it.nama.toLowerCase().includes(q)) ||
                            (it.master_nama && it.master_nama.toLowerCase().includes(q)) ||
                            (it.kategori_nama && it.kategori_nama.toLowerCase().includes(q))
                        ).slice(0, 12);
                        const existingNames = new Set(this.filteredList.map(it => String(it.nama || '').trim().toLowerCase()));
                        this.filteredRefList = allReferensi.filter(r =>
                            !existingNames.has(String(r.nama || '').trim().toLowerCase()) && (
                                (r.nama && r.nama.toLowerCase().includes(q)) ||
                                (r.kelompok_nama && r.kelompok_nama.toLowerCase().includes(q)) ||
                                (r.alias_teks && r.alias_teks.toLowerCase().includes(q))
                            )
                        ).slice(0, 12);
                    }
                    this.showDropdown = true;
                },
                selectReferensi(ref) {
                    this.selectedItem = null;
                    this.isNewItem = true;
                    this.searchTerm = ref.nama;
                    this.showDropdown = false;
                    const kat = this.allKategori.find(k => String(k.kode || '').toUpperCase() === String(ref.kategori_kode || '').toUpperCase()) || this.allKategori[0];
                    this.newItem.kategori_id = kat ? String(kat.id) : '';
                    this.onKategoriSelect();
                    const matchedMaster = this.filteredMasters.find(m =>
                        (ref.master_komoditas_id && m.id == ref.master_komoditas_id) ||
                        (ref.master_kode && String(m.kode || '').toUpperCase() === String(ref.master_kode || '').toUpperCase()) ||
                        String(m.nama || '').trim().toLowerCase() === String(ref.kelompok_nama || '').trim().toLowerCase()
                    );
                    if (matchedMaster) {
                        this.newItem.id_master_komoditas = String(matchedMaster.id);
                        this.newItem.isNewMaster = false;
                        this.newItem.newMasterNama = '';
                    } else {
                        this.newItem.id_master_komoditas = '';
                        this.newItem.isNewMaster = true;
                        this.newItem.newMasterNama = ref.kelompok_nama || ref.nama;
                    }
                    this.newItem.nama = ref.nama;
                    this.newItem.satuan_standar = ref.satuan_standar || 'kg';
                    this.syncSuggestedQuestion();
                },
                selectExisting(it) {
                    this.selectedItem = it;
                    this.isNewItem = false;
                    this.searchTerm = it.nama;
                    this.showDropdown = false;
                    if (!this.teksPertanyaan || this.teksPertanyaan.startsWith('Siapa saja') || this.teksPertanyaan.startsWith('Apakah Anda')) {
                        this.teksPertanyaan = it.satuan_standar === 'pcs'
                            ? 'Siapa saja pelaku usaha yang memproduksi ' + it.nama + ' di desa ini?'
                            : 'Siapa saja yang mengusahakan / memproduksi ' + it.nama + ' di desa ini?';
                    }
                },
                resetSelection() {
                    this.selectedItem = null;
                    this.isNewItem = false;
                    this.searchTerm = '';
                    this.filteredList = this.allItems.slice(0, 15);
                    this.showDropdown = true;
                },
                startNewItem() {
                    this.isNewItem = true;
                    this.selectedItem = null;
                    this.newItem.nama = (this.searchTerm || '').trim();
                    this.showDropdown = false;
                    this.syncSuggestedQuestion();
                },
                cancelNewItem() {
                    this.isNewItem = false;
                    this.searchTerm = '';
                    this.filteredList = this.allItems.slice(0, 15);
                },
                onKategoriSelect() {
                    if (!this.newItem.kategori_id) {
                        this.filteredMasters = this.allMasters;
                        this.newItem.satuan_standar = 'kg';
                    } else {
                        this.filteredMasters = this.allMasters.filter(m => m.kategori_id == this.newItem.kategori_id);
                        const kat = this.allKategori.find(k => String(k.id) === String(this.newItem.kategori_id));
                        const katText = (String(kat?.kode || '') + ' ' + String(kat?.nama || '')).toLowerCase();
                        this.newItem.satuan_standar = (katText.includes('ekraf') || katText.includes('kreatif')) ? 'pcs' : 'kg';
                    }
                },
                syncSuggestedQuestion() {
                    const nama = (this.newItem.nama || '').trim();
                    if (nama && (!this.teksPertanyaan || this.teksPertanyaan.startsWith('Siapa saja') || this.teksPertanyaan.startsWith('Apakah Anda'))) {
                        this.teksPertanyaan = this.newItem.satuan_standar === 'pcs'
                            ? 'Siapa saja pelaku usaha yang memproduksi ' + nama + ' di desa ini?'
                            : 'Siapa saja yang mengusahakan / memproduksi ' + nama + ' di desa ini?';
                    }
                },
            };
        }
    </script>
    @endpush

</x-layouts.app>
