<x-layouts.app :title="$title" eyebrow="Laporan Menyeluruh Tingkat Desa">

    {{-- Header & Tombol Cetak PDF A4 --}}
    <div class="mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-paper-200 text-ink-800">
                    {{ $desaAktif?->nama ?? 'Desa' }}
                </span>
                <span class="text-xs text-paper-500">
                    Kec. {{ $desaAktif?->parent?->nama ?? 'Batangan' }}, Kab. {{ $desaAktif?->parent?->parent?->nama ?? 'Pati' }}
                </span>
            </div>
            <h2 class="text-lg sm:text-xl font-sans font-semibold text-ink-900">Rekapitulasi Data Seluruh Desa</h2>
            <p class="text-xs text-paper-500 mt-0.5">
                Laporan menyeluruh mencakup data penduduk (kebutuhan dasar warga), ringkasan potensi per kategori, daftar komoditas, dan daftar produsen.
            </p>
        </div>

        <a href="{{ route('pendataan.rekapitulasi.cetak', array_filter(['tahun' => $tahunAktif, 'periode_survei' => $periodeSurvei, 'kategori_id' => $kategoriId])) }}"
           target="_blank"
           class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white font-semibold text-xs shadow-xs transition shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
            Cetak / Simpan PDF (A4)
        </a>
    </div>

    {{-- Filter Tahun, Periode Survei & Kategori --}}
    <div class="mb-6 rounded-xl border border-paper-200 bg-white p-4 shadow-xs">
        <form method="GET" action="{{ route('pendataan.rekapitulasi') }}" class="flex flex-wrap items-center gap-2.5">
            <select name="tahun" onchange="this.form.periode_survei.value=''; this.form.submit();"
                    class="h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-mono font-semibold text-ink-900 focus:border-ink-800 focus:outline-none">
                <option value="">Semua Tahun</option>
                @foreach($availableYears as $yr)
                    <option value="{{ $yr }}" @selected($tahunAktif !== null && (int) $tahunAktif === (int) $yr)>Tahun {{ $yr }}</option>
                @endforeach
            </select>

            <select name="periode_survei" onchange="this.form.submit()"
                    class="h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-medium text-ink-900 focus:border-ink-800 focus:outline-none">
                <option value="">{{ $tahunAktif !== null ? "Semua Periode ({$tahunAktif})" : 'Semua Periode Survei' }}</option>
                @foreach($periodeSurveiOptions as $pKey => $pLabel)
                    @if($tahunAktif === null || str_starts_with($pKey, sprintf('%04d-', $tahunAktif)))
                        <option value="{{ $pKey }}" @selected($periodeSurvei === $pKey)>{{ $pLabel }}</option>
                    @endif
                @endforeach
            </select>

            <select name="kategori_id" onchange="this.form.submit()"
                    class="h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs font-medium text-ink-900 focus:border-ink-800 focus:outline-none">
                <option value="">Semua Kategori</option>
                @foreach($kategoriList as $katOpt)
                    <option value="{{ $katOpt->id }}" @selected((string) ($kategoriId ?? '') === (string) $katOpt->id)>{{ $katOpt->nama }}</option>
                @endforeach
            </select>

            @if($tahunAktif !== null || $periodeSurvei !== '' || !empty($kategoriId))
                <a href="{{ route('pendataan.rekapitulasi') }}"
                   class="h-9 px-3 rounded-lg border border-paper-300 bg-white hover:bg-paper-50 text-xs font-medium text-paper-600 inline-flex items-center transition">
                    Reset
                </a>
            @endif

            <span class="ml-auto text-xs text-paper-500">
                Cakupan aktif: <strong class="text-ink-900">{{ $periodeSurveiLabel }}</strong>
            </span>
        </form>
    </div>

    {{-- Ringkasan Eksekutif Desa --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
        <div class="bg-white p-4 rounded-xl border border-paper-200 shadow-xs">
            <span class="text-[10px] font-mono uppercase tracking-wider text-paper-500">Total Penduduk</span>
            <p class="text-xl sm:text-2xl font-sans font-bold text-ink-900 mt-1">{{ number_format($demografi['total']) }} Jiwa</p>
            <p class="text-[11px] text-paper-500 mt-0.5">{{ $demografi['jumlah_rt'] }} catatan RT/RW</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-paper-200 shadow-xs">
            <span class="text-[10px] font-mono uppercase tracking-wider text-paper-500">Komoditas &amp; Produsen</span>
            <p class="text-xl sm:text-2xl font-sans font-bold text-ink-900 mt-1">{{ number_format($totalJenisKomoditas) }} Jenis</p>
            <p class="text-[11px] text-paper-500 mt-0.5">{{ number_format($totalProdusenAktif) }} produsen aktif</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-paper-200 shadow-xs">
            <span class="text-[10px] font-mono uppercase tracking-wider text-paper-500">Total Produksi</span>
            <p class="text-xl sm:text-2xl font-sans font-bold text-emerald-800 mt-1">{{ $totalTonDesa }}</p>
            <p class="text-[11px] text-paper-500 mt-0.5">Ekraf: {{ $totalPcsDesa }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-paper-200 shadow-xs">
            <span class="text-[10px] font-mono uppercase tracking-wider text-paper-500">Estimasi Nilai Ekonomi</span>
            <p class="text-lg sm:text-xl font-sans font-bold text-ink-900 mt-1">Rp {{ number_format($totalNilaiDesa, 0, ',', '.') }}</p>
            <p class="text-[11px] text-paper-500 mt-0.5">{{ $periodeSurveiLabel }}</p>
        </div>
    </div>

    {{-- BAGIAN I: REKAPITULASI PENDUDUK & KEBUTUHAN DASAR --}}
    <section class="mb-6 bg-white rounded-xl border border-paper-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-paper-200 bg-paper-50/70">
            <h3 class="text-sm font-sans font-semibold text-ink-900">I. Rekapitulasi Penduduk &amp; Kebutuhan Dasar Warga</h3>
            <p class="text-[11px] text-paper-500 mt-0.5">Distribusi penduduk berdasarkan kelompok umur dan rincian per RT/RW di {{ $desaAktif?->nama ?? 'desa' }}.</p>
        </div>

        <div class="p-4 sm:p-5 space-y-4">
            @php $divJiwa = max(1, (int) $demografi['total']); @endphp
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                @foreach([
                    ['label' => 'Balita (0–4 th)', 'val' => $demografi['balita']],
                    ['label' => 'Anak (5–9 th)', 'val' => $demografi['anak']],
                    ['label' => 'Remaja (10–19 th)', 'val' => $demografi['remaja']],
                    ['label' => 'Dewasa (20–59 th)', 'val' => $demografi['dewasa']],
                    ['label' => 'Lansia (60+ th)', 'val' => $demografi['lansia']],
                ] as $g)
                    <div class="p-3 rounded-lg bg-paper-50 border border-paper-200 text-center">
                        <span class="block text-[10.5px] text-paper-600">{{ $g['label'] }}</span>
                        <span class="block text-lg font-mono font-bold text-ink-900 mt-0.5">{{ number_format($g['val']) }}</span>
                        <span class="block text-[10px] font-mono text-paper-500">
                            {{ $demografi['total'] > 0 ? number_format(($g['val'] / $divJiwa) * 100, 1, ',', '.') . '%' : '0%' }}
                        </span>
                    </div>
                @endforeach
            </div>

            @if($pendudukRows->isNotEmpty())
                <div class="table-responsive-wrapper rounded-lg border border-paper-200">
                    <table class="w-full min-w-[600px] text-left text-xs">
                        <thead class="border-b border-paper-200 bg-paper-50/60 text-[10px] uppercase tracking-wider text-paper-500">
                            <tr>
                                <th class="px-4 py-2.5">RT / RW</th>
                                <th class="px-3 py-2.5 text-right">Balita</th>
                                <th class="px-3 py-2.5 text-right">Anak</th>
                                <th class="px-3 py-2.5 text-right">Remaja</th>
                                <th class="px-3 py-2.5 text-right">Dewasa</th>
                                <th class="px-3 py-2.5 text-right">Lansia</th>
                                <th class="px-4 py-2.5 text-right font-semibold text-ink-900">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-paper-100">
                            @foreach($pendudukRows as $pr)
                                <tr>
                                    <td class="px-4 py-2.5 font-mono font-semibold text-ink-900">{{ $pr->labelRtRw() !== '-' ? $pr->labelRtRw() : ($desaAktif?->nama ?? 'Desa') }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ number_format($pr->balita) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ number_format($pr->anak) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ number_format($pr->remaja) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ number_format($pr->dewasa) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ number_format($pr->lansia) }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-semibold text-ink-950">{{ number_format($pr->total_penduduk) }} Jiwa</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    {{-- BAGIAN II: RINGKASAN POTENSI PER KATEGORI --}}
    <section class="mb-6 bg-white rounded-xl border border-paper-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-paper-200 bg-paper-50/70">
            <h3 class="text-sm font-sans font-semibold text-ink-900">II. Ringkasan Potensi Komoditas per Kategori</h3>
        </div>
        <div class="table-responsive-wrapper">
            <table class="w-full min-w-[640px] text-left text-xs">
                <thead class="border-b border-paper-200 bg-paper-50/40 text-[10px] uppercase tracking-wider text-paper-500">
                    <tr>
                        <th class="px-5 py-2.5">Kategori Komoditas</th>
                        <th class="px-3 py-2.5 text-right">Komoditas</th>
                        <th class="px-3 py-2.5 text-right">Produsen</th>
                        <th class="px-4 py-2.5 text-right">Total Produksi</th>
                        <th class="px-5 py-2.5 text-right">Estimasi Nilai Ekonomi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-paper-100">
                    @foreach($rekapKategori as $rk)
                        <tr>
                            <td class="px-5 py-3 font-semibold text-ink-900">{{ $rk['nama'] }}</td>
                            <td class="px-3 py-3 text-right font-mono">{{ $rk['jumlah_komoditas'] }}</td>
                            <td class="px-3 py-3 text-right font-mono">{{ $rk['jumlah_produsen'] }} org</td>
                            <td class="px-4 py-3 text-right font-mono font-semibold text-ink-900">{{ $rk['total_produksi_ton'] }}</td>
                            <td class="px-5 py-3 text-right font-mono font-semibold text-emerald-800">
                                {{ $rk['total_nilai'] > 0 ? 'Rp ' . number_format($rk['total_nilai'], 0, ',', '.') : '-' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- BAGIAN III: REKAPITULASI LENGKAP KOMODITAS DESA --}}
    <section class="mb-6 bg-white rounded-xl border border-paper-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-paper-200 bg-paper-50/70 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-sans font-semibold text-ink-900">III. Rekapitulasi Lengkap Komoditas Desa</h3>
                <p class="text-[11px] text-paper-500 mt-0.5">Menampilkan seluruh komoditas terdata pada {{ $periodeSurveiLabel }}.</p>
            </div>
            <span class="text-xs font-mono text-paper-600">{{ $totalJenisKomoditas }} Komoditas</span>
        </div>

        @forelse($komoditasByKategori as $grp)
            <div class="border-t border-paper-200 first:border-t-0">
                <div class="px-5 py-2.5 bg-paper-50/90 text-xs font-semibold text-ink-900">
                    {{ $grp['kategori']->nama }} ({{ $grp['items']->count() }} Komoditas)
                </div>
                <div class="table-responsive-wrapper">
                    <table class="w-full min-w-[760px] text-left text-xs">
                        <thead class="border-b border-paper-100 bg-white text-[10px] uppercase tracking-wider text-paper-500">
                            <tr>
                                <th class="px-5 py-2">Nama Komoditas</th>
                                <th class="px-3 py-2 text-right">Produsen</th>
                                <th class="px-3 py-2 text-right">Total Produksi</th>
                                <th class="px-3 py-2 text-right">Harga &amp; Kuantitas Termurah</th>
                                <th class="px-3 py-2 text-right">Total Nilai</th>
                                <th class="px-5 py-2">Periode Produksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-paper-100">
                            @foreach($grp['items'] as $it)
                                <tr class="hover:bg-paper-50/50">
                                    <td class="px-5 py-2.5">
                                        <span class="font-semibold text-ink-900">{{ $it['nama_item'] }}</span>
                                        <span class="block text-[10.5px] text-paper-500">{{ $it['nama_master'] }}</span>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $it['jumlah_produsen'] }} org</td>
                                    <td class="px-3 py-2.5 text-right font-mono font-semibold text-ink-900 whitespace-nowrap">
                                        {{ $it['total_ton'] ?: $it['total_produksi'] }}
                                        @if($it['total_ton'])
                                            <span class="block text-[10px] font-normal text-paper-500">({{ $it['total_produksi'] }})</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                        <span class="font-mono font-semibold text-ink-900">{{ $it['harga_termurah'] }}</span>
                                        @if($it['kuantitas_termurah'] !== '-')
                                            <span class="block text-[10.5px] font-mono text-emerald-700">Kuantitas: {{ $it['kuantitas_termurah'] }}</span>
                                        @endif
                                        @if(!empty($it['produsen_termurah']))
                                            <span class="block text-[10px] text-paper-500 truncate max-w-[160px] ml-auto" title="{{ $it['produsen_termurah'] }}">{{ $it['produsen_termurah'] }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono font-semibold text-emerald-800 whitespace-nowrap">
                                        {{ $it['total_nilai'] > 0 ? 'Rp ' . number_format($it['total_nilai'], 0, ',', '.') : '-' }}
                                    </td>
                                    <td class="px-5 py-2.5 text-paper-600 whitespace-nowrap">{{ $it['periode_produksi'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <p class="p-8 text-center text-xs text-paper-400">Belum ada data komoditas pada periode survei ini.</p>
        @endforelse
    </section>

    {{-- BAGIAN IV: DAFTAR PRODUSEN DESA --}}
    <section class="bg-white rounded-xl border border-paper-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-paper-200 bg-paper-50/70 flex items-center justify-between">
            <h3 class="text-sm font-sans font-semibold text-ink-900">IV. Daftar Produsen (Petani / Peternak / Pelaku Usaha)</h3>
            <span class="text-xs font-mono text-paper-600">{{ $daftarProdusen->count() }} Orang</span>
        </div>

        <div class="table-responsive-wrapper">
            <table class="w-full min-w-[760px] text-left text-xs">
                <thead class="border-b border-paper-200 bg-paper-50/40 text-[10px] uppercase tracking-wider text-paper-500">
                    <tr>
                        <th class="px-4 py-2.5 w-10">No</th>
                        <th class="px-4 py-2.5">Nama Produsen</th>
                        <th class="px-4 py-2.5 whitespace-nowrap">No. HP</th>
                        <th class="px-4 py-2.5">Alamat &amp; RT/RW</th>
                        <th class="px-4 py-2.5">Komoditas yang Dihasilkan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-paper-100">
                    @forelse($daftarProdusen as $idx => $p)
                        <tr>
                            <td class="px-4 py-2.5 font-mono text-paper-500 align-top">{{ $idx + 1 }}</td>
                            <td class="px-4 py-2.5 font-semibold text-ink-900 align-top whitespace-nowrap">{{ $p->nama_lengkap }}</td>
                            <td class="px-4 py-2.5 font-mono text-paper-700 align-top whitespace-nowrap">{{ $p->nomor_hp }}</td>
                            <td class="px-4 py-2.5 text-paper-700 align-top">
                                {{ $p->alamat }}
                                <span class="block font-mono text-[10.5px] text-paper-500">{{ $p->rt_rw }}</span>
                            </td>
                            <td class="px-4 py-2.5 text-paper-700 align-top">{{ $p->komoditas_text }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-paper-400">Belum ada data produsen pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

</x-layouts.app>
