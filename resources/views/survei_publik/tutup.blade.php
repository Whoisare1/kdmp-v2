<x-layouts.survei-publik :title="$title" :desa="$sesi->wilayah" :sesi="$sesi">

    <div class="rounded-2xl border-2 border-amber-400 bg-gradient-to-b from-amber-50 via-yellow-50/70 to-white shadow-md overflow-hidden">
        <div class="h-2 w-full bg-gradient-to-r from-amber-500 via-yellow-400 to-amber-500"></div>

        <div class="p-6 sm:p-10 text-center">
            <div class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-400 to-yellow-500 text-amber-950 ring-4 ring-amber-200 shadow-sm">
                <svg class="h-8 w-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
            </div>

            <div class="mb-3">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-500/40 bg-amber-300/80 px-3.5 py-1 text-xs font-bold uppercase tracking-wider text-amber-950 shadow-2xs">
                    <span class="h-2 w-2 rounded-full bg-amber-900"></span>
                    Status: {{ $sesi->statusLabel() }}
                </span>
            </div>

            <h1 class="text-xl sm:text-2xl font-sans font-extrabold tracking-tight text-ink-950">
                Tautan Survei Tidak Tersedia
            </h1>

            <p class="mx-auto mt-2.5 max-w-lg text-sm sm:text-base font-medium text-amber-950 leading-relaxed">
                Sesi survei <strong class="font-bold text-ink-950">{{ $sesi->judul }}</strong>
                saat ini berstatus <strong class="font-bold text-ink-950 underline decoration-amber-500 decoration-2 underline-offset-2">{{ $sesi->statusLabel() }}</strong>
                sehingga tidak dapat diisi.
            </p>

            @if($sesi->tanggal_mulai || $sesi->tanggal_selesai)
                <div class="mt-5 inline-flex items-center gap-2 rounded-xl border-2 border-amber-300 bg-amber-100 px-4 py-2.5 text-xs sm:text-sm font-mono font-bold text-amber-950 shadow-2xs">
                    <svg class="h-4 w-4 shrink-0 text-amber-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <span>Jadwal aktif: {{ $sesi->tanggal_mulai ? $sesi->tanggal_mulai->format('d/m/Y') : '...' }} &ndash; {{ $sesi->tanggal_selesai ? $sesi->tanggal_selesai->format('d/m/Y') : '...' }}</span>
                </div>
            @endif
        </div>
    </div>

</x-layouts.survei-publik>
