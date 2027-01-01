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
            <h2 class="text-lg sm:text-xl font-sans font-semibold text-ink-900">Survei Desa</h2>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(($stats['total_sesi'] ?? 0) > 0)
                <form action="{{ route('pendataan.survei.destroy-all') }}" method="POST"
                      data-confirm="Hapus seluruh {{ $stats['total_sesi'] }} sesi survei di {{ $desaAktif?->nama ?? 'desa ini' }}? Data komoditas dan petani yang sudah masuk tetap tersimpan."
                      data-confirm-title="Hapus Semua Sesi Survei"
                      class="w-full sm:w-auto">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg border border-red-300 bg-red-50 hover:bg-red-100 text-red-700 font-medium text-xs shadow-2xs transition cursor-pointer shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        Hapus Semua
                    </button>
                </form>
            @endif
            <a href="{{ route('pendataan.survei.create') }}"
               class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-ink-900 hover:bg-ink-800 text-white font-medium text-xs shadow-xs transition text-center shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Buat Sesi Survei
            </a>
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
        <div class="bg-white p-4 rounded-xl border border-paper-200 shadow-xs">
            <span class="text-[10px] font-medium uppercase tracking-wider text-paper-500">Total Sesi</span>
            <p class="text-2xl font-sans font-bold text-ink-900 mt-1">{{ number_format($stats['total_sesi']) }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-paper-200 shadow-xs">
            <span class="text-[10px] font-medium uppercase tracking-wider text-paper-500">Sesi Aktif</span>
            <p class="text-2xl font-sans font-bold text-emerald-700 mt-1">{{ number_format($stats['sesi_aktif']) }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-paper-200 shadow-xs">
            <span class="text-[10px] font-medium uppercase tracking-wider text-paper-500">Total Respon Masuk</span>
            <p class="text-2xl font-sans font-bold text-ink-900 mt-1">{{ number_format($stats['total_respon']) }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-paper-200 shadow-xs">
            <span class="text-[10px] font-medium uppercase tracking-wider text-paper-500">Rincian Kuesioner</span>
            <div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5 mt-1">
                <span class="text-base font-sans font-bold text-ink-900">{{ number_format($stats['respon_komoditas']) }}</span>
                <span class="text-[11px] text-paper-500">Komoditas</span>
                <span class="text-paper-300">&bull;</span>
                <span class="text-base font-sans font-bold text-ink-900">{{ number_format($stats['respon_penduduk']) }}</span>
                <span class="text-[11px] text-paper-500">Warga</span>
            </div>
        </div>
    </div>

    <div class="mb-6 rounded-xl border border-paper-200 bg-white p-4 shadow-xs">
        <form method="GET" action="{{ route('pendataan.survei.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
            <div class="lg:col-span-2">
                <label class="block text-xs font-medium text-paper-700 mb-1">Cari Sesi Survei</label>
                <input type="text" name="q" value="{{ $search }}" placeholder="Judul sesi atau panduan..."
                       class="w-full rounded-lg border border-paper-300 bg-white p-2 text-xs focus:border-ink-800 focus:outline-none">
            </div>
            <div>
                <label class="block text-xs font-medium text-paper-700 mb-1">Cakupan Formulir</label>
                <select name="jenis" class="w-full rounded-lg border border-paper-300 bg-white p-2 text-xs focus:border-ink-800 focus:outline-none">
                    <option value="">Semua Jenis</option>
                    <option value="komoditas" @selected($jenisFilter === 'komoditas')>Survei Potensi Komoditas Desa</option>
                    <option value="penduduk" @selected($jenisFilter === 'penduduk')>Survei Warga &amp; Kebutuhan Dasar</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <div class="flex-1">
                    <label class="block text-xs font-medium text-paper-700 mb-1">Status</label>
                    <select name="status" class="w-full rounded-lg border border-paper-300 bg-white p-2 text-xs focus:border-ink-800 focus:outline-none">
                        <option value="">Semua</option>
                        <option value="aktif" @selected($statusFilter === 'aktif')>Aktif</option>
                        <option value="ditutup" @selected($statusFilter === 'ditutup')>Ditutup</option>
                    </select>
                </div>
                <button type="submit" class="px-4 py-2 rounded-lg bg-ink-900 text-white text-xs font-medium hover:bg-ink-800 transition cursor-pointer shrink-0">
                    Terapkan
                </button>
                @if($search || $statusFilter || $jenisFilter)
                    <a href="{{ route('pendataan.survei.index') }}" class="px-3 py-2 rounded-lg border border-paper-300 text-xs font-medium text-paper-600 hover:bg-paper-50 transition shrink-0">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    @if($items->isEmpty() && !$search && !$statusFilter && !$jenisFilter)
        <div class="rounded-2xl border border-paper-200 bg-white p-8 sm:p-12 text-center shadow-xs">
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-paper-100 text-ink-800">
                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                </svg>
            </div>
            <h3 class="text-base sm:text-lg font-sans font-semibold text-ink-900">Belum Ada Sesi Survei</h3>
            <div class="mt-5">
                <a href="{{ route('pendataan.survei.create') }}"
                   class="inline-flex items-center gap-2 rounded-lg bg-ink-900 px-5 py-2.5 text-xs font-medium text-white shadow-xs hover:bg-ink-800 transition">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Buat Sesi Survei Sekarang
                </a>
            </div>
        </div>
    @else
        <div class="table-responsive-wrapper rounded-xl border border-paper-200 bg-white shadow-xs">
            <table class="w-full min-w-[780px] text-left text-sm">
                <thead class="border-b border-paper-200 bg-paper-50/70 text-[10px] uppercase tracking-wider text-paper-500 font-medium">
                    <tr>
                        <th class="px-4 py-3">Sesi &amp; Jadwal</th>
                        <th class="px-4 py-3 whitespace-nowrap">Cakupan</th>
                        <th class="px-4 py-3 whitespace-nowrap">Status Link</th>
                        <th class="px-4 py-3 text-center whitespace-nowrap">Respon Masuk</th>
                        <th class="px-4 py-3 whitespace-nowrap">Tautan Kuesioner</th>
                        <th class="px-4 py-3 text-right whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-paper-100">
                    @forelse($items as $sesi)
                        @php
                            $labelStatus = $sesi->statusLabel();
                            $badgeClass = match($labelStatus) {
                                'Aktif' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                'Belum Dibuka' => 'bg-amber-50 text-amber-700 border-amber-200',
                                'Berakhir' => 'bg-paper-100 text-paper-600 border-paper-300',
                                default => 'bg-red-50 text-red-700 border-red-200',
                            };
                            $portalUrl = route('survei-publik.portal', $sesi->token);
                        @endphp
                        <tr class="hover:bg-paper-50/50 text-xs">
                            <td class="px-4 py-3.5 min-w-[200px]">
                                <a href="{{ route('pendataan.survei.show', $sesi) }}" class="font-semibold text-ink-900 hover:underline text-sm block">
                                    {{ $sesi->judul }}
                                </a>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1 text-[11px] text-paper-500">
                                    <span class="px-1.5 py-0.5 rounded bg-paper-100 text-ink-700 font-medium">{{ $sesi->periodeLabel() }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg bg-paper-100 text-ink-800 border border-paper-200 text-[11px] font-medium">
                                    {{ $sesi->jenisLabel() }}
                                </span>
                                @if($sesi->pertanyaan_komoditas_count > 0)
                                    <span class="block text-[10px] text-paper-600 font-medium mt-1">
                                        + {{ $sesi->pertanyaan_komoditas_count }} Pertanyaan Komoditas
                                    </span>
                                @endif
                                @if($sesi->pertanyaan_custom_count > 0)
                                    <span class="block text-[10px] text-indigo-700 font-medium mt-0.5">
                                        + {{ $sesi->pertanyaan_custom_count }} Pertanyaan Custom
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full border text-[11px] font-medium {{ $badgeClass }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $labelStatus === 'Aktif' ? 'bg-emerald-500' : ($labelStatus === 'Belum Dibuka' ? 'bg-amber-500' : ($labelStatus === 'Ditutup' ? 'bg-red-500' : 'bg-ink-600')) }}"></span>
                                    {{ $labelStatus }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                <span class="font-mono font-semibold text-ink-900 text-sm">{{ $sesi->respon_count }}</span>
                                <span class="block text-[10px] text-paper-500 mt-0.5">
                                    {{ $sesi->respon_komoditas_count }} Komoditas &bull; {{ $sesi->respon_penduduk_count }} Warga
                                </span>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="flex items-center gap-1.5" x-data="{ copied: false }">
                                    <button type="button"
                                            @click="window.__kdmpCopyLink('{{ $portalUrl }}', () => { copied = true; setTimeout(() => copied = false, 2000); })"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-paper-300 bg-white hover:bg-paper-100 text-ink-800 font-medium text-[11px] transition cursor-pointer">
                                        <svg class="w-3.5 h-3.5 text-paper-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        <span x-text="copied ? 'Tersalin!' : 'Salin Link'"></span>
                                    </button>
                                    <a href="{{ $portalUrl }}" target="_blank" rel="noopener"
                                       class="p-1.5 rounded-lg border border-paper-200 bg-paper-50 text-paper-600 hover:text-ink-900 hover:bg-paper-100 transition"
                                       title="Buka halaman kuesioner publik">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                    </a>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-2.5 text-xs">
                                    <a href="{{ route('pendataan.survei.show', $sesi) }}" class="text-ink-900 font-semibold hover:underline">
                                        Kelola &amp; Edit
                                    </a>
                                    <form action="{{ route('pendataan.survei.toggle-status', $sesi) }}" method="POST" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="text-paper-600 hover:text-ink-900 hover:underline cursor-pointer">
                                            {{ $sesi->status === 'aktif' ? 'Tutup' : 'Buka' }}
                                        </button>
                                    </form>
                                    <form action="{{ route('pendataan.survei.destroy', $sesi) }}" method="POST"
                                          data-confirm="Hapus sesi survei '{{ $sesi->judul }}'? Catatan respon di sesi ini ikut terhapus, namun data Petani dan Penduduk yang sudah masuk tetap tersimpan."
                                          data-confirm-title="Hapus Sesi Survei"
                                          class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-paper-400 hover:text-red-600 hover:underline cursor-pointer">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-paper-400 text-xs">
                                Tidak ada sesi survei yang cocok dengan filter pencarian.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $items->links() }}
        </div>
    @endif

    @push('scripts')
    @once
    <script>
        window.__kdmpCopyLink = function (url, onDone) {
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(url);
            } else {
                const ta = document.createElement('textarea');
                ta.value = url;
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
            }
            if (typeof onDone === 'function') onDone();
        };
    </script>
    @endonce
    @endpush

</x-layouts.app>
