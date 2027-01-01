<x-layouts.app :title="$title" eyebrow="Edit Komoditas Desa">

    @if(session('success'))
        <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-800 shadow-xs">
            {{ session('success') }}
        </div>
    @endif
    @if($errors->any())
        <div class="mb-4 rounded-xl bg-red-50 border border-red-200 p-4 text-xs text-red-800 shadow-xs">
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $fromMaster = request('from') === 'master';
        $backRoute = $fromMaster
            ? route('master.item-komoditas.index')
            : route('pendataan.komoditas.index', ['kategori_id' => $item->masterKomoditas?->id_kategori]);
        $backLabel = $fromMaster ? 'Kembali ke Item / Subjenis Komoditas' : 'Kembali ke Data Komoditas';
    @endphp

    {{-- Header (Sama seperti tampilan Detail Komoditas) --}}
    <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <a href="{{ $backRoute }}"
               class="text-xs text-paper-500 hover:text-ink-900 inline-flex items-center gap-1 font-medium">
                &larr; {{ $backLabel }}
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
                Edit informasi komoditas serta kelola produsen penghasil di <strong>{{ $desaAktif?->nama ?? 'Desa' }}</strong>.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('pendataan.komoditas.show', $item) }}"
               class="inline-flex items-center justify-center px-3.5 py-2 rounded-lg border border-paper-300 bg-white hover:bg-paper-50 text-xs font-medium text-ink-800 shadow-2xs transition">
                Lihat Detail
            </a>
        </div>
    </div>

    {{-- Kartu Ringkasan Komoditas Desa (Sama seperti Detail Komoditas) --}}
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

    {{-- Form Edit Info Komoditas + Hubungkan Produsen (Format Edit Item Komoditas) --}}
    @php
        $masterSatuanMap = $masterList->mapWithKeys(fn ($m) => [
            (string) $m->id => \App\Support\KomoditasHelper::satuanUntukKategori($m->kategori?->kode, $m->kategori?->nama),
        ]);
        $petaniOptionsJson = $petaniList->map(fn ($pt) => [
            'id' => (string) $pt->id,
            'nama' => $pt->nama_lengkap,
            'hp' => $pt->nomor_hp ?: '-',
            'alamat' => trim(($pt->alamat ?: '-') . (($pt->rt || $pt->rw) ? ', RT ' . ($pt->rt ?: '-') . '/RW ' . ($pt->rw ?: '-') : '')),
        ])->values();
        $selectedOldPetani = $petaniList->firstWhere('id', old('tambah_petani_id'));
    @endphp

    <form action="{{ route('pendataan.komoditas.update-item', $item) }}" method="POST"
          class="mb-6 bg-white rounded-xl border border-paper-200 shadow-xs overflow-hidden"
          x-data="{
              masterSatuanMap: {{ Js::from($masterSatuanMap) }},
              selectedMasterId: '{{ old('id_master_komoditas', $item->id_master_komoditas) }}',
              get satuanOtomatis() {
                  return this.masterSatuanMap[String(this.selectedMasterId)] || '{{ $satuanDefault }}';
              },
              modeBaru: {{ old('tambah_nama_petani') ? 'true' : 'false' }},
              volume: '{{ old('tambah_estimasi_volume_panen', '') }}',
              hargaSatuan: '{{ old('tambah_harga_satuan', '') }}',
              totalNilai: '{{ old('tambah_total_nilai', '') }}',
              tambahPeriodePanen: '{{ old('tambah_periode_panen', $satuanDefault === 'pcs' ? 'Bulanan' : 'Per 3 Bulan') }}',
              tambahIntervalTahun: '{{ old('tambah_interval_tahun', '1') }}',
              jadwalSurvei: 'akhir_tahun',
              bulanSurvei: '6',
              tahunSurvei: '{{ date('Y') }}',
              get computedTanggal() {
                  const y = String(parseInt(this.tahunSurvei, 10) || new Date().getFullYear()).padStart(4, '0');
                  if (this.jadwalSurvei === 'awal_tahun') return `${y}-01-01`;
                  if (this.jadwalSurvei === 'akhir_tahun') return `${y}-12-01`;
                  const m = String(Math.max(2, Math.min(11, parseInt(this.bulanSurvei, 10) || 6))).padStart(2, '0');
                  return `${y}-${m}-01`;
              },
              updateFromSatuan() {
                  const v = parseFloat(this.volume);
                  const s = parseFloat(this.hargaSatuan);
                  if (!isNaN(v) && v > 0 && !isNaN(s) && s >= 0) {
                      this.totalNilai = Math.round(v * s);
                  } else if (!this.hargaSatuan) {
                      this.totalNilai = '';
                  }
              },
              updateFromTotal() {
                  const v = parseFloat(this.volume);
                  const t = parseFloat(this.totalNilai);
                  if (!isNaN(v) && v > 0 && !isNaN(t) && t >= 0) {
                      this.hargaSatuan = Math.round(t / v);
                  } else if (!this.totalNilai) {
                      this.hargaSatuan = '';
                  }
              },
              onVolumeChange() {
                  if (this.hargaSatuan) this.updateFromSatuan();
                  else if (this.totalNilai) this.updateFromTotal();
              }
          }">
        @csrf
        @method('PUT')
        @if($fromMaster)
            <input type="hidden" name="from" value="master">
        @endif

        <div class="px-4 sm:px-5 py-3.5 border-b border-paper-200 bg-paper-50/70 flex items-center justify-between gap-2">
            <h3 class="text-sm font-sans font-semibold text-ink-900">Edit Informasi Komoditas</h3>
            <label class="inline-flex items-center gap-2 text-xs text-paper-700 cursor-pointer">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $item->is_active)) class="rounded border-paper-300 text-ink-900 focus:ring-ink-800">
                <span class="font-medium">Aktif</span>
            </label>
        </div>

        <div class="p-4 sm:p-5 space-y-5">
            <div class="grid grid-cols-1 sm:grid-cols-12 gap-4 items-end">
                <div class="sm:col-span-4">
                    <label class="block text-xs font-medium text-paper-700 mb-1.5">Master Komoditas <span class="text-red-500">*</span></label>
                    <select name="id_master_komoditas" x-model="selectedMasterId" required
                            class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                        @foreach($masterList as $m)
                            <option value="{{ $m->id }}" @selected(old('id_master_komoditas', $item->id_master_komoditas) == $m->id)>
                                {{ $m->nama }} ({{ $m->kategori?->nama }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-4">
                    <label class="block text-xs font-medium text-paper-700 mb-1.5">Nama Item Komoditas <span class="text-red-500">*</span></label>
                    <input type="text" name="nama" value="{{ old('nama', $item->nama) }}" required
                           class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-paper-700 mb-1.5">Kode Item</label>
                    <input type="text" name="kode" value="{{ old('kode', $item->kode) }}"
                           class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-paper-700 mb-1.5">Satuan (Otomatis)</label>
                    <div class="w-full h-10 rounded-lg border border-paper-200 bg-paper-100/80 px-3 flex items-center text-xs font-mono font-semibold text-ink-900">
                        <span x-text="satuanOtomatis"></span>
                    </div>
                </div>
            </div>

            {{-- Blok Tambah / Hubungkan Produsen --}}
            <div class="p-4 rounded-xl bg-paper-50 border border-paper-200 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h4 class="text-xs font-semibold text-ink-900 uppercase tracking-wide">
                        + Hubungkan Petani / Produsen Baru ke Komoditas Ini (Opsional)
                    </h4>
                    <button type="button" @click="modeBaru = !modeBaru" class="text-xs text-blue-700 hover:underline font-medium cursor-pointer">
                        <span x-show="!modeBaru">+ Daftarkan Petani Baru Jika Belum Ada</span>
                        <span x-show="modeBaru" x-cloak>&larr; Pilih Dari Petani Terdaftar</span>
                    </button>
                </div>

                {{-- Mode 1: Searchable Dropdown Petani Terdaftar --}}
                <div x-show="!modeBaru"
                     x-data="{
                         open: false,
                         query: '{{ addslashes($selectedOldPetani?->nama_lengkap ?? '') }}',
                         selectedId: '{{ old('tambah_petani_id', '') }}',
                         options: {{ Js::from($petaniOptionsJson) }},
                         get filtered() {
                             const q = (this.query || '').trim().toLowerCase();
                             if (!q) return this.options.slice(0, 12);
                             return this.options.filter(o =>
                                 o.nama.toLowerCase().includes(q) ||
                                 o.hp.toLowerCase().includes(q) ||
                                 o.alamat.toLowerCase().includes(q)
                             ).slice(0, 15);
                         },
                         pick(opt) {
                             this.selectedId = opt.id;
                             this.query = opt.nama;
                             this.open = false;
                         },
                         clear() {
                             this.selectedId = '';
                             this.query = '';
                             this.open = false;
                         }
                     }"
                     @click.outside="open = false"
                     class="relative">
                    <label class="block text-xs font-medium text-paper-700 mb-1">Pilih Petani Terdaftar</label>
                    <input type="hidden" name="tambah_petani_id" :value="selectedId">
                    <div class="relative">
                        <input type="text"
                               x-model="query"
                               @focus="open = true"
                               @input="selectedId = ''; open = true"
                               placeholder="Ketik nama, nomor HP, atau alamat petani..."
                               autocomplete="off"
                               class="w-full h-10 rounded-lg border border-paper-300 bg-white pl-3 pr-9 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                        <button type="button" x-show="query !== ''" @click="clear()"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-paper-400 hover:text-ink-900 text-xs font-bold px-1 cursor-pointer"
                                title="Hapus pilihan">&times;</button>
                    </div>

                    <div x-show="open" x-cloak
                         class="absolute z-30 mt-1 w-full max-h-60 overflow-y-auto rounded-xl border border-paper-200 bg-white shadow-lg divide-y divide-paper-100">
                        <template x-for="opt in filtered" :key="opt.id">
                            <button type="button" @click="pick(opt)"
                                    class="w-full text-left px-3.5 py-2.5 hover:bg-paper-50 transition flex items-center justify-between gap-2 cursor-pointer">
                                <div class="min-w-0">
                                    <span class="block text-xs font-semibold text-ink-900 truncate" x-text="opt.nama"></span>
                                    <span class="block text-[11px] text-paper-500 truncate" x-text="opt.alamat"></span>
                                </div>
                                <span class="text-[11px] font-mono text-paper-600 shrink-0" x-text="opt.hp"></span>
                            </button>
                        </template>
                        <div x-show="filtered.length === 0" class="px-3.5 py-3 text-xs text-paper-400 text-center">
                            Petani tidak ditemukan. Klik <strong>+ Daftarkan Petani Baru</strong> di kanan atas.
                        </div>
                    </div>
                </div>

                {{-- Mode 2: Input Petani Baru --}}
                <div x-show="modeBaru" x-cloak class="space-y-3 p-3 bg-white rounded-lg border border-paper-200">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-paper-700 mb-1">Nama Lengkap Petani</label>
                            <input type="text" name="tambah_nama_petani" value="{{ old('tambah_nama_petani') }}" placeholder="Contoh: Slamet Riyadi"
                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-paper-700 mb-1">Nomor HP / WhatsApp</label>
                            <input type="tel" name="tambah_nomor_hp" value="{{ old('tambah_nomor_hp') }}" placeholder="0812..."
                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                        <div class="sm:col-span-8">
                            <label class="block text-xs font-medium text-paper-700 mb-1">Alamat</label>
                            <input type="text" name="tambah_alamat" value="{{ old('tambah_alamat') }}" placeholder="Jl. Merdeka No. 5"
                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-paper-700 mb-1">RT</label>
                            <input type="text" name="tambah_rt" value="{{ old('tambah_rt') }}" placeholder="01"
                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-paper-700 mb-1">RW</label>
                            <input type="text" name="tambah_rw" value="{{ old('tambah_rw') }}" placeholder="02"
                                   class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                        </div>
                    </div>
                </div>

                {{-- Detail Produksi & Harga --}}
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1">
                            Hasil Produksi (<span x-text="satuanOtomatis"></span>)
                        </label>
                        <input type="number" step="any" min="0" name="tambah_estimasi_volume_panen" x-model="volume" @input="onVolumeChange()" placeholder="0"
                               class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1">
                            Harga Satuan (Rp/<span x-text="satuanOtomatis"></span>)
                        </label>
                        <input type="number" step="any" min="0" name="tambah_harga_satuan" x-model="hargaSatuan" @input="updateFromSatuan()" placeholder="Opsional"
                               class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1">Harga Total (Rp)</label>
                        <input type="number" step="any" min="0" name="tambah_total_nilai" x-model="totalNilai" @input="updateFromTotal()" placeholder="Otomatis"
                               class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1">Periode Produksi</label>
                        <div class="flex items-center gap-2">
                            <select name="tambah_periode_panen" x-model="tambahPeriodePanen"
                                    class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                @foreach(\App\Support\KomoditasHelper::PERIODE_PRODUKSI_OPTIONS as $pr)
                                    <option value="{{ $pr }}">{{ $pr }}</option>
                                @endforeach
                            </select>
                            <div x-show="tambahPeriodePanen === 'Tahunan'" x-cloak class="flex items-center gap-1.5 shrink-0">
                                <span class="text-xs text-paper-600">Tiap</span>
                                <input type="number" min="1" max="50" step="1" name="tambah_interval_tahun" x-model="tambahIntervalTahun"
                                       class="w-16 h-9 rounded-lg border border-paper-300 bg-white px-2 text-xs font-mono text-ink-900 text-center focus:border-ink-800 focus:outline-none">
                                <span class="text-xs text-paper-600">Thn</span>
                            </div>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1">Periode Survei</label>
                        <input type="hidden" name="tambah_tanggal_pendataan" :value="computedTanggal">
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
        </div>

        <div class="px-4 sm:px-5 py-3.5 border-t border-paper-200 bg-paper-50/60 flex items-center justify-end gap-2.5">
            <a href="{{ $backRoute }}"
               class="px-4 py-2 rounded-lg border border-paper-300 bg-white hover:bg-paper-100 text-xs font-medium text-ink-700 transition">
                Batal
            </a>
            <button type="submit"
                    class="px-5 py-2 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-semibold shadow-xs transition cursor-pointer">
                Simpan Perubahan
            </button>
        </div>
    </form>

    {{-- Tabel Daftar Produsen Penghasil Komoditas Ini (Sama seperti Detail Komoditas) --}}
    <div class="bg-white rounded-xl border border-paper-200 shadow-xs overflow-hidden">
        <div class="px-4 sm:px-5 py-3.5 border-b border-paper-200 bg-paper-50/70 flex items-center justify-between gap-2">
            <h3 class="text-sm font-sans font-semibold text-ink-900">
                Daftar Produsen Penghasil {{ $item->nama }}
            </h3>
            <span class="text-xs text-paper-500 font-mono">({{ $potensiRows->count() }} Data)</span>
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
                                    <a href="{{ route('pendataan.potensi.edit', ['potensi' => $row->id, 'redirect_to' => route('pendataan.komoditas.edit-item', $item)]) }}"
                                       class="text-ink-800 hover:underline font-medium">
                                        Edit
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
                            <td colspan="8" class="px-5 py-8 text-center text-xs text-paper-500">
                                Belum ada produsen tercatat untuk komoditas ini. Anda bisa langsung menghubungkannya lewat form di atas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</x-layouts.app>
