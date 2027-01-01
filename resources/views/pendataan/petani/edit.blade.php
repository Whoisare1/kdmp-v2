<x-layouts.app :title="$title" eyebrow="Data Produsen Desa">

    <div class="max-w-2xl mx-auto space-y-6">
        <div class="bg-white rounded-2xl border border-paper-200 shadow-xs">
            <div class="px-5 sm:px-7 py-4 sm:py-5 border-b border-paper-200 bg-paper-50/60 rounded-t-2xl flex items-center justify-between gap-3">
                <div>
                    <a href="{{ route('pendataan.petani.show', $petani) }}" class="text-xs text-paper-500 hover:text-ink-900 inline-flex items-center gap-1 font-medium">
                        &larr; Kembali ke Detail Produsen
                    </a>
                    <h2 class="text-base sm:text-lg font-sans font-semibold text-ink-900 mt-1">
                        Ubah Data Produsen: {{ $petani->nama_lengkap }}
                    </h2>
                </div>
                <span class="px-2.5 py-1 rounded-lg bg-white border border-paper-200 text-xs font-medium text-ink-800">
                    {{ $desaAktif?->nama ?? 'Desa' }}
                </span>
            </div>

            <form action="{{ route('pendataan.petani.update', $petani) }}" method="POST">
                @csrf
                @method('PUT')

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
                            :value="old('nama_lengkap', $petani->nama_lengkap)"
                            placeholder="Contoh: Wahyu Sunarto"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-paper-700 mb-1.5">
                            Nomor Telepon / HP / WhatsApp
                        </label>
                        <input type="tel" name="nomor_hp" value="{{ old('nomor_hp', $petani->nomor_hp) }}"
                               placeholder="081234567890"
                               class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                        <div class="sm:col-span-6">
                            <label class="block text-xs font-medium text-paper-700 mb-1.5">Alamat</label>
                            <input type="text" name="alamat" value="{{ old('alamat', $petani->alamat) }}"
                                   placeholder="Jalan / Gang / Lingkungan..."
                                   class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm text-ink-900 focus:border-ink-800 focus:outline-none">
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-medium text-paper-700 mb-1.5">RT</label>
                            <input type="text" name="rt" value="{{ old('rt', $petani->rt) }}" maxlength="10"
                                   placeholder="01"
                                   class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-medium text-paper-700 mb-1.5">RW</label>
                            <input type="text" name="rw" value="{{ old('rw', $petani->rw) }}" maxlength="10"
                                   placeholder="02"
                                   class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm font-mono text-ink-900 focus:border-ink-800 focus:outline-none">
                        </div>
                    </div>
                </div>

                <div class="px-5 sm:px-7 py-4 border-t border-paper-200 bg-paper-50/60 rounded-b-2xl flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5">
                    <a href="{{ route('pendataan.petani.show', $petani) }}"
                       class="w-full sm:w-auto text-center px-4 py-2.5 rounded-lg border border-paper-300 bg-white text-xs font-medium text-ink-700 hover:bg-paper-100 transition">
                        Batal
                    </a>
                    <button type="submit"
                            class="w-full sm:w-auto text-center px-5 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-semibold shadow-xs transition cursor-pointer">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>

        {{-- Ringkasan Komoditas yang Dihasilkan --}}
        <div class="bg-white rounded-2xl border border-paper-200 shadow-xs overflow-hidden">
            <div class="px-5 py-3.5 border-b border-paper-200 bg-paper-50/60 flex items-center justify-between">
                <h3 class="text-xs font-semibold uppercase tracking-wider text-ink-900">Komoditas Produsen Ini</h3>
                <a href="{{ route('pendataan.potensi.create', ['petani_id' => $petani->id, 'redirect_to' => route('pendataan.petani.edit', $petani)]) }}"
                   class="text-xs font-semibold text-emerald-700 hover:underline">
                    + Tambah Komoditas
                </a>
            </div>
            <div class="divide-y divide-paper-100">
                @forelse($petani->items as $it)
                    <div class="px-5 py-3 flex items-center justify-between gap-3 text-xs">
                        <div>
                            <p class="font-semibold text-ink-900">{{ $it->nama }}</p>
                            <p class="text-[11px] text-paper-500">{{ $it->masterKomoditas?->kategori?->nama }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="font-mono font-semibold text-emerald-800">
                                {{ \App\Support\KomoditasHelper::formatVolume((float) $it->pivot->estimasi_volume_panen, $it->pivot->satuan) }}
                            </span>
                            <a href="{{ route('pendataan.potensi.edit', ['potensi' => $it->pivot->id, 'redirect_to' => route('pendataan.petani.edit', $petani)]) }}"
                               class="text-ink-800 hover:underline font-medium">
                                Ubah
                            </a>
                        </div>
                    </div>
                @empty
                    <p class="px-5 py-6 text-center text-xs text-paper-400">Belum ada komoditas yang terhubung.</p>
                @endforelse
            </div>
        </div>
    </div>

</x-layouts.app>
