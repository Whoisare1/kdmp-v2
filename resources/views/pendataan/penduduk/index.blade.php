<x-layouts.app :title="$title">

    @if(session('success'))
        <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-800 shadow-xs">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="mb-4 rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-800 shadow-xs">
            {{ session('error') }}
        </div>
    @endif

    <div class="mb-5 sm:mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-paper-200 text-ink-800">
                    {{ $desaAktif?->nama ?? 'Desa' }}
                </span>
                <span class="text-xs text-paper-500">
                    Kec. {{ $desaAktif?->parent?->nama ?? 'Juwana' }}, Kab. {{ $desaAktif?->parent?->parent?->nama ?? 'Pati' }}
                </span>
            </div>
            <h2 class="text-lg sm:text-xl font-sans font-semibold text-ink-900">Pendataan Penduduk: {{ $desaAktif?->nama ?? 'Desa' }}</h2>
        </div>

        <div>
            <a href="{{ route('pendataan.penduduk.create') }}" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-ink-900 hover:bg-ink-800 text-white font-medium text-xs shadow-xs transition text-center shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Input Data Penduduk
            </a>
        </div>
    </div>

    {{-- Antrean Kiriman Survei Penduduk Menunggu Persetujuan --}}
    @if($pendingRespon->isNotEmpty())
        <div class="mb-6 rounded-xl border border-paper-200 bg-white shadow-xs overflow-hidden">
            <div class="px-5 py-3.5 border-b border-paper-200 bg-paper-50/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h3 class="text-sm font-sans font-semibold text-ink-900">Kiriman Survei Penduduk Menunggu Persetujuan</h3>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-padi-100 text-padi-600 border border-padi-500/25">
                        <span class="w-1.5 h-1.5 rounded-full bg-padi-500"></span>
                        {{ $pendingRespon->count() }} Menunggu
                    </span>
                </div>
                <p class="text-[11px] text-paper-500">
                    Belum dihitung ke Data Penduduk resmi sebelum Anda klik <strong class="text-ink-800 font-medium">Setujui</strong>.
                </p>
            </div>

            <div class="table-responsive-wrapper">
                <table class="w-full min-w-[860px] text-left text-sm">
                    <thead class="border-b border-paper-100 bg-paper-50/40 text-[10px] uppercase tracking-wider text-paper-500 font-medium">
                        <tr>
                            <th class="px-5 py-2.5">RT / RW &amp; Petugas</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Balita</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Anak</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Remaja</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Dewasa</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Lansia</th>
                            <th class="px-4 py-2.5 text-right whitespace-nowrap font-semibold text-ink-900">Total</th>
                            <th class="px-5 py-2.5 text-right whitespace-nowrap">Verifikasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-paper-100">
                        @foreach($pendingRespon as $pending)
                            @php
                                $r = $pending->respon;
                            @endphp
                            <tr class="hover:bg-paper-50/60 transition-colors text-xs">
                                <td class="px-5 py-3.5 align-middle">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="text-sm font-semibold text-ink-900">
                                            {{ ($pending->rt_rw_label && $pending->rt_rw_label !== '-') ? $pending->rt_rw_label : ($desaAktif?->nama ?? 'Tingkat Desa') }}
                                        </span>
                                        @if($pending->existing)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded bg-padi-100/80 text-padi-600 text-[10.5px] font-medium">
                                                Memperbarui data sebelumnya ({{ number_format($pending->existing->total_penduduk) }} Jiwa)
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded bg-paper-100 text-paper-600 text-[10.5px] font-medium">
                                                Data baru
                                            </span>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-paper-500 mt-1">
                                        <span class="font-medium text-ink-800">{{ $r->nama_pengisi }}</span>
                                        @if($r->kontak_pengisi)
                                            <span class="font-mono text-paper-500">{{ $r->kontak_pengisi }}</span>
                                        @endif
                                        @if($r->sesi)
                                            <span>&middot;</span>
                                            <a href="{{ route('pendataan.survei.show', $r->sesi) }}" class="text-ink-700 hover:text-ink-950 underline decoration-paper-300">
                                                {{ $r->sesi->judul }}
                                            </a>
                                        @endif
                                        <span>&middot;</span>
                                        <span class="font-mono text-[10.5px]">{{ $r->created_at?->format('d M Y, H:i') }}</span>
                                    </div>
                                </td>
                                <td class="px-3 py-3.5 text-right font-mono tabular-nums text-paper-700 align-middle">{{ number_format($pending->balita) }}</td>
                                <td class="px-3 py-3.5 text-right font-mono tabular-nums text-paper-700 align-middle">{{ number_format($pending->anak) }}</td>
                                <td class="px-3 py-3.5 text-right font-mono tabular-nums text-paper-700 align-middle">{{ number_format($pending->remaja) }}</td>
                                <td class="px-3 py-3.5 text-right font-mono tabular-nums text-paper-700 align-middle">{{ number_format($pending->dewasa) }}</td>
                                <td class="px-3 py-3.5 text-right font-mono tabular-nums text-paper-700 align-middle">{{ number_format($pending->lansia) }}</td>
                                <td class="px-4 py-3.5 text-right font-mono tabular-nums font-semibold text-ink-950 whitespace-nowrap align-middle">
                                    {{ number_format($pending->total) }} Jiwa
                                </td>
                                <td class="px-5 py-3.5 text-right whitespace-nowrap align-middle">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <form action="{{ route('pendataan.penduduk.approve', $r) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-sawah-600 hover:bg-sawah-500 text-white text-xs font-medium shadow-xs transition cursor-pointer">
                                                Setujui
                                            </button>
                                        </form>

                                        <form action="{{ route('pendataan.penduduk.reject', $r) }}" method="POST" class="inline"
                                              data-confirm="Tolak kiriman survei dari {{ $r->nama_pengisi }}? Data ini tidak akan dimasukkan ke Data Penduduk resmi."
                                              data-confirm-title="Tolak Kiriman Survei">
                                            @csrf
                                            <button type="submit" class="px-3 py-1.5 rounded-lg border border-paper-300 bg-white hover:border-merah-400 hover:text-merah-600 text-paper-600 text-xs font-medium transition cursor-pointer">
                                                Tolak
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Ringkasan Total Kelompok Umur --}}
    @php
        $totalJiwaDiv = max(1, (int) $rekap['totalJiwa']);
    @endphp
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-5">
        <div class="bg-ink-900 text-white p-3.5 rounded-xl border border-ink-950 shadow-xs flex flex-col justify-between">
            <span class="text-[10px] uppercase tracking-wider font-mono text-paper-300 font-medium">Total Penduduk</span>
            <p class="text-xl font-mono tabular-nums font-bold mt-1">{{ number_format($rekap['totalJiwa']) }}</p>
            <p class="text-[10.5px] text-paper-300 mt-1">{{ number_format($rekap['totalEntri']) }} catatan desa</p>
        </div>
        @foreach([
            ['label' => 'Balita (0–4)', 'val' => $rekap['totalBalita']],
            ['label' => 'Anak (5–9)', 'val' => $rekap['totalAnak']],
            ['label' => 'Remaja (10–19)', 'val' => $rekap['totalRemaja']],
            ['label' => 'Dewasa (20–59)', 'val' => $rekap['totalDewasa']],
            ['label' => 'Lansia (60+)', 'val' => $rekap['totalLansia']],
        ] as $stat)
            <div class="bg-white p-3.5 rounded-xl border border-paper-200 shadow-xs flex flex-col justify-between">
                <span class="text-[10px] uppercase tracking-wider font-mono text-paper-500 font-medium">{{ $stat['label'] }}</span>
                <p class="text-xl font-mono tabular-nums font-bold text-ink-900 mt-1">{{ number_format($stat['val']) }}</p>
                <p class="text-[10.5px] font-mono text-paper-500 mt-1">
                    {{ $rekap['totalJiwa'] > 0 ? number_format(($stat['val'] / $totalJiwaDiv) * 100, 1, ',', '.') . '%' : '0%' }}
                </p>
            </div>
        @endforeach
    </div>

    <div class="table-responsive-wrapper rounded-xl border border-paper-200 bg-white shadow-xs overflow-hidden">
        <table class="w-full min-w-[760px] text-left text-sm">
            <thead class="border-b border-paper-200 bg-paper-50/80 text-[10px] uppercase tracking-wider text-paper-500 font-medium">
                <tr>
                    <th class="px-5 py-3 whitespace-nowrap">RT / RW</th>
                    <th class="px-3 py-3 text-right whitespace-nowrap">Balita (0-4)</th>
                    <th class="px-3 py-3 text-right whitespace-nowrap">Anak (5-9)</th>
                    <th class="px-3 py-3 text-right whitespace-nowrap">Remaja (10-19)</th>
                    <th class="px-3 py-3 text-right whitespace-nowrap">Dewasa (20-59)</th>
                    <th class="px-3 py-3 text-right whitespace-nowrap">Lansia (60+)</th>
                    <th class="px-4 py-3 text-right whitespace-nowrap font-semibold text-ink-900">Total Penduduk</th>
                    <th class="px-5 py-3 text-right whitespace-nowrap">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-paper-100">
                @forelse($items as $row)
                    <tr class="hover:bg-paper-50/60 transition-colors text-xs">
                        <td class="px-5 py-3.5 font-mono font-semibold text-ink-900 whitespace-nowrap">
                            {{ $row->labelRtRw() !== '-' ? $row->labelRtRw() : ($desaAktif?->nama ?? 'Rekap Desa') }}
                        </td>
                        <td class="px-3 py-3.5 text-right font-mono tabular-nums text-paper-700 whitespace-nowrap">{{ number_format($row->balita) }}</td>
                        <td class="px-3 py-3.5 text-right font-mono tabular-nums text-paper-700 whitespace-nowrap">{{ number_format($row->anak) }}</td>
                        <td class="px-3 py-3.5 text-right font-mono tabular-nums text-paper-700 whitespace-nowrap">{{ number_format($row->remaja) }}</td>
                        <td class="px-3 py-3.5 text-right font-mono tabular-nums text-paper-700 whitespace-nowrap">{{ number_format($row->dewasa) }}</td>
                        <td class="px-3 py-3.5 text-right font-mono tabular-nums text-paper-700 whitespace-nowrap">{{ number_format($row->lansia) }}</td>
                        <td class="px-4 py-3.5 text-right font-mono tabular-nums font-semibold text-ink-950 whitespace-nowrap">{{ number_format($row->total_penduduk) }} Jiwa</td>
                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                            <div class="flex items-center justify-end gap-2.5">
                                <a href="{{ route('pendataan.penduduk.edit', $row) }}" class="text-xs text-paper-600 hover:text-ink-900 hover:underline">Edit</a>
                                <form action="{{ route('pendataan.penduduk.destroy', $row) }}" method="POST" data-confirm="Hapus data penduduk {{ $desaAktif?->nama ?? 'desa' }} ini?" data-confirm-title="Hapus Data Penduduk" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs text-merah-600 hover:underline cursor-pointer">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-paper-400 text-xs">
                            Belum ada catatan penduduk untuk desa ini. Silakan klik tombol <strong>+ Input Data Penduduk</strong>.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $items->links() }}
    </div>

</x-layouts.app>
