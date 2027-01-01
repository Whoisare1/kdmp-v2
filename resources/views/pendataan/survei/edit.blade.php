<x-layouts.app :title="$title" eyebrow="Modul Pendataan">

    <div class="mb-5">
        <a href="{{ route('pendataan.survei.show', $sesi) }}" class="text-xs text-paper-500 hover:text-ink-900 inline-flex items-center gap-1.5 font-medium transition">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            Kembali ke Detail Sesi Survei
        </a>
        <h2 class="text-lg sm:text-xl font-sans font-semibold text-ink-900 mt-2">Edit Pengaturan Sesi Survei</h2>
        <p class="text-xs text-paper-500 mt-0.5">{{ $sesi->judul }}</p>
    </div>

    <div class="bg-white rounded-2xl border border-paper-200 shadow-xs">
        <form action="{{ route('pendataan.survei.update', $sesi) }}" method="POST">
            @csrf
            @method('PUT')

            @include('pendataan.survei._form', ['sesi' => $sesi])

            <div class="px-5 sm:px-7 py-4 border-t border-paper-200 bg-paper-50/60 rounded-b-2xl flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5">
                <a href="{{ route('pendataan.survei.show', $sesi) }}" class="w-full sm:w-auto text-center px-4 py-2.5 rounded-lg border border-paper-300 bg-white text-xs font-medium text-ink-700 hover:bg-paper-100 transition">
                    Batal
                </a>
                <button type="submit" class="w-full sm:w-auto text-center px-5 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium shadow-xs transition cursor-pointer">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

</x-layouts.app>
