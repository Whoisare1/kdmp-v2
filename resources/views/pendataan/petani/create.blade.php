<x-layouts.app :title="$title" eyebrow="Data Produsen Desa">

    <div class="max-w-xl mx-auto bg-white rounded-2xl border border-paper-200 shadow-xs">
        <div class="px-5 sm:px-7 py-4 sm:py-5 border-b border-paper-200 bg-paper-50/60 rounded-t-2xl flex items-center justify-between gap-3">
            <div>
                <a href="{{ route('pendataan.petani.index') }}" class="text-xs text-paper-500 hover:text-ink-900 inline-flex items-center gap-1 font-medium">
                    &larr; Kembali ke Data Produsen
                </a>
                <h2 class="text-base sm:text-lg font-sans font-semibold text-ink-900 mt-1">Tambah Data Produsen</h2>
                <p class="text-xs text-paper-500 mt-0.5">Formulir ringkas pencatatan petani atau peternak di desa.</p>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-white border border-paper-200 text-xs font-medium text-ink-800">
                {{ $desaAktif?->nama ?? 'Desa' }}
            </span>
        </div>

        <form action="{{ route('pendataan.petani.store') }}" method="POST">
            @csrf

            <div class="p-5 sm:p-7 space-y-4">
                @if($errors->any())
                    <div class="rounded-xl bg-red-50 border border-red-200 p-3.5 text-xs text-red-800 space-y-1">
                        @foreach($errors->all() as $err)
                            <p>&bull; {{ $err }}</p>
                        @endforeach
                    </div>
                @endif

                <div>
                    <x-speech-input
                        name="nama_lengkap"
                        label="Nama Petani / Pelaku Usaha"
                        :required="true"
                        :value="old('nama_lengkap')"
                        placeholder="Contoh: Wahyu Sunarto"
                    />
                </div>

                <div>
                    <label class="block text-xs font-medium text-paper-700 mb-1.5">
                        Nomor Telepon / HP / WhatsApp
                    </label>
                    <input type="tel" name="nomor_hp" value="{{ old('nomor_hp') }}"
                           placeholder="Contoh: 081234567890"
                           class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-6">
                        <label class="block text-xs font-medium text-paper-700 mb-1.5">Alamat</label>
                        <input type="text" name="alamat" value="{{ old('alamat') }}"
                               placeholder="Jalan / Gang / Lingkungan..."
                               class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm text-ink-900 focus:border-ink-800 focus:outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-paper-700 mb-1.5">RT</label>
                        <input type="text" name="rt" value="{{ old('rt') }}" maxlength="10"
                               placeholder="01"
                               class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-paper-700 mb-1.5">RW</label>
                        <input type="text" name="rw" value="{{ old('rw') }}" maxlength="10"
                               placeholder="02"
                               class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                    </div>
                </div>
            </div>

            <div class="px-5 sm:px-7 py-4 border-t border-paper-200 bg-paper-50/60 rounded-b-2xl flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5">
                <a href="{{ route('pendataan.petani.index') }}"
                   class="w-full sm:w-auto text-center px-4 py-2.5 rounded-lg border border-paper-300 bg-white text-xs font-medium text-ink-700 hover:bg-paper-100 transition">
                    Batal
                </a>
                <button type="submit" name="lanjut_input_komoditas" value="1"
                        class="w-full sm:w-auto text-center px-4 py-2.5 rounded-lg border border-ink-900 bg-white hover:bg-paper-100 text-ink-900 text-xs font-semibold transition cursor-pointer">
                    Simpan &amp; Input Komoditas
                </button>
                <button type="submit"
                        class="w-full sm:w-auto text-center px-5 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-semibold shadow-xs transition cursor-pointer">
                    Simpan Produsen
                </button>
            </div>
        </form>
    </div>

</x-layouts.app>
