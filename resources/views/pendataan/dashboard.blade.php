<x-layouts.app title="Dashboard Pendataan">

    {{-- Header Wilayah Fokus 1 Desa --}}
    <div class="mb-5">
        <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold bg-paper-200/80 text-ink-900">
                {{ $desaAktif?->nama ?? 'Desa' }}
            </span>
            <span class="text-xs text-paper-500">
                Kec. {{ $desaAktif?->parent?->nama ?? 'Juwana' }}, Kab. {{ $desaAktif?->parent?->parent?->nama ?? 'Pati' }}
            </span>
        </div>
        <p class="text-xs text-paper-500 mt-1">
            Ringkasan otomatis dari Data Penduduk, Data Komoditas, Data Produsen, dan Survei desa.
        </p>
    </div>

    {{-- Metric Cards Utama (Semua Bisa Diklik ke Sumber Data) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <a href="{{ route('pendataan.penduduk.index') }}" class="group bg-white p-4 sm:p-5 rounded-xl border border-paper-200 hover:border-ink-800 shadow-xs transition block">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-medium uppercase tracking-wider text-paper-500">Total Penduduk</span>
                <span class="p-2 bg-paper-100 text-ink-700 group-hover:bg-ink-900 group-hover:text-white rounded-lg transition">
                    <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                </span>
            </div>
            <p class="text-2xl sm:text-3xl font-sans font-bold text-ink-900">{{ number_format($demografi['total_penduduk']) }}</p>
            <p class="text-[11px] text-paper-500 mt-1 group-hover:text-ink-800">Sumber: Data Penduduk &rarr;</p>
        </a>

        <a href="{{ route('pendataan.petani.index', array_filter(['periode_survei' => $periodeSurvei])) }}" class="group bg-white p-4 sm:p-5 rounded-xl border border-paper-200 hover:border-ink-800 shadow-xs transition block">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-medium uppercase tracking-wider text-paper-500">Petani / Produsen</span>
                <span class="p-2 bg-paper-100 text-ink-700 group-hover:bg-ink-900 group-hover:text-white rounded-lg transition">
                    <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                </span>
            </div>
            <p class="text-2xl sm:text-3xl font-sans font-bold text-ink-900">{{ number_format($jumlahPetani) }}</p>
            <p class="text-[11px] text-paper-500 mt-1 group-hover:text-ink-800">Sumber: Data Produsen &rarr;</p>
        </a>

        <a href="{{ route('master.master-komoditas.index') }}" class="group bg-white p-4 sm:p-5 rounded-xl border border-paper-200 hover:border-ink-800 shadow-xs transition block">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-medium uppercase tracking-wider text-paper-500">Master Komoditas</span>
                <span class="p-2 bg-paper-100 text-ink-700 group-hover:bg-ink-900 group-hover:text-white rounded-lg transition">
                    <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                </span>
            </div>
            <p class="text-2xl sm:text-3xl font-sans font-bold text-ink-900">{{ number_format($jumlahMaster) }}</p>
            <p class="text-[11px] text-paper-500 mt-1 group-hover:text-ink-800">Sumber: Master Komoditas &rarr;</p>
        </a>

        <a href="{{ route('master.item-komoditas.index') }}" class="group bg-white p-4 sm:p-5 rounded-xl border border-paper-200 hover:border-ink-800 shadow-xs transition block">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-medium uppercase tracking-wider text-paper-500">Item Komoditas</span>
                <span class="p-2 bg-paper-100 text-ink-700 group-hover:bg-ink-900 group-hover:text-white rounded-lg transition">
                    <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                </span>
            </div>
            <p class="text-2xl sm:text-3xl font-sans font-bold text-ink-900">{{ number_format($jumlahItem) }}</p>
            <p class="text-[11px] text-paper-500 mt-1 group-hover:text-ink-800">Sumber: Item Komoditas &rarr;</p>
        </a>
    </div>

    {{-- Seksi Kelompok Umur --}}
    <div class="mb-6 bg-white p-4 sm:p-6 rounded-xl border border-paper-200 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
            <h3 class="text-base sm:text-lg font-sans font-semibold text-ink-900">Kelompok Umur Penduduk</h3>
            <a href="{{ route('pendataan.penduduk.index') }}" class="text-xs text-ink-900 hover:underline font-medium shrink-0">Kelola Penduduk &rarr;</a>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5 sm:gap-3">
            <div class="p-3 sm:p-4 rounded-xl bg-paper-50 border border-paper-200 text-center">
                <p class="text-[11px] sm:text-xs font-medium text-paper-600 uppercase tracking-wide">Balita (0–4 th)</p>
                <p class="text-xl sm:text-2xl font-sans font-bold text-ink-900 mt-1">{{ number_format($demografi['balita']) }}</p>
            </div>
            <div class="p-3 sm:p-4 rounded-xl bg-paper-50 border border-paper-200 text-center">
                <p class="text-[11px] sm:text-xs font-medium text-paper-600 uppercase tracking-wide">Anak (5–9 th)</p>
                <p class="text-xl sm:text-2xl font-sans font-bold text-ink-900 mt-1">{{ number_format($demografi['anak']) }}</p>
            </div>
            <div class="p-3 sm:p-4 rounded-xl bg-paper-50 border border-paper-200 text-center">
                <p class="text-[11px] sm:text-xs font-medium text-paper-600 uppercase tracking-wide">Remaja (10–19 th)</p>
                <p class="text-xl sm:text-2xl font-sans font-bold text-ink-900 mt-1">{{ number_format($demografi['remaja']) }}</p>
            </div>
            <div class="p-3 sm:p-4 rounded-xl bg-paper-50 border border-paper-200 text-center">
                <p class="text-[11px] sm:text-xs font-medium text-paper-600 uppercase tracking-wide">Dewasa (20–59 th)</p>
                <p class="text-xl sm:text-2xl font-sans font-bold text-ink-900 mt-1">{{ number_format($demografi['dewasa']) }}</p>
            </div>
            <div class="col-span-2 sm:col-span-1 lg:col-span-1 p-3 sm:p-4 rounded-xl bg-paper-50 border border-paper-200 text-center">
                <p class="text-[11px] sm:text-xs font-medium text-paper-600 uppercase tracking-wide">Lansia (60+ th)</p>
                <p class="text-xl sm:text-2xl font-sans font-bold text-ink-900 mt-1">{{ number_format($demografi['lansia']) }}</p>
            </div>
        </div>
    </div>

    {{-- Filter Terpadu untuk Grafik & Komoditas Unggulan --}}
    <div id="analisis-komoditas" class="mb-4 bg-white p-4 rounded-xl border border-paper-200 shadow-xs flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <h3 class="text-sm font-sans font-semibold text-ink-900">Filter Analisis Komoditas &amp; Grafik</h3>
            <p class="text-[11px] text-paper-500 mt-0.5">Menyaring Grafik Hasil Produksi, Kategori aktif, dan tabel Komoditas Unggulan secara bersamaan.</p>
        </div>
        <form method="GET" action="{{ route('pendataan.dashboard') }}#analisis-komoditas" class="flex flex-wrap items-center gap-2 shrink-0">
            <select name="tahun" onchange="this.form.periode_survei.value=''; this.form.submit();"
                    class="h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-mono font-semibold text-ink-900 focus:border-ink-800 focus:outline-none">
                @foreach($availableYears as $yr)
                    <option value="{{ $yr }}" @selected((int) $tahunAktif === (int) $yr)>Tahun {{ $yr }}</option>
                @endforeach
            </select>
            <select name="kategori_id" onchange="this.form.submit()"
                    class="h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-medium text-ink-900 focus:border-ink-800 focus:outline-none">
                <option value="">Semua Kategori</option>
                @foreach($sebaranKategori as $katOpt)
                    <option value="{{ $katOpt->id }}" @selected((string) ($kategoriId ?? '') === (string) $katOpt->id)>{{ $katOpt->nama }}</option>
                @endforeach
            </select>
            <select id="dashboard-periode-survei" name="periode_survei" onchange="this.form.submit()"
                    class="h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-medium text-ink-900 focus:border-ink-800 focus:outline-none">
                <option value="">Semua Periode ({{ $tahunAktif }})</option>
                @foreach($periodeSurveiOptions as $pKey => $pLabel)
                    @if(str_starts_with($pKey, sprintf('%04d-', $tahunAktif)))
                        <option value="{{ $pKey }}" @selected($periodeSurvei === $pKey)>{{ $pLabel }}</option>
                    @endif
                @endforeach
            </select>
            @if($periodeSurvei !== '' || !empty($kategoriId))
                <a href="{{ route('pendataan.dashboard', ['tahun' => $tahunAktif]) }}#analisis-komoditas" class="h-9 px-3 rounded-lg border border-paper-300 bg-white hover:bg-paper-50 text-xs font-medium text-paper-600 inline-flex items-center transition">
                    Reset
                </a>
            @endif
        </form>
    </div>

    {{-- Grafik Perbandingan Hasil Produksi per Periode Survei (Unified Column Chart) --}}
    <div class="mb-6 bg-white p-4 sm:p-6 rounded-xl border border-paper-200 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-5">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-base sm:text-lg font-sans font-semibold text-ink-900">Grafik Hasil Produksi Tahun {{ $tahunAktif }}</h3>
                    @if($selectedKategori)
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-paper-100 text-ink-800 border border-paper-200">
                            {{ $selectedKategori->nama }}
                        </span>
                    @endif
                </div>
                <p class="text-xs text-paper-500 mt-0.5">Perbandingan hasil produksi per jadwal sesi survei tahun {{ $tahunAktif }}. Klik kolom periode untuk memfilter Komoditas Unggulan.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-[11px] text-paper-600 shrink-0">
                @if(!$isSelectedEkraf)
                    <span class="inline-flex items-center gap-1.5">
                        <span class="inline-block w-3 h-3 rounded-xs" style="background-color: #059669;"></span> Komoditas (Ton)
                    </span>
                @endif
                @if(!$selectedKategori || $isSelectedEkraf)
                    <span class="inline-flex items-center gap-1.5">
                        <span class="inline-block w-3 h-3 rounded-xs" style="background-color: #f59e0b;"></span> Ekraf (pcs)
                    </span>
                @endif
            </div>
        </div>

        @if($grafikPeriode->isEmpty())
            <p class="text-sm text-paper-400 py-8 text-center">Belum ada data produksi pada tahun {{ $tahunAktif }}.</p>
        @else
            <div class="overflow-x-auto">
                <div class="min-w-[460px] flex gap-3 pt-2">
                    {{-- Sumbu Y --}}
                    <div class="w-20 shrink-0 flex flex-col justify-between text-right pr-2.5 text-[10.5px] font-mono text-paper-500 select-none" style="height: 200px;">
                        @foreach($chartYTicks as $tick)
                            <span>{{ $tick }} {{ $loop->first ? $chartAxisUnit : '' }}</span>
                        @endforeach
                    </div>

                    {{-- Area Plot Grafik --}}
                    <div class="flex-1 relative">
                        {{-- Garis Grid Horizontal + Sumbu Y/X --}}
                        <div class="absolute inset-x-0 top-0 flex flex-col justify-between pointer-events-none" style="height: 200px; border-left: 1px solid #cbd5e1;">
                            <div style="border-top: 1px dashed #e2e8f0; width: 100%;"></div>
                            <div style="border-top: 1px dashed #e2e8f0; width: 100%;"></div>
                            <div style="border-top: 1px dashed #e2e8f0; width: 100%;"></div>
                            <div style="border-top: 1px solid #94a3b8; width: 100%;"></div>
                        </div>

                        {{-- Kolom Batang per Periode --}}
                        <div class="relative z-10 grid gap-4 pl-2" style="grid-template-columns: repeat({{ $grafikPeriode->count() }}, minmax(0, 1fr));">
                            @foreach($grafikPeriode as $bar)
                                @php
                                    $isSelected = $periodeSurvei === $bar->key;
                                    $toggleParams = array_filter([
                                        'tahun' => $tahunAktif,
                                        'kategori_id' => $kategoriId,
                                        'periode_survei' => $isSelected ? null : $bar->key,
                                    ]);
                                @endphp
                                <a href="{{ route('pendataan.dashboard', $toggleParams) }}"
                                   class="group flex flex-col items-center focus:outline-none">
                                    {{-- Area Batang --}}
                                    <div class="w-full flex items-end justify-center gap-4 px-2 rounded-t-lg transition {{ $isSelected ? 'bg-paper-100/70' : 'group-hover:bg-paper-50/70' }}"
                                         style="height: 200px;">
                                        @if(!$isSelectedEkraf)
                                            <div class="flex flex-col items-center justify-end">
                                                <span class="text-[11px] font-mono font-semibold mb-1.5 whitespace-nowrap {{ $bar->total_ton > 0 ? 'text-ink-950' : 'text-paper-400' }}">
                                                    {{ $bar->total_ton_formatted }}
                                                </span>
                                                <div class="rounded-t-md shadow-2xs transition-all duration-300"
                                                     style="width: 48px; height: {{ $bar->bar_px_ton }}px; background-color: {{ $bar->total_ton > 0 ? '#059669' : '#e2e8f0' }};"></div>
                                            </div>
                                        @endif

                                        @if(!$selectedKategori || $isSelectedEkraf)
                                            <div class="flex flex-col items-center justify-end">
                                                <span class="text-[11px] font-mono font-semibold mb-1.5 whitespace-nowrap {{ $bar->total_pcs > 0 ? 'text-ink-900' : 'text-paper-400' }}">
                                                    {{ $bar->total_pcs_formatted }}
                                                </span>
                                                <div class="rounded-t-md shadow-2xs transition-all duration-300"
                                                     style="width: 48px; height: {{ $bar->bar_px_pcs }}px; background-color: {{ $bar->total_pcs > 0 ? '#f59e0b' : '#e2e8f0' }};"></div>
                                            </div>
                                        @endif
                                    </div>

                                    {{-- Label Sumbu X --}}
                                    <div class="mt-2.5 text-center">
                                        <span class="block text-xs font-semibold {{ $isSelected ? 'text-ink-950 underline' : 'text-ink-800' }}">
                                            {{ $bar->label }}
                                        </span>
                                        <span class="block text-[10.5px] font-mono text-paper-500 mt-0.5">
                                            @if($bar->has_data)
                                                {{ $bar->jumlah_komoditas }} komoditas &bull; {{ $bar->jumlah_produsen }} produsen
                                            @else
                                                Belum ada data
                                            @endif
                                        </span>
                                        @if($bar->is_tertinggi)
                                            <span class="mt-1 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                                Tertinggi
                                            </span>
                                        @endif
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    {{-- Kategori & Master Komoditas (Diletakkan DI ATAS Komoditas Unggulan) --}}
    <div class="mb-6 bg-white p-4 sm:p-6 rounded-xl border border-paper-200 shadow-xs">
        <div class="flex items-center justify-between gap-2 mb-4">
            <h3 class="text-base sm:text-lg font-sans font-semibold text-ink-900">Kategori &amp; Master Komoditas</h3>
            <a href="{{ route('master.kategori-komoditas.index') }}" class="text-xs text-ink-900 hover:underline font-medium shrink-0">Master Kategori &rarr;</a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($sebaranKategori as $kat)
                @php
                    $isKatSelected = (string) ($kategoriId ?? '') === (string) $kat->id;
                    $katToggleParams = array_filter([
                        'tahun' => $tahunAktif,
                        'periode_survei' => $periodeSurvei,
                        'kategori_id' => $isKatSelected ? null : $kat->id,
                    ]);
                @endphp
                <a href="{{ route('pendataan.dashboard', $katToggleParams) }}#analisis-komoditas"
                   class="flex items-center justify-between p-3 rounded-lg border transition {{ $isKatSelected ? 'bg-ink-900 text-white border-ink-900 shadow-xs' : 'bg-paper-50 border-paper-200 hover:border-ink-800 text-ink-900' }}">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="w-8 h-8 rounded-lg flex items-center justify-center font-mono font-semibold text-xs shrink-0 {{ $isKatSelected ? 'bg-white/15 text-white' : 'bg-paper-200 text-ink-800' }}">
                            {{ substr($kat->kode, 0, 2) }}
                        </span>
                        <p class="text-sm font-semibold truncate {{ $isKatSelected ? 'text-white' : 'text-ink-900' }}">{{ $kat->nama }}</p>
                    </div>
                    <span class="px-2.5 py-1 rounded text-xs font-medium shrink-0 ml-2 {{ $isKatSelected ? 'bg-white/15 text-white border border-white/25' : 'bg-white border border-paper-300 text-paper-700' }}">
                        {{ $kat->master_komoditas_count }} Master
                    </span>
                </a>
            @endforeach
        </div>
    </div>

    {{-- Komoditas Unggulan Desa Ini (Full Width di Bawah Kategori & Master Komoditas, Satuan Ton / pcs) --}}
    <div class="bg-white p-4 sm:p-6 rounded-xl border border-paper-200 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="text-base sm:text-lg font-sans font-semibold text-ink-900">Komoditas Unggulan</h3>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-paper-100 text-ink-800 border border-paper-200">
                    {{ $periodeSurveiLabel }}
                </span>
                @if($selectedKategori)
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-ink-900 text-white">
                        {{ $selectedKategori->nama }}
                    </span>
                @endif
            </div>
            <a href="{{ route('pendataan.komoditas.index', array_filter(['kategori_id' => $kategoriId, 'periode_survei' => $periodeSurvei])) }}" class="text-xs text-ink-900 hover:underline font-medium shrink-0">
                Kelola Data Komoditas &rarr;
            </a>
        </div>

        @if($daftarKomoditasUnggulan->isEmpty())
            <p class="text-sm text-paper-400 py-8 text-center">Belum ada data komoditas pada periode survei ini.</p>
        @else
            <div class="table-responsive-wrapper -mx-4 sm:-mx-6 px-4 sm:px-6">
                <table class="w-full min-w-[600px] text-left text-sm">
                    <thead class="border-b border-paper-200 text-[10px] uppercase tracking-wider font-medium text-paper-500">
                        <tr>
                            <th class="py-2.5 pr-4">Item Komoditas</th>
                            <th class="py-2.5 px-3">Kategori</th>
                            <th class="py-2.5 px-3 text-right whitespace-nowrap">Produsen</th>
                            <th class="py-2.5 pl-4 text-right whitespace-nowrap">Total Hasil</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-paper-100">
                        @foreach($daftarKomoditasUnggulan as $row)
                            @php
                                $satuan = in_array(strtolower((string) $row->satuan), ['kg', 'pcs'], true)
                                    ? strtolower((string) $row->satuan)
                                    : \App\Support\KomoditasHelper::satuanUntukKategori(null, $row->nama_kategori);
                            @endphp
                            <tr class="hover:bg-paper-50/60 transition-colors text-xs">
                                <td class="py-3 pr-4 align-middle min-w-[180px]">
                                    <a href="{{ route('pendataan.komoditas.show', ['itemKomoditas' => $row->item_id] + array_filter(['periode_survei' => $periodeSurvei])) }}"
                                       class="font-semibold text-ink-900 hover:underline leading-snug block">
                                        {{ $row->nama_item }}
                                    </a>
                                    <span class="block text-[11px] text-paper-500 font-normal mt-0.5">{{ $row->nama_master }}</span>
                                </td>
                                <td class="py-3 px-3 align-middle whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-medium bg-paper-100 text-ink-700 border border-paper-200/70">
                                        {{ $row->nama_kategori }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 align-middle text-right font-mono tabular-nums font-medium text-ink-800 whitespace-nowrap">
                                    {{ number_format((int) $row->total_petani, 0, ',', '.') }} org
                                </td>
                                <td class="py-3 pl-4 align-middle text-right font-mono tabular-nums font-semibold text-ink-950 whitespace-nowrap">
                                    {{ \App\Support\KomoditasHelper::formatTonDashboard((float) $row->total_volume, $satuan) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

</x-layouts.app>
