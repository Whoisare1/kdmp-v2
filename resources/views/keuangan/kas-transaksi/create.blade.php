<x-layouts.akuntansi title="Tambah Transaksi Kas">

    {{-- ===== Header Banner Gelap ===== --}}
    <x-ui.page-banner
        title="Catat Transaksi Kas Harian"
        eyebrow="Akuntansi · Form Transaksi Kas"
        subtitle="Catat pemasukan kas, pengeluaran operasional, atau mutasi antar rekening kas/bank. Jurnal akuntansi akan terbentuk otomatis."
    >
        <x-slot:actions>
            <a href="{{ route('keuangan.kas-transaksi.index') }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-ink-700 bg-ink-800 px-3 py-2 text-sm font-medium text-paper-100 transition-colors hover:bg-ink-700 hover:text-white">
                <span>&larr; Kembali ke Transaksi Kas</span>
            </a>
        </x-slot:actions>
    </x-ui.page-banner>

    <div class="max-w-3xl" x-data="{ jenis: '{{ old('jenis', 'masuk') }}', kodeAkunLawan: '{{ old('kode_akun_lawan', '') }}', akunAsetSusut: ['1211', '1214', '1216'] }">
        <form action="{{ route('keuangan.kas-transaksi.store') }}" method="POST">
            @csrf

            <div class="rounded-xl border border-paper-300 bg-white p-5 shadow-xs sm:p-6 space-y-5">
                <x-ui.section-header
                    title="Detail Transaksi Kas"
                    subtitle="Pilih jenis transaksi, rekening kas/bank, akun lawan, dan nominal."
                />

                {{-- Jenis Transaksi (Segmented Cards) --}}
                <div>
                    <label class="mb-2 block text-xs font-bold uppercase tracking-wider text-ink-700">
                        Jenis Transaksi <span class="text-merah-500">*</span>
                    </label>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                        <label
                            class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-semibold transition-all"
                            :class="jenis === 'masuk'
                                ? 'border-sawah-500 bg-sawah-100 text-sawah-600 ring-1 ring-sawah-500/40'
                                : 'border-paper-300 bg-paper-50 text-ink-700 hover:border-paper-300'"
                        >
                            <input type="radio" name="jenis" value="masuk" x-model="jenis" class="sr-only">
                            <span class="h-2 w-2 rounded-full bg-sawah-500"></span>
                            <span>Kas Masuk</span>
                        </label>
                        <label
                            class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-semibold transition-all"
                            :class="jenis === 'keluar'
                                ? 'border-merah-500 bg-merah-50 text-merah-600 ring-1 ring-merah-500/40'
                                : 'border-paper-300 bg-paper-50 text-ink-700 hover:border-paper-300'"
                        >
                            <input type="radio" name="jenis" value="keluar" x-model="jenis" class="sr-only">
                            <span class="h-2 w-2 rounded-full bg-merah-500"></span>
                            <span>Kas Keluar</span>
                        </label>
                        <label
                            class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-semibold transition-all"
                            :class="jenis === 'mutasi_antar_kas'
                                ? 'border-merah-500 bg-merah-50 text-merah-600 ring-1 ring-merah-500/30'
                                : 'border-paper-300 bg-paper-50 text-ink-700 hover:border-paper-300'"
                        >
                            <input type="radio" name="jenis" value="mutasi_antar_kas" x-model="jenis" class="sr-only">
                            <span class="h-2 w-2 rounded-full bg-merah-500"></span>
                            <span>Mutasi Antar Kas</span>
                        </label>
                    </div>
                    @error('jenis')
                        <p class="mt-1 text-xs text-merah-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Tanggal & Nilai --}}
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="tanggal" class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">
                            Tanggal Transaksi <span class="text-merah-500">*</span>
                        </label>
                        <input
                            type="date"
                            id="tanggal"
                            name="tanggal"
                            value="{{ old('tanggal', date('Y-m-d')) }}"
                            class="block w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                            required
                        >
                        @error('tanggal')
                            <p class="mt-1 text-xs text-merah-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="nilai" class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">
                            Nilai (Rp) <span class="text-merah-500">*</span>
                        </label>
                        <div class="relative">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                <span class="font-mono text-sm font-semibold text-ink-600">Rp</span>
                            </div>
                            <input
                                type="number"
                                id="nilai"
                                name="nilai"
                                value="{{ old('nilai') }}"
                                min="1"
                                step="0.01"
                                class="block w-full rounded-lg border border-paper-300 bg-paper-50 py-2 pl-9 pr-3 text-right font-mono text-sm font-semibold tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                                required
                            >
                        </div>
                        @error('nilai')
                            <p class="mt-1 text-xs text-merah-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                {{-- Rekening Kas/Bank --}}
                <div>
                    <label for="id_kas_bank" class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700"
                           x-text="jenis === 'mutasi_antar_kas' ? 'Rekening Asal (Keluar) *' : 'Rekening Kas / Bank *'">Rekening Kas / Bank *</label>
                    <select
                        id="id_kas_bank"
                        name="id_kas_bank"
                        class="block w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                        required
                    >
                        <option value="">-- Pilih Rekening Kas/Bank --</option>
                        @foreach($kasBanks as $kas)
                            <option value="{{ $kas->id_kas_bank }}" {{ old('id_kas_bank') == $kas->id_kas_bank ? 'selected' : '' }}>
                                {{ $kas->nama }} {{ $kas->no_rekening ? ' - ' . $kas->no_rekening : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('id_kas_bank')
                        <p class="mt-1 text-xs text-merah-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Kas/Bank Tujuan (Hanya Mutasi) --}}
                <div x-show="jenis === 'mutasi_antar_kas'" x-cloak>
                    <label for="id_kas_bank_tujuan" class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">
                        Rekening Tujuan (Masuk) <span class="text-merah-500">*</span>
                    </label>
                    <select
                        id="id_kas_bank_tujuan"
                        name="id_kas_bank_tujuan"
                        class="block w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                        :required="jenis === 'mutasi_antar_kas'"
                    >
                        <option value="">-- Pilih Rekening Tujuan --</option>
                        @foreach($kasBanks as $kas)
                            <option value="{{ $kas->id_kas_bank }}" {{ old('id_kas_bank_tujuan') == $kas->id_kas_bank ? 'selected' : '' }}>
                                {{ $kas->nama }} {{ $kas->no_rekening ? ' - ' . $kas->no_rekening : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('id_kas_bank_tujuan')
                        <p class="mt-1 text-xs text-merah-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Akun Lawan (Masuk/Keluar) --}}
                <div x-show="jenis !== 'mutasi_antar_kas'" x-cloak>
                    <label for="kode_akun_lawan" class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700"
                           x-text="jenis === 'masuk' ? 'Akun Sumber (Pendapatan / Modal / Lainnya) *' : 'Akun Tujuan (Biaya / Pengeluaran / Lainnya) *'">Akun Lawan *</label>
                    <select
                        id="kode_akun_lawan"
                        name="kode_akun_lawan"
                        x-model="kodeAkunLawan"
                        class="block w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                        :required="jenis !== 'mutasi_antar_kas'"
                    >
                        <option value="">-- Pilih Akun --</option>
                        @foreach($akunLawan as $akun)
                            <option value="{{ $akun->kode_anak }}" {{ old('kode_akun_lawan') == $akun->kode_anak ? 'selected' : '' }}>
                                {{ $akun->kode_anak }} - {{ $akun->nama_rekening }}
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-sm text-ink-700">Pilih akun COA lawan untuk penjurnalan otomatis.</p>
                    @error('kode_akun_lawan')
                        <p class="mt-1 text-xs text-merah-600">{{ $message }}</p>
                    @enderror

                    {{-- Info Penyusutan Aset Tetap (muncul otomatis bila Kas Keluar membeli 1211/1214/1216) --}}
                    <div
                        x-show="jenis === 'keluar' && akunAsetSusut.includes(kodeAkunLawan)"
                        x-cloak
                        class="mt-3 rounded-xl border border-sawah-500/40 bg-sawah-100/50 p-3.5"
                    >
                        <p class="text-xs font-bold uppercase tracking-wider text-sawah-600">
                            Otomatis Tercatat ke Kartu Aset Tetap
                        </p>
                        <p class="mt-0.5 text-xs text-ink-700">
                            Isi umur ekonomis jika ingin langsung ikut penyusutan bulanan otomatis (opsional — dapat diatur/diubah nanti di menu Aset Tetap).
                        </p>
                        <div class="mt-2.5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label for="umur_bulan" class="mb-1 block text-xs font-semibold text-ink-800">Umur Ekonomis (Bulan)</label>
                                <input
                                    type="number"
                                    id="umur_bulan"
                                    name="umur_bulan"
                                    value="{{ old('umur_bulan') }}"
                                    min="0"
                                    step="1"
                                    placeholder="Opsional (mis. 48)"
                                    class="block w-full rounded-lg border border-paper-300 bg-white px-3 py-1.5 text-right font-mono text-sm text-ink-900 focus:border-sawah-500 focus:outline-none"
                                >
                            </div>
                            <div>
                                <label for="nilai_residu" class="mb-1 block text-xs font-semibold text-ink-800">Nilai Residu (Rp)</label>
                                <input
                                    type="number"
                                    id="nilai_residu"
                                    name="nilai_residu"
                                    value="{{ old('nilai_residu', 0) }}"
                                    min="0"
                                    step="1"
                                    placeholder="0"
                                    class="block w-full rounded-lg border border-paper-300 bg-white px-3 py-1.5 text-right font-mono text-sm text-ink-900 focus:border-sawah-500 focus:outline-none"
                                >
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Keterangan --}}
                <div>
                    <label for="keterangan" class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">
                        Keterangan <span class="text-merah-500">*</span>
                    </label>
                    <textarea
                        id="keterangan"
                        name="keterangan"
                        rows="3"
                        placeholder="Tuliskan uraian singkat transaksi kas..."
                        class="block w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                        required
                    >{{ old('keterangan') }}</textarea>
                    @error('keterangan')
                        <p class="mt-1 text-xs text-merah-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <x-ui.form-footer
                submitLabel="Simpan Transaksi"
                :cancelUrl="route('keuangan.kas-transaksi.index')"
                cancelLabel="Batal"
            />
        </form>
    </div>

</x-layouts.akuntansi>
