@props([
    'title' => 'Survei Desa',
    'desa' => null,
    'sesi' => null,
])

<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} &mdash; Ngobar</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600&family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
</head>
<body class="min-h-full bg-[#f6f5ec] font-sans text-ink-900 antialiased flex flex-col">

    <header class="border-b border-paper-200 bg-white/95 backdrop-blur-sm sticky top-0 z-30 shadow-2xs">
        <div class="max-w-3xl mx-auto px-3 sm:px-6 py-3 sm:py-3.5 flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
                <span class="flex h-8 w-8 sm:h-9 sm:w-9 shrink-0 items-center justify-center rounded-lg bg-ink-950 font-display text-sm sm:text-base font-bold text-padi-500 shadow-xs">
                    N
                </span>
                <div class="min-w-0">
                    <p class="font-sans text-xs sm:text-sm font-semibold text-ink-900 truncate">Ngobar &bull; Survei Desa</p>
                    <p class="text-[11px] text-paper-500 truncate">
                        {{ $desa?->nama ?? 'Desa' }}
                        @if($desa?->parent)
                            &middot; Kec. {{ $desa->parent->nama }}
                        @endif
                    </p>
                </div>
            </div>

            @if($sesi)
                @php $sesiTerbuka = $sesi->isTerbuka(); @endphp
                <span class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[10.5px] sm:text-[11px] font-bold whitespace-nowrap {{ $sesiTerbuka ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-amber-400 bg-amber-100 text-amber-950' }}">
                    <span class="w-1.5 h-1.5 sm:w-2 sm:h-2 rounded-full {{ $sesiTerbuka ? 'bg-emerald-500' : 'bg-amber-600' }}"></span>
                    {{ $sesi->jadwalLabel() }} &middot; {{ $sesi->tahun }}
                </span>
            @endif
        </div>
    </header>

    <main class="survei-publik-scope flex-1 w-full max-w-3xl mx-auto px-3 sm:px-6 py-4 sm:py-9">
        @if(session('error'))
            <div class="mb-5 rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-800 shadow-xs">
                {{ session('error') }}
            </div>
        @endif

        {{ $slot }}
    </main>

    <footer class="border-t border-paper-200 bg-white/70 py-4 text-center text-[11px] text-paper-500">
        Ngobar &mdash; Sistem Pendataan &amp; Survei Mandiri Desa
    </footer>

    <x-confirm-modal />
    @stack('scripts')
</body>
</html>
