<x-layouts.app :title="$title" eyebrow="Data Produsen Desa">

    @if(session('success'))
        <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-800 shadow-xs">
            {{ session('success') }}
        </div>
    @endif

    <div class="mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <a href="{{ route('pendataan.petani.index') }}" class="text-xs text-paper-500 hover:text-ink-900 font-medium">
                &larr; Kembali ke Data Produsen
            </a>
            <div class="flex flex-wrap items-center gap-2 mt-1">
                <h2 class="text-lg sm:text-xl font-sans font-bold text-ink-900">{{ $petani->nama_lengkap }}</h2>
            </div>
            <p class="text-xs text-paper-500 mt-0.5">
                Biodata petani / pelaku usaha dan daftar komoditas yang dihasilkan.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('pendataan.petani.edit', $petani) }}"
               class="inline-flex justify-center items-center px-3.5 py-2 rounded-lg border border-paper-300 bg-white text-xs font-medium text-ink-800 hover:bg-paper-50 transition shadow-2xs">
                Ubah Biodata Produsen
            </a>
            <a href="{{ route('pendataan.potensi.create', ['petani_id' => $petani->id, 'redirect_to' => route('pendataan.petani.show', $petani)]) }}"
               class="inline-flex justify-center items-center gap-1.5 px-4 py-2 rounded-lg bg-ink-900 text-white text-xs font-medium hover:bg-ink-800 transition shadow-xs">
                + Tambah Komoditas
            </a>
        </div>
    </div>

    {{-- Kartu Biodata & Alamat Produsen --}}
    <div class="mb-6 bg-white rounded-xl border border-paper-200 shadow-xs p-4 sm:p-5">
        <h3 class="text-xs font-semibold uppercase tracking-wider text-paper-500 mb-3">
            Biodata &amp; Alamat Produsen
        </h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 text-xs">
            <div class="p-3 rounded-lg bg-paper-50 border border-paper-200">
                <span class="block text-[10px] font-mono uppercase tracking-wider text-paper-500">Nama Lengkap</span>
                <p class="font-semibold text-ink-900 text-sm mt-0.5">{{ $petani->nama_lengkap }}</p>
            </div>
            <div class="p-3 rounded-lg bg-paper-50 border border-paper-200">
                <span class="block text-[10px] font-mono uppercase tracking-wider text-paper-500">Nomor Telepon / HP</span>
                <p class="font-mono font-semibold text-ink-900 text-sm mt-0.5">
                    @if($petani->nomor_hp)
                        <a href="tel:{{ $petani->nomor_hp }}" class="hover:text-emerald-700 hover:underline">{{ $petani->nomor_hp }}</a>
                    @else
                        <span class="text-paper-400 font-normal">-</span>
                    @endif
                </p>
            </div>
            <div class="p-3 rounded-lg bg-paper-50 border border-paper-200">
                <span class="block text-[10px] font-mono uppercase tracking-wider text-paper-500">Alamat &amp; RT / RW</span>
                <p class="font-medium text-ink-900 mt-0.5">
                    {{ $petani->alamat ?: '-' }}
                </p>
                <p class="text-[11px] font-mono text-paper-600 mt-0.5">
                    @if($petani->rt || $petani->rw)
                        RT {{ $petani->rt ?: '-' }} / RW {{ $petani->rw ?: '-' }}
                    @else
                        RT/RW belum diisi
                    @endif
                </p>
            </div>
            <div class="p-3 rounded-lg bg-paper-50 border border-paper-200">
                <span class="block text-[10px] font-mono uppercase tracking-wider text-paper-500">Wilayah Desa</span>
                <p class="font-semibold text-ink-900 mt-0.5">{{ $petani->desa ?: ($petani->wilayah?->nama ?? '-') }}</p>
                <p class="text-[11px] text-paper-500 mt-0.5">
                    Kec. {{ $petani->kecamatan ?: ($petani->wilayah?->parent?->nama ?? 'Juwana') }}, Kab. {{ $petani->kabupaten ?: ($petani->wilayah?->parent?->parent?->nama ?? 'Pati') }}
                </p>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-paper-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-paper-200 bg-paper-50/70 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
            <div class="flex items-center gap-2">
                <h3 class="text-sm font-sans font-semibold text-ink-900">
                    Daftar Komoditas yang Dihasilkan
                </h3>
                <span class="text-xs font-mono font-medium px-2.5 py-0.5 rounded bg-paper-100 text-ink-800 border border-paper-200">
                    {{ $komoditasList->count() }} Komoditas
                </span>
            </div>

            <form method="GET" action="{{ route('pendataan.petani.show', $petani) }}" class="flex items-center gap-2">
                <select name="periode_survei" onchange="this.form.submit()"
                        class="h-8 rounded-lg border border-paper-300 bg-white px-2.5 text-xs font-medium text-ink-900 focus:border-ink-800 focus:outline-none">
                    <option value="">Semua Periode Survei</option>
                    @foreach($periodeSurveiOptions ?? [] as $pKey => $pLabel)
                        <option value="{{ $pKey }}" @selected(($periodeSurvei ?? '') === $pKey)>{{ $pLabel }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <div class="table-responsive-wrapper">
            <table class="w-full min-w-[820px] text-left text-sm">
                <thead class="border-b border-paper-100 bg-paper-50/40 text-[10px] uppercase tracking-wider text-paper-500 font-medium">
                    <tr>
                        <th class="px-4 sm:px-5 py-2.5">Komoditas</th>
                        <th class="px-3 sm:px-4 py-2.5">Kategori</th>
                        <th class="px-3 sm:px-4 py-2.5 text-right whitespace-nowrap">Jumlah Produksi</th>
                        <th class="px-3 sm:px-4 py-2.5 text-right whitespace-nowrap">Harga Satuan</th>
                        <th class="px-3 sm:px-4 py-2.5 text-right whitespace-nowrap">Harga Total</th>
                        <th class="px-3 sm:px-4 py-2.5 whitespace-nowrap">Periode Produksi</th>
                        <th class="px-3 sm:px-4 py-2.5 whitespace-nowrap">Periode Survei</th>
                        <th class="px-4 sm:px-5 py-2.5 text-right whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-paper-100">
                    @forelse($komoditasList as $item)
                        @php
                            $hargaSat = (float) ($item->pivot->harga_satuan ?? 0);
                            $hargaTot = (float) ($item->pivot->total_nilai ?? 0);
                            if ($hargaTot <= 0 && $hargaSat > 0) {
                                $hargaTot = (float) $item->pivot->estimasi_volume_panen * $hargaSat;
                            }
                        @endphp
                        <tr class="hover:bg-paper-50/60 text-xs">
                            <td class="px-4 sm:px-5 py-3 font-semibold text-ink-900">
                                <a href="{{ route('pendataan.komoditas.show', $item) }}" class="hover:underline">
                                    {{ $item->nama }}
                                </a>
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-paper-600">
                                {{ $item->masterKomoditas?->kategori?->nama ?? '-' }}
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-right font-mono font-semibold text-emerald-800 whitespace-nowrap">
                                {{ \App\Support\KomoditasHelper::formatVolume((float) $item->pivot->estimasi_volume_panen, $item->pivot->satuan) }}
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-right font-mono text-paper-700 whitespace-nowrap">
                                @if($hargaSat > 0)
                                    Rp {{ number_format($hargaSat, 0, ',', '.') }}/{{ $item->pivot->satuan }}
                                @else
                                    <span class="text-paper-400">-</span>
                                @endif
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-right font-mono font-semibold text-ink-900 whitespace-nowrap">
                                @if($hargaTot > 0)
                                    Rp {{ number_format($hargaTot, 0, ',', '.') }}
                                @else
                                    <span class="text-paper-400 font-normal">-</span>
                                @endif
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-paper-700 whitespace-nowrap">
                                {{ $item->pivot->periode_panen ?: '-' }}
                            </td>
                            <td class="px-3 sm:px-4 py-3 text-xs text-paper-600 whitespace-nowrap">
                                {{ \App\Support\KomoditasHelper::formatPeriodeSurvei($item->pivot->tanggal_pendataan) }}
                            </td>
                            <td class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-2.5">
                                    <a href="{{ route('pendataan.potensi.edit', ['potensi' => $item->pivot->id, 'redirect_to' => route('pendataan.petani.show', $petani)]) }}"
                                       class="text-ink-800 hover:underline font-medium">
                                        Ubah
                                    </a>
                                    <form action="{{ route('pendataan.potensi.destroy', $item->pivot->id) }}" method="POST"
                                          data-confirm="Hapus komoditas {{ $item->nama }} dari produsen ini?"
                                          data-confirm-title="Hapus Komoditas Produsen"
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
                            <td colspan="8" class="px-5 py-10 text-center text-xs text-paper-500">
                                Produsen ini belum memiliki catatan produksi komoditas.
                                <div class="mt-3">
                                    <a href="{{ route('pendataan.potensi.create', ['petani_id' => $petani->id, 'redirect_to' => route('pendataan.petani.show', $petani)]) }}"
                                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-ink-900 text-white text-xs font-medium hover:bg-ink-800 transition">
                                        + Input Komoditas Sekarang
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</x-layouts.app>
