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

    {{-- Header Halaman Data Komoditas --}}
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
            <h2 class="text-lg sm:text-xl font-sans font-semibold text-ink-900">Data Komoditas Desa</h2>
            <p class="text-xs text-paper-500 mt-0.5">Daftar seluruh komoditas desa yang dikelompokkan berdasarkan kategori beserta jumlah produsen dan produksinya.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('pendataan.potensi.create', array_filter(['kategori_id' => $kategoriId])) }}"
               class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-ink-900 hover:bg-ink-800 text-white font-medium text-xs shadow-xs transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Input Data Komoditas
            </a>
        </div>
    </div>

    {{-- Tab Kategori, Filter Periode Survei & Pencarian Cepat --}}
    <div class="mb-6 rounded-xl border border-paper-200 bg-white p-4 shadow-xs space-y-3.5">
        <div class="flex flex-wrap items-center gap-1.5">
            <a href="{{ route('pendataan.komoditas.index', array_filter(['q' => $search, 'periode_survei' => $periodeSurvei])) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium transition border
               {{ !$kategoriId ? 'bg-ink-900 text-white border-ink-900 shadow-2xs' : 'bg-paper-50 text-paper-700 border-paper-200 hover:bg-paper-100 hover:text-ink-900' }}">
                <span>Semua Kategori</span>
                <span class="px-1.5 py-0.5 rounded text-[10px] font-mono {{ !$kategoriId ? 'bg-white/20 text-white' : 'bg-white text-paper-600' }}">
                    {{ $totalSemuaKategoriDesa }}
                </span>
            </a>

            @foreach($kategoriList as $kat)
                @php
                    $isKatActive = (string) $kategoriId === (string) $kat->id;
                    $katCount = (int) ($allVillageCountsByKategori[$kat->id] ?? 0);
                @endphp
                <a href="{{ route('pendataan.komoditas.index', array_filter(['kategori_id' => $kat->id, 'q' => $search, 'periode_survei' => $periodeSurvei])) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium transition border
                   {{ $isKatActive ? 'bg-ink-900 text-white border-ink-900 shadow-2xs' : 'bg-paper-50 text-paper-700 border-paper-200 hover:bg-paper-100 hover:text-ink-900' }}">
                    <span>{{ $kat->nama }}</span>
                    <span class="px-1.5 py-0.5 rounded text-[10px] font-mono {{ $isKatActive ? 'bg-white/20 text-white' : 'bg-white text-paper-600' }}">
                        {{ $katCount }}
                    </span>
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('pendataan.komoditas.index') }}" class="flex flex-col sm:flex-row sm:items-center gap-2 pt-2 border-t border-paper-100">
            @if($kategoriId)
                <input type="hidden" name="kategori_id" value="{{ $kategoriId }}">
            @endif
            <div class="sm:w-56 shrink-0">
                <select name="periode_survei" onchange="this.form.submit()"
                        class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs font-medium text-ink-900 focus:border-ink-800 focus:outline-none">
                    <option value="">Semua Periode Survei</option>
                    @foreach($periodeSurveiOptions as $pKey => $pLabel)
                        <option value="{{ $pKey }}" @selected($periodeSurvei === $pKey)>{{ $pLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex-1">
                <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama komoditas atau petani/peternak..."
                       class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
            </div>
            <div class="flex items-center gap-2 justify-end">
                @if($kategoriId || $masterId || $itemId || $search || $periodeSurvei)
                    <a href="{{ route('pendataan.komoditas.index') }}" class="px-3 py-2 rounded-lg border border-paper-300 text-xs font-medium text-paper-600 hover:bg-paper-50 transition">
                        Reset
                    </a>
                @endif
                <button type="submit" class="px-4 py-2 rounded-lg bg-ink-900 text-white text-xs font-medium hover:bg-ink-800 transition cursor-pointer">
                    Terapkan
                </button>
            </div>
        </form>
    </div>

    {{-- Daftar Komoditas Dikelompokkan Berdasarkan Kategori --}}
    <div class="space-y-6">
        @forelse($groupedByKategori as $group)
            @php
                $kat = $group['kategori'];
                $katItems = $group['items'];
            @endphp

            <section class="rounded-xl border border-paper-200 bg-white shadow-xs overflow-hidden">
                <div class="bg-paper-50/80 border-b border-paper-200 px-4 sm:px-5 py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                    <div class="flex items-center gap-2.5">
                        <span class="px-2.5 py-1 rounded-lg bg-ink-900 text-white font-mono text-xs font-semibold">
                            {{ $katItems->count() }}
                        </span>
                        <div>
                            <h3 class="text-sm sm:text-base font-sans font-semibold text-ink-900">{{ $kat->nama }}</h3>
                            <p class="text-[11px] text-paper-500">Daftar komoditas kategori {{ strtolower($kat->nama) }} di {{ $desaAktif?->nama ?? 'desa' }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('pendataan.potensi.create', ['kategori_id' => $kat->id]) }}"
                           class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-white border border-paper-300 hover:border-ink-800 text-ink-800 text-xs font-medium shadow-2xs transition">
                            + Input {{ $kat->nama }}
                        </a>
                    </div>
                </div>

                <div class="table-responsive-wrapper">
                    <table class="w-full min-w-[740px] text-left text-sm">
                        <thead class="border-b border-paper-100 bg-paper-50/40 text-[10px] uppercase tracking-wider text-paper-500 font-medium">
                            <tr>
                                <th class="px-4 sm:px-5 py-2.5">Nama Komoditas</th>
                                <th class="px-3 sm:px-4 py-2.5 text-center whitespace-nowrap">Produsen</th>
                                <th class="px-3 sm:px-4 py-2.5 text-right whitespace-nowrap">Total Produksi</th>
                                <th class="px-3 sm:px-4 py-2.5 text-right whitespace-nowrap">Harga Satuan</th>
                                <th class="px-3 sm:px-4 py-2.5 text-right whitespace-nowrap">Harga Total</th>
                                <th class="px-4 sm:px-5 py-2.5 text-right whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-paper-100">
                            @foreach($katItems as $item)
                                <tr class="hover:bg-paper-50/60 text-xs">
                                    <td class="px-4 sm:px-5 py-3">
                                        <a href="{{ route('pendataan.komoditas.show', ['itemKomoditas' => $item->id] + array_filter(['periode_survei' => $periodeSurvei])) }}" class="font-semibold text-ink-900 hover:text-emerald-800 hover:underline text-xs sm:text-sm">
                                            {{ $item->nama }}
                                        </a>
                                        <span class="block text-[11px] text-paper-500">
                                            Kelompok: {{ $item->masterKomoditas?->nama ?? '-' }} &bull; Satuan: <span class="font-mono">{{ $item->satuan_standar }}</span>
                                        </span>
                                    </td>
                                    <td class="px-3 sm:px-4 py-3 text-center whitespace-nowrap">
                                        <a href="{{ route('pendataan.komoditas.show', ['itemKomoditas' => $item->id] + array_filter(['periode_survei' => $periodeSurvei])) }}"
                                           class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $item->jumlah_produsen > 0 ? 'bg-emerald-50 text-emerald-800 border border-emerald-200 hover:bg-emerald-100' : 'bg-paper-100 text-paper-600 border border-paper-200' }}">
                                            {{ $item->jumlah_produsen }} Produsen
                                        </a>
                                    </td>
                                    <td class="px-3 sm:px-4 py-3 text-right font-mono font-semibold text-ink-900 whitespace-nowrap">
                                        {{ $item->ringkasan_produksi }}
                                    </td>
                                    <td class="px-3 sm:px-4 py-3 text-right font-mono text-paper-700 whitespace-nowrap">
                                        {{ $item->ringkasan_harga }}
                                    </td>
                                    <td class="px-3 sm:px-4 py-3 text-right font-mono font-semibold text-emerald-800 whitespace-nowrap">
                                        {{ $item->ringkasan_total_nilai ?? '-' }}
                                    </td>
                                    <td class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">
                                        <div class="flex items-center justify-end gap-2.5 text-xs">
                                            <a href="{{ route('pendataan.komoditas.show', ['itemKomoditas' => $item->id] + array_filter(['periode_survei' => $periodeSurvei])) }}" class="text-emerald-700 hover:text-emerald-900 font-semibold hover:underline">
                                                Detail
                                            </a>
                                            <a href="{{ route('pendataan.komoditas.edit-item', $item) }}" class="text-paper-600 hover:text-ink-900 hover:underline font-medium">
                                                Edit
                                            </a>
                                            <form action="{{ route('pendataan.komoditas.destroy-item', $item) }}" method="POST"
                                                  data-confirm="Hapus komoditas '{{ $item->nama }}' beserta {{ $item->jumlah_produsen }} catatan produksinya di desa ini?"
                                                  data-confirm-title="Hapus Data Komoditas"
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
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @empty
            <div class="rounded-xl border border-paper-200 bg-white p-12 text-center shadow-xs">
                <div class="w-12 h-12 rounded-2xl bg-paper-100 text-paper-400 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                </div>
                <h3 class="text-base font-sans font-semibold text-ink-900">Belum Ada Komoditas Ditemukan</h3>
                <p class="text-xs text-paper-500 mt-1 max-w-sm mx-auto">
                    Belum ada komoditas yang sesuai filter, atau desa ini belum memiliki catatan produksi komoditas.
                </p>
                <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
                    @if($kategoriId || $masterId || $itemId || $search || $periodeSurvei)
                        <a href="{{ route('pendataan.komoditas.index') }}" class="inline-flex items-center px-4 py-2 rounded-lg border border-paper-300 text-xs font-semibold text-ink-700 hover:bg-paper-50 transition">
                            Reset Filter
                        </a>
                    @endif
                    <a href="{{ route('pendataan.potensi.create') }}" class="inline-flex items-center px-4 py-2 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-semibold shadow-xs transition">
                        + Input Data Komoditas
                    </a>
                </div>
            </div>
        @endforelse
    </div>

</x-layouts.app>
