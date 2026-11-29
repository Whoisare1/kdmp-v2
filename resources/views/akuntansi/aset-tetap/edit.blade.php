<x-layouts.akuntansi title="Edit Aset Tetap">

    {{-- ===== Header Banner Gelap ===== --}}
    <x-ui.page-banner
        title="Edit Aset Tetap"
        eyebrow="Akuntansi · Manajemen Aset"
        :subtitle="$terkunciPerolehan
            ? 'Perbarui informasi aset tetap. Tanggal dan nilai perolehan dikunci karena aset sudah pernah disusutkan.'
            : 'Perbarui informasi aset tetap. Tanggal dan nilai perolehan masih dapat diubah karena aset belum pernah disusutkan.'"
        :count="$aset->kode_aset"
    >
        <x-slot:actions>
            <a href="{{ route('akuntansi.aset-tetap.index') }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-ink-700 bg-ink-800 px-3 py-2 text-sm font-medium text-paper-100 transition-colors hover:bg-ink-700 hover:text-white">
                <span>&larr; Kembali ke Daftar Aset</span>
            </a>
        </x-slot:actions>
    </x-ui.page-banner>

    @if($errors->any())
        <div class="mb-5 rounded-xl border border-merah-400 border-l-4 border-l-merah-500 bg-merah-50 px-4 py-3 text-sm text-merah-600">
            <ul class="list-inside list-disc space-y-1">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('akuntansi.aset-tetap.update', $aset->id_aset) }}">
        @csrf
        @method('PUT')
        @idempotency

        <div class="rounded-xl border border-paper-300 bg-white p-5 shadow-xs sm:p-6">
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">

                {{-- Informasi Fisik Aset --}}
                <div class="space-y-4">
                    <x-ui.section-header title="Informasi Fisik" subtitle="Identitas, kategori, dan status pemakaian aset" />

                    <div>
                        <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Kode Aset</label>
                        <input type="text" value="{{ $aset->kode_aset }}" disabled
                               class="w-full cursor-not-allowed rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm text-ink-600">
                        <p class="mt-1 text-sm text-ink-700">* Kode aset tidak dapat diubah</p>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Nama Aset <span class="text-merah-500">*</span></label>
                        <input type="text" name="nama_aset" value="{{ old('nama_aset', $aset->nama_aset) }}" required
                               class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Kategori / Kelompok <span class="text-merah-500">*</span></label>
                        @php $katVal = strtolower((string) old('kategori', $aset->kategori)); @endphp
                        <select name="kategori" id="kategori_aset" required class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                            @foreach($kategoriList as $kode => $label)
                                <option value="{{ $kode }}" @selected($katVal === $kode)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Status Aset <span class="text-merah-500">*</span></label>
                        @php $statusVal = strtolower((string) old('status', $aset->status)); @endphp
                        <select name="status" required class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                            <option value="aktif" @selected($statusVal === 'aktif')>Aktif (Disusutkan sesuai umur bulan)</option>
                            <option value="habis_susut" @selected($statusVal === 'habis_susut')>Habis Susut</option>
                            <option value="dilepas" @selected($statusVal === 'dilepas')>Dilepas / Dijual / Rusak Berat (Hentikan Penyusutan)</option>
                        </select>
                    </div>
                </div>

                {{-- Informasi Nilai & Akuntansi --}}
                <div class="space-y-4">
                    <x-ui.section-header title="Informasi Nilai & Akuntansi" subtitle="Nilai perolehan, umur ekonomis, dan pemetaan COA" />

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Tanggal Perolehan <span class="text-merah-500">*</span></label>
                            @if($terkunciPerolehan)
                                <input type="date" value="{{ $aset->tgl_perolehan->format('Y-m-d') }}" disabled
                                       class="w-full cursor-not-allowed rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm tabular-nums text-ink-600">
                            @else
                                <input type="date" name="tgl_perolehan" value="{{ old('tgl_perolehan', $aset->tgl_perolehan->format('Y-m-d')) }}" required
                                       class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                            @endif
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Umur Ekonomis (Bulan)</label>
                            <input type="number" name="umur_bulan" id="umur_bulan" value="{{ old('umur_bulan', $aset->umur_bulan) }}" min="0"
                                   class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-right font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                            <p id="tanah_hint" class="mt-1 hidden text-sm text-ink-700">Tanah tidak disusutkan (umur bulan = 0).</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Nilai Perolehan (Rp) <span class="text-merah-500">*</span></label>
                            @if($terkunciPerolehan)
                                <input type="text" value="{{ number_format($aset->nilai_perolehan, 0, ',', '.') }}" disabled
                                       class="w-full cursor-not-allowed rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-right font-mono text-sm tabular-nums text-ink-600">
                            @else
                                <input type="number" name="nilai_perolehan" value="{{ old('nilai_perolehan', (int) $aset->nilai_perolehan) }}" required min="0" step="1"
                                       class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-right font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                            @endif
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Nilai Residu (Rp) <span class="text-merah-500">*</span></label>
                            <input type="number" name="nilai_residu" value="{{ old('nilai_residu', (int) $aset->nilai_residu) }}" required min="0" step="1"
                                   class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-right font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Akun Buku Besar (Aset Tetap) <span class="text-merah-500">*</span></label>
                        <select name="kode_akun_aset" required class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                            <option value="">-- Pilih Akun Aset --</option>
                            @foreach($akunAset as $akun)
                                <option value="{{ $akun->kode_anak }}" @selected(old('kode_akun_aset', $aset->kode_akun_aset) == $akun->kode_anak)>
                                    {{ $akun->kode_anak }} - {{ $akun->nama_rekening }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div id="wrap_akun_akum">
                        <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Akun Akumulasi Penyusutan</label>
                        <select name="kode_akun_akum" id="kode_akun_akum" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                            <option value="">-- Pilih Akun Akumulasi (Kosongkan untuk Tanah) --</option>
                            @foreach($akunAkum as $akun)
                                <option value="{{ $akun->kode_anak }}" @selected(old('kode_akun_akum', $aset->kode_akun_akum) == $akun->kode_anak)>
                                    {{ $akun->kode_anak }} - {{ $akun->nama_rekening }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div id="wrap_akun_biaya">
                        <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Akun Biaya Penyusutan</label>
                        <select name="kode_akun_biaya" id="kode_akun_biaya" class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                            <option value="">-- Pilih Akun Biaya (Kosongkan untuk Tanah) --</option>
                            @foreach($akunBiaya as $akun)
                                <option value="{{ $akun->kode_anak }}" @selected(old('kode_akun_biaya', $aset->kode_akun_biaya) == $akun->kode_anak)>
                                    {{ $akun->kode_anak }} - {{ $akun->nama_rekening }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

            </div>
        </div>

        <x-ui.form-footer
            submitLabel="Simpan Perubahan"
            :cancelUrl="route('akuntansi.aset-tetap.index')"
            cancelLabel="Batal"
        />
    </form>

    @include('akuntansi.aset-tetap._kategori-script')

</x-layouts.akuntansi>
