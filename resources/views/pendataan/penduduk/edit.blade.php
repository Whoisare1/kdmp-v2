<x-layouts.app :title="$title" eyebrow="Modul Pendataan">

    <div class="max-w-3xl mx-auto bg-white rounded-2xl border border-paper-200 shadow-xs" x-data="{
        balita: {{ (int) old('balita', $penduduk->balita) }},
        anak: {{ (int) old('anak', $penduduk->anak) }},
        remaja: {{ (int) old('remaja', $penduduk->remaja) }},
        dewasa: {{ (int) old('dewasa', $penduduk->dewasa) }},
        lansia: {{ (int) old('lansia', $penduduk->lansia) }},
        get total() {
            return (parseInt(this.balita) || 0) +
                   (parseInt(this.anak) || 0) +
                   (parseInt(this.remaja) || 0) +
                   (parseInt(this.dewasa) || 0) +
                   (parseInt(this.lansia) || 0);
        }
    }">
        {{-- Header Form --}}
        <div class="px-5 sm:px-7 py-4 sm:py-5 border-b border-paper-200 bg-paper-50/50 rounded-t-2xl flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="min-w-0">
                <a href="{{ route('pendataan.penduduk.index') }}" class="text-xs text-paper-500 hover:text-ink-900 inline-flex items-center gap-1.5 font-medium transition">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    Kembali ke Data Penduduk
                </a>
                <h2 class="text-base sm:text-lg font-sans font-semibold text-ink-900 mt-1">Edit Data Penduduk</h2>
            </div>
            <div class="shrink-0 sm:text-right">
                <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-white border border-paper-200 text-xs font-medium text-ink-800 shadow-2xs">
                    {{ $penduduk->wilayah?->nama ?? $desaAktif?->nama ?? '-' }}
                </span>
                <p class="text-[11px] text-paper-500 mt-1">
                    Kec. {{ $penduduk->wilayah?->parent?->nama ?? 'Juwana' }}, Kab. {{ $penduduk->wilayah?->parent?->parent?->nama ?? 'Pati' }}
                </p>
            </div>
        </div>

        <form action="{{ route('pendataan.penduduk.update', $penduduk) }}" method="POST">
            @csrf
            @method('PUT')

            @include('pendataan.penduduk._form_fields', ['penduduk' => $penduduk])

            {{-- Footer Aksi --}}
            <div class="px-5 sm:px-7 py-4 border-t border-paper-200 bg-paper-50/60 rounded-b-2xl flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5">
                <a href="{{ route('pendataan.penduduk.index') }}" class="w-full sm:w-auto text-center px-4 py-2.5 rounded-lg border border-paper-300 bg-white text-xs font-medium text-ink-700 hover:bg-paper-100 transition">
                    Batal
                </a>
                <button type="submit" class="w-full sm:w-auto text-center px-5 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium shadow-xs transition cursor-pointer">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

</x-layouts.app>
