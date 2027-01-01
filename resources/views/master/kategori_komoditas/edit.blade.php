<x-layouts.app :title="$title" eyebrow="Master Data Komoditas">

    <div class="max-w-2xl mx-auto bg-white rounded-2xl border border-paper-200 shadow-xs overflow-hidden">
        <div class="px-5 sm:px-7 py-4 sm:py-5 border-b border-paper-200 bg-paper-50/60">
            <a href="{{ route('master.kategori-komoditas.index') }}" class="text-xs text-paper-500 hover:text-ink-900 font-medium">&larr; Kembali ke Kategori Komoditas</a>
            <h2 class="text-base sm:text-lg font-sans font-semibold text-ink-900 mt-1">Edit Kategori Komoditas</h2>
        </div>

        <form action="{{ route('master.kategori-komoditas.update', $item) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="p-5 sm:p-7 space-y-4">
                <div>
                    <x-speech-input
                        name="kode"
                        label="Kode Kategori"
                        :required="true"
                        :value="old('kode', $item->kode)"
                        autoformat="KODE"
                    />
                </div>

                <div>
                    <x-speech-input
                        name="nama"
                        label="Nama Kategori"
                        :required="true"
                        :value="old('nama', $item->nama)"
                    />
                </div>

                <div class="flex items-center gap-2 pt-1">
                    <input type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $item->is_active)) class="rounded border-paper-300 text-ink-900 focus:ring-ink-800">
                    <label for="is_active" class="text-sm text-ink-800">Kategori Aktif</label>
                </div>
            </div>

            <div class="px-5 sm:px-7 py-4 border-t border-paper-200 bg-paper-50/60 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5">
                <a href="{{ route('master.kategori-komoditas.index') }}" class="w-full sm:w-auto text-center px-4 py-2.5 rounded-lg border border-paper-300 bg-white text-xs font-medium text-ink-700 hover:bg-paper-100 transition">
                    Batal
                </a>
                <button type="submit" class="w-full sm:w-auto text-center px-5 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white font-medium text-xs shadow-xs transition cursor-pointer">
                    Perbarui Kategori
                </button>
            </div>
        </form>
    </div>

</x-layouts.app>
