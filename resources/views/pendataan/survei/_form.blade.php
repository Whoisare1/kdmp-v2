@php
    $selectedJenis = old('jenis_survei', $sesi?->jenis_survei ?? 'komoditas');
    $selectedStatus = old('status', $sesi?->status ?? 'aktif');
    $selectedBulan = old('bulan', $sesi?->bulan ?? (int) date('n'));
    $selectedTahun = old('tahun', $sesi?->tahun ?? (int) date('Y'));
    $selectedJadwal = old('periode_jadwal', $sesi?->periode_jadwal ?? ($defaultJadwal ?? 'awal_tahun'));
    $namaDesa = $desaAktif?->nama ?? 'Desa';
@endphp

<div class="p-5 sm:p-7 space-y-6" x-data="{
    jadwal: {{ Js::from($selectedJadwal) }},
    bulan: {{ Js::from((string) $selectedBulan) }},
    tahun: {{ (int) $selectedTahun }},
    applyJadwalPreset(val) {
        this.jadwal = val;
        if (val === 'awal_tahun') {
            this.bulan = '1';
        } else if (val === 'akhir_tahun') {
            this.bulan = '12';
        }
    }
}">
    {{-- Jadwal Sesi Survei --}}
    <div class="space-y-3">
        <label class="block text-xs font-semibold text-ink-900 uppercase tracking-wider">
            Jadwal Sesi Survei <span class="text-red-500">*</span>
        </label>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <label @click="applyJadwalPreset('awal_tahun')"
                   class="relative flex flex-col p-3.5 rounded-xl border cursor-pointer transition hover:border-ink-800"
                   :class="jadwal === 'awal_tahun' ? 'border-ink-900 bg-paper-50/70' : 'border-paper-200 bg-white'">
                <div class="flex items-center justify-between gap-2 mb-1">
                    <span class="text-xs font-semibold text-ink-900">Survei Awal Tahun</span>
                    <input type="radio" name="periode_jadwal" value="awal_tahun" x-model="jadwal" class="text-ink-900 focus:ring-ink-800">
                </div>
                <p class="text-[11px] text-paper-500">Semester 1 (Januari)</p>
            </label>

            <label @click="applyJadwalPreset('akhir_tahun')"
                   class="relative flex flex-col p-3.5 rounded-xl border cursor-pointer transition hover:border-ink-800"
                   :class="jadwal === 'akhir_tahun' ? 'border-ink-900 bg-paper-50/70' : 'border-paper-200 bg-white'">
                <div class="flex items-center justify-between gap-2 mb-1">
                    <span class="text-xs font-semibold text-ink-900">Survei Akhir Tahun</span>
                    <input type="radio" name="periode_jadwal" value="akhir_tahun" x-model="jadwal" class="text-ink-900 focus:ring-ink-800">
                </div>
                <p class="text-[11px] text-paper-500">Semester 2 (Desember)</p>
            </label>

            <label @click="applyJadwalPreset('khusus')"
                   class="relative flex flex-col p-3.5 rounded-xl border cursor-pointer transition hover:border-ink-800"
                   :class="jadwal === 'khusus' ? 'border-ink-900 bg-paper-50/70' : 'border-paper-200 bg-white'">
                <div class="flex items-center justify-between gap-2 mb-1">
                    <span class="text-xs font-semibold text-ink-900">Jadwal Khusus</span>
                    <input type="radio" name="periode_jadwal" value="khusus" x-model="jadwal" class="text-ink-900 focus:ring-ink-800">
                </div>
                <p class="text-[11px] text-paper-500">Sewaktu-waktu</p>
            </label>
        </div>
        @error('periode_jadwal') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
    </div>

    {{-- Judul & Periode --}}
    <div class="pt-6 border-t border-paper-200 space-y-4">
        <x-speech-input
            name="judul"
            label="Judul Sesi Survei"
            :required="true"
            :value="old('judul', $sesi?->judul ?? $defaultJudul ?? '')"
            placeholder="Contoh: Survei Awal Tahun {{ $namaDesa }} 2026"
        />

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
            <div>
                <label class="block text-xs font-medium text-paper-700 mb-1.5">Bulan Periode</label>
                <select name="bulan" x-model="bulan" class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                    <option value="">Tanpa Bulan Spesifik</option>
                    @foreach($bulanList as $num => $nama)
                        <option value="{{ $num }}" @selected((int) $selectedBulan === (int) $num)>{{ $nama }}</option>
                    @endforeach
                </select>
                @error('bulan') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-paper-700 mb-1.5">
                    Tahun Periode <span class="text-red-500">*</span>
                </label>
                <input type="number" name="tahun" x-model="tahun" value="{{ $selectedTahun }}" min="2000" max="2100" required
                       class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm font-mono bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                @error('tahun') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
            </div>
        </div>
    </div>

    {{-- Target Pengisi Kuesioner --}}
    @php
        $isJenisLocked = (bool) $sesi;
        $activeJenis = $isJenisLocked ? $sesi->jenis_survei : $selectedJenis;
        $jenisOptions = [
            [
                'value' => 'komoditas',
                'title' => '1. Survei Potensi Komoditas Desa',
                'badge' => 'Komoditas & Produksi Desa',
            ],
            [
                'value' => 'penduduk',
                'title' => '2. Survei Jumlah Warga & Kebutuhan Dasar',
                'badge' => 'Data Warga Tingkat Desa',
            ],
        ];
    @endphp
    <div class="pt-6 border-t border-paper-200 space-y-3" x-data="{ jenis: {{ Js::from($activeJenis) }} }">
        <div class="flex items-center justify-between gap-2">
            <label class="block text-xs font-semibold text-ink-900 uppercase tracking-wider">
                Jenis Kuesioner <span class="text-red-500">*</span>
            </label>
            @if($isJenisLocked)
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-paper-100 border border-paper-200 text-[10px] font-medium text-paper-600">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    Terkunci
                </span>
            @endif
        </div>

        @if($isJenisLocked)
            <input type="hidden" name="jenis_survei" value="{{ $sesi->jenis_survei }}">
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            @foreach($jenisOptions as $opt)
                @php $isSelectedOpt = $activeJenis === $opt['value']; @endphp
                <label class="relative flex flex-col p-4 rounded-xl border transition {{ $isJenisLocked ? 'cursor-not-allowed select-none ' . ($isSelectedOpt ? 'border-ink-900 bg-paper-50/70' : 'border-paper-200 bg-paper-50/30 opacity-55') : 'cursor-pointer hover:border-ink-800' }}"
                       @if(! $isJenisLocked)
                           :class="jenis === '{{ $opt['value'] }}' ? 'border-ink-900 bg-paper-50/70' : 'border-paper-200 bg-white'"
                       @endif>
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <span class="text-xs font-semibold text-ink-900">{{ $opt['title'] }}</span>
                        <input type="radio"
                               @if(! $isJenisLocked) name="jenis_survei" x-model="jenis" @else disabled @checked($isSelectedOpt) @endif
                               value="{{ $opt['value'] }}"
                               class="text-ink-900 focus:ring-ink-800 {{ $isJenisLocked ? 'cursor-not-allowed' : '' }}">
                    </div>
                    <span class="inline-flex w-fit items-center px-2 py-0.5 rounded bg-paper-100 text-ink-700 border border-paper-200 text-[10px] font-medium">
                        {{ $opt['badge'] }}
                    </span>
                </label>
            @endforeach
        </div>
        @error('jenis_survei') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
    </div>

    {{-- Status & Jadwal Buka Link --}}
    <div class="pt-6 border-t border-paper-200 space-y-4">
        <h3 class="text-xs font-semibold text-ink-900 uppercase tracking-wider">Pengaturan Akses &amp; Batas Tanggal</h3>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-start">
            <div>
                <label class="block text-xs font-medium text-paper-700 mb-1.5">
                    Status Tautan <span class="text-red-500">*</span>
                </label>
                <select name="status" required class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                    <option value="aktif" @selected($selectedStatus === 'aktif')>Aktif (Bisa Diisi)</option>
                    <option value="ditutup" @selected($selectedStatus === 'ditutup')>Ditutup</option>
                </select>
                @error('status') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-paper-700 mb-1.5">Tanggal Mulai (Opsional)</label>
                <input type="date" name="tanggal_mulai" value="{{ old('tanggal_mulai', $sesi?->tanggal_mulai?->format('Y-m-d')) }}"
                       class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                @error('tanggal_mulai') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-paper-700 mb-1.5">Tanggal Selesai (Opsional)</label>
                <input type="date" name="tanggal_selesai" value="{{ old('tanggal_selesai', $sesi?->tanggal_selesai?->format('Y-m-d')) }}"
                       class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                @error('tanggal_selesai') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <x-speech-input
            name="catatan"
            type="textarea"
            :rows="2"
            label="Panduan Pengisian untuk Responden (Opsional)"
            :value="old('catatan', $sesi?->catatan ?? '')"
            placeholder="Contoh: Silakan isi perkiraan hasil panen dan bulan panen sesuai kondisi kebun/sawah terbaru."
        />
    </div>

    @if(! $sesi)
        @php
            $oldCustomList = old('custom_pertanyaan', []);
        @endphp
        {{-- Pertanyaan Custom Awal --}}
        <div class="pt-6 border-t border-paper-200 space-y-4" x-data="sessionCustomBuilder()">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <h3 class="text-xs font-semibold text-ink-900 uppercase tracking-wider">
                    Pertanyaan Custom Tambahan (Opsional)
                </h3>
                <button type="button" @click="addRow()"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg border border-paper-300 bg-paper-50 hover:bg-paper-100 text-xs font-medium text-ink-900 transition cursor-pointer shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Tambah Pertanyaan Custom
                </button>
            </div>

            <template x-if="rows.length === 0">
                <p class="text-xs text-paper-400">
                    Belum ada pertanyaan custom.
                </p>
            </template>

            <div class="space-y-3" x-show="rows.length > 0" x-cloak>
                <template x-for="(row, idx) in rows" :key="row.uid">
                    <div class="p-4 rounded-xl border border-paper-200 bg-paper-50/70 space-y-3">
                        <div class="flex items-center justify-between gap-2 border-b border-paper-200 pb-2">
                            <span class="text-xs font-semibold text-ink-900" x-text="'Pertanyaan Custom #' + (idx + 1)"></span>
                            <button type="button" @click="removeRow(idx)" class="text-xs text-red-600 hover:underline cursor-pointer">
                                Hapus
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-start">
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-medium text-paper-700 mb-1">Teks Pertanyaan <span class="text-red-500">*</span></label>
                                <input type="text" :name="'custom_pertanyaan[' + idx + '][teks_pertanyaan]'" x-model="row.teks_pertanyaan" required
                                       placeholder="Contoh: Apa kendala utama di lapangan saat ini?"
                                       class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-paper-700 mb-1">Tipe Jawaban <span class="text-red-500">*</span></label>
                                <select :name="'custom_pertanyaan[' + idx + '][tipe_jawaban]'" x-model="row.tipe_jawaban" @change="ensureOptions(row)"
                                        class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                                    @foreach(($tipeCustomLabels ?? \App\Models\Pendataan\SurveiPertanyaanCustom::TIPE_LABELS) as $kode => $label)
                                        <option value="{{ $kode }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center">
                            <div class="sm:col-span-2">
                                <input type="text" :name="'custom_pertanyaan[' + idx + '][deskripsi]'" x-model="row.deskripsi"
                                       placeholder="Petunjuk singkat di bawah pertanyaan (Opsional)..."
                                       class="w-full h-9 rounded-lg border border-paper-300 px-3 text-xs bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                            </div>
                            <label class="inline-flex items-center gap-2 text-xs text-ink-800 cursor-pointer select-none">
                                <input type="checkbox" :name="'custom_pertanyaan[' + idx + '][wajib]'" value="1" x-model="row.wajib"
                                       class="rounded border-paper-300 text-ink-900 focus:ring-ink-800">
                                <span>Wajib diisi responden</span>
                            </label>
                        </div>

                        <div x-show="row.tipe_jawaban === 'pilihan_ganda' || row.tipe_jawaban === 'kotak_centang'" x-cloak
                             class="p-3 rounded-lg bg-white border border-paper-200 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-semibold text-ink-800">Opsi Pilihan Jawaban (Minimal 2)</span>
                                <button type="button" @click="row.opsi.push('')" class="text-[11px] font-medium text-ink-900 hover:underline cursor-pointer">
                                    + Tambah Opsi
                                </button>
                            </div>
                            <div class="space-y-1.5">
                                <template x-for="(opt, oIdx) in row.opsi" :key="oIdx">
                                    <div class="flex items-center gap-2">
                                        <span class="text-[11px] font-mono text-paper-400 w-5 text-right" x-text="(oIdx + 1) + '.'"></span>
                                        <input type="text" :name="'custom_pertanyaan[' + idx + '][opsi_pilihan][]'" x-model="row.opsi[oIdx]"
                                               placeholder="Ketik pilihan jawaban..."
                                               class="flex-1 h-8 rounded-lg border border-paper-300 px-2.5 text-xs bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                                        <button type="button" x-show="row.opsi.length > 2" @click="row.opsi.splice(oIdx, 1)"
                                                class="text-xs text-paper-400 hover:text-red-600 px-1.5 cursor-pointer" title="Hapus opsi">
                                            &times;
                                        </button>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        @push('scripts')
        <script>
            function sessionCustomBuilder() {
                const oldRows = @json($oldCustomList);
                let uid = 1;
                const makeRow = (old = null) => {
                    const rawOpsi = Array.isArray(old?.opsi_pilihan) ? old.opsi_pilihan : [];
                    return {
                        uid: uid++,
                        teks_pertanyaan: old?.teks_pertanyaan || '',
                        deskripsi: old?.deskripsi || '',
                        tipe_jawaban: old?.tipe_jawaban || 'teks_singkat',
                        wajib: Boolean(Number(old?.wajib || 0)),
                        opsi: rawOpsi.length >= 2 ? [...rawOpsi] : ['', ''],
                    };
                };

                return {
                    rows: Array.isArray(oldRows) && oldRows.length > 0 ? oldRows.map(r => makeRow(r)) : [],
                    addRow() {
                        this.rows.push(makeRow());
                    },
                    removeRow(idx) {
                        this.rows.splice(idx, 1);
                    },
                    ensureOptions(row) {
                        if ((row.tipe_jawaban === 'pilihan_ganda' || row.tipe_jawaban === 'kotak_centang') && row.opsi.length < 2) {
                            while (row.opsi.length < 2) row.opsi.push('');
                        }
                    },
                };
            }
        </script>
        @endpush
    @elseif(empty($inline))
        <div class="p-3.5 rounded-xl bg-paper-50 border border-paper-200 text-xs text-paper-600">
            Ingin menambah, mengedit, atau menghapus pertanyaan komoditas dan pertanyaan custom? Silakan kelola di halaman
            <a href="{{ route('pendataan.survei.show', $sesi) }}" class="font-semibold text-ink-900 underline">Detail Sesi Survei</a>.
        </div>
    @endif
</div>
