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

    {{-- Header Halaman Data Produsen --}}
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
            <h2 class="text-lg sm:text-xl font-sans font-semibold text-ink-900">Data Produsen (Petani &amp; Peternak)</h2>
            <p class="text-xs text-paper-500 mt-0.5">Daftar petani dan peternak di {{ $desaAktif?->nama ?? 'desa' }} beserta komoditas dan hasil produksinya.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('pendataan.petani.create') }}"
               class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-ink-900 hover:bg-ink-800 text-white font-medium text-xs shadow-xs transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Tambah Produsen
            </a>
        </div>
    </div>

    {{-- Filter Ringkas: Periode Survei, Kategori & Pencarian --}}
    <div class="mb-6 rounded-xl border border-paper-200 bg-white p-4 shadow-xs">
        <form method="GET" action="{{ route('pendataan.petani.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <div class="lg:col-span-3">
                <label class="block text-xs font-medium text-paper-700 mb-1">Periode Survei</label>
                <select name="periode_survei" onchange="this.form.submit()"
                        class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                    <option value="">Semua Periode Survei</option>
                    @foreach($periodeSurveiOptions ?? [] as $pKey => $pLabel)
                        <option value="{{ $pKey }}" @selected(($periodeSurvei ?? '') === $pKey)>{{ $pLabel }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-3">
                <label class="block text-xs font-medium text-paper-700 mb-1">Kategori Komoditas</label>
                <select name="kategori_id" class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                    <option value="">Semua Kategori</option>
                    @foreach($kategoriList as $k)
                        <option value="{{ $k->id }}" @selected((string) $kategoriId === (string) $k->id)>{{ $k->nama }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-4">
                <label class="block text-xs font-medium text-paper-700 mb-1">Cari Produsen / Komoditas</label>
                <input type="text" name="q" value="{{ $search }}" placeholder="Nama petani/peternak atau komoditas..."
                       class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
            </div>

            <div class="lg:col-span-2 flex items-center gap-2 justify-end">
                @if($kategoriId || $search || ($periodeSurvei ?? ''))
                    <a href="{{ route('pendataan.petani.index') }}" class="px-3 py-2 rounded-lg border border-paper-300 text-xs font-medium text-paper-600 hover:bg-paper-50 transition">
                        Reset
                    </a>
                @endif
                <button type="submit" class="px-4 py-2 rounded-lg bg-ink-900 text-white text-xs font-medium hover:bg-ink-800 transition cursor-pointer">
                    Terapkan
                </button>
            </div>
        </form>
    </div>

    {{-- Tabel Daftar Produsen --}}
    <div class="table-responsive-wrapper rounded-xl border border-paper-200 bg-white shadow-xs">
        <table class="w-full min-w-[740px] text-left text-sm">
            <thead class="border-b border-paper-200 bg-paper-50/70 text-[10px] uppercase tracking-wider text-paper-500 font-medium">
                <tr>
                    <th class="px-4 sm:px-5 py-3">Nama Petani / Pelaku Usaha</th>
                    <th class="px-3 sm:px-4 py-3 whitespace-nowrap">Kontak &amp; Alamat RT/RW</th>
                    <th class="px-3 sm:px-4 py-3">Komoditas &amp; Hasil Produksi</th>
                    <th class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-paper-100">
                @forelse($items as $p)
                    <tr class="hover:bg-paper-50/60 text-xs">
                        <td class="px-4 sm:px-5 py-3 font-medium text-ink-900 align-top">
                            <a href="{{ route('pendataan.petani.show', $p) }}" class="text-ink-900 hover:underline font-semibold text-xs sm:text-sm">
                                {{ $p->nama_lengkap }}
                            </a>
                        </td>

                        <td class="px-3 sm:px-4 py-3 align-top text-xs text-paper-700">
                            <p class="font-mono text-ink-900 font-medium">{{ $p->nomor_hp ?: '-' }}</p>
                            <p class="text-[11px] text-paper-700 mt-0.5">
                                {{ $p->alamat ?: '-' }}
                            </p>
                            <p class="text-[10.5px] font-mono text-paper-500 mt-0.5">
                                @if($p->rt || $p->rw)
                                    RT {{ $p->rt ?: '-' }} / RW {{ $p->rw ?: '-' }}
                                @else
                                    RT/RW -
                                @endif
                            </p>
                        </td>

                        <td class="px-3 sm:px-4 py-3 align-top">
                            @if($p->items->isEmpty())
                                <span class="text-paper-400 italic">Belum ada komoditas tercatat</span>
                            @else
                                <div class="flex flex-wrap gap-2">
                                    @foreach($p->items as $it)
                                        @php
                                            $volText = \App\Support\KomoditasHelper::formatVolume((float) $it->pivot->estimasi_volume_panen, $it->pivot->satuan);
                                        @endphp
                                        <div class="inline-flex flex-col px-2.5 py-1.5 rounded-lg border border-paper-200 bg-paper-50/70 text-xs">
                                            <div class="flex items-center justify-between gap-2">
                                                <a href="{{ route('pendataan.komoditas.show', $it) }}" class="font-semibold text-ink-900 hover:underline">
                                                    {{ $it->nama }}
                                                </a>
                                                <a href="{{ route('pendataan.potensi.edit', ['potensi' => $it->pivot->id, 'redirect_to' => route('pendataan.petani.index', request()->query())]) }}"
                                                   class="text-[10px] text-paper-500 hover:text-ink-900 hover:underline">
                                                    Ubah
                                                </a>
                                            </div>
                                            <div class="text-[11px] text-paper-600 font-mono mt-0.5">
                                                <strong class="text-emerald-800">{{ $volText }}</strong>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </td>

                        <td class="px-4 sm:px-5 py-3 text-right whitespace-nowrap align-top">
                            <div class="flex items-center justify-end gap-2.5 text-xs">
                                <a href="{{ route('pendataan.potensi.create', ['petani_id' => $p->id, 'redirect_to' => route('pendataan.petani.show', $p)]) }}"
                                   class="text-emerald-700 hover:text-emerald-900 hover:underline font-semibold">
                                    + Komoditas
                                </a>
                                <a href="{{ route('pendataan.petani.show', $p) }}" class="text-ink-800 hover:underline font-medium">
                                    Detail
                                </a>
                                <a href="{{ route('pendataan.petani.edit', $p) }}" class="text-paper-600 hover:text-ink-900 hover:underline">
                                    Ubah
                                </a>
                                <form action="{{ route('pendataan.petani.destroy', $p) }}" method="POST"
                                      data-confirm="Hapus produsen '{{ $p->nama_lengkap }}' beserta catatan produksinya?"
                                      data-confirm-title="Hapus Data Produsen"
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
                        <td colspan="4" class="px-5 py-10 text-center text-paper-500 text-xs">
                            Belum ada data produsen yang ditemukan.
                            @if($kategoriId || $search)
                                <br><a href="{{ route('pendataan.petani.index') }}" class="text-ink-900 font-semibold hover:underline mt-1.5 inline-block">Reset Filter</a>
                            @endif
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
