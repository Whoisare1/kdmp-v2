<x-layouts.akuntansi title="Aset Tetap">

    {{-- ===== Header Banner Gelap ===== --}}
    <x-ui.page-banner
        title="Aset Tetap & Penyusutan"
        eyebrow="Akuntansi · Kartu Aset Tetap"
        subtitle="Daftar rincian aset tetap yang tercatat otomatis dari Saldo Awal & transaksi pembelian aset. Penyusutan bulanan (garis lurus) diproses otomatis lewat scheduler dan Tutup Buku."
        :count="($idEntitas && isset($aset)) ? number_format($aset->total(), 0, ',', '.') . ' aset' : null"
    >
        <x-slot:actions>
            @if($idEntitas)
                <button
                    type="button"
                    @click="$dispatch('open-transaksi-modal', { jenis: 'keluar' })"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-merah-500 px-3.5 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-merah-600"
                >
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Catat Pembelian Aset (Kas Keluar)</span>
                </button>
            @endif
        </x-slot:actions>
    </x-ui.page-banner>

    @if(! $idEntitas)
        <div class="rounded-xl border border-padi-500/50 border-l-4 border-l-padi-500 bg-padi-100/80 px-4 py-3.5 text-sm text-ink-900">
            ⚠️ Harap pilih <strong>Entitas</strong> terlebih dahulu untuk mengelola Aset Tetap.
        </div>
    @else
        <div class="mb-5 rounded-xl border border-paper-300 border-l-4 border-l-sawah-500 bg-white px-4 py-3 text-sm text-ink-800 shadow-2xs">
            ℹ️ <strong>Terintegrasi otomatis dengan Jurnal &amp; Neraca:</strong> Aset baru otomatis masuk ke daftar ini saat Anda mengisi
            <a href="{{ route('akuntansi.saldo-awal.index') }}" class="font-semibold text-merah-600 underline">Saldo Awal</a>
            atau mencatat transaksi <strong>Kas Keluar / Jurnal Manual</strong> pada akun Aset Tetap (<span class="font-mono">1211</span> Gedung, <span class="font-mono">1213</span> Tanah, <span class="font-mono">1214</span> Komputer, <span class="font-mono">1216</span> Kendaraan).
            Gunakan tombol <strong>Edit</strong> untuk mengatur umur ekonomis, nilai residu, atau menandai aset <em>dilepas</em>.
        </div>
        @php
            $totalPerolehanHalaman = $aset->sum('nilai_perolehan');
            $totalAkumHalaman = $aset->sum('akum_penyusutan');
            $totalNilaiBukuHalaman = $totalPerolehanHalaman - $totalAkumHalaman;
        @endphp

        {{-- ===== KPI Strip ===== --}}
        <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.kpi-card
                label="Jumlah Aset"
                value="{{ number_format($aset->total(), 0, ',', '.') }}"
                caption="Total aset terdaftar"
                accent="blue"
            />
            <x-ui.kpi-card
                label="Nilai Perolehan (Halaman)"
                value="Rp {{ number_format($totalPerolehanHalaman, 0, ',', '.') }}"
                caption="Harga beli / perolehan awal"
                accent="teal"
            />
            <x-ui.kpi-card
                label="Akum. Penyusutan (Halaman)"
                value="Rp {{ number_format($totalAkumHalaman, 0, ',', '.') }}"
                caption="Akumulasi depresiasi"
                accent="orange"
            />
            <x-ui.kpi-card
                label="Nilai Buku (Halaman)"
                value="Rp {{ number_format($totalNilaiBukuHalaman, 0, ',', '.') }}"
                caption="Nilai bersih tercatat"
                accent="emerald"
            />
        </div>

        {{-- ===== Pencarian ===== --}}
        <x-ui.filter-bar
            :action="route('akuntansi.aset-tetap.index')"
            :resetUrl="$q ? route('akuntansi.aset-tetap.index') : null"
            submitLabel="Cari"
            columns="grid-cols-1 sm:grid-cols-3"
        >
            <div class="sm:col-span-2">
                <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Cari Aset</label>
                <input
                    type="text"
                    name="q"
                    value="{{ $q }}"
                    placeholder="Cari nama atau kode aset..."
                    class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                >
            </div>
        </x-ui.filter-bar>

        {{-- ===== Tabel Aset Tetap ===== --}}
        <x-ui.data-table
            title="Daftar Aset Tetap"
            subtitle="Rincian nilai perolehan, akumulasi penyusutan, dan nilai buku saat ini"
            :empty="$aset->isEmpty()"
            emptyMessage="Tidak ada data aset tetap."
        >
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-left">Kode &amp; Nama Aset</th>
                    <th class="px-4 py-3 text-left">Kategori</th>
                    <th class="px-4 py-3 text-left">Tgl Perolehan</th>
                    <th class="px-4 py-3 text-right">Nilai Perolehan (Rp)</th>
                    <th class="px-4 py-3 text-right">Susut / Bln (Rp)</th>
                    <th class="px-4 py-3 text-right">Akum. Penyusutan (Rp)</th>
                    <th class="px-4 py-3 text-right">Nilai Buku (Rp)</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </x-slot:head>

            @foreach($aset as $a)
                @php
                    $nilaiBuku = $a->nilai_perolehan - $a->akum_penyusutan;
                    $susutPerBulan = (strtolower((string) $a->kategori) !== 'tanah' && (int) $a->umur_bulan > 0)
                        ? round(max(0, (float) $a->nilai_perolehan - (float) $a->nilai_residu) / (int) $a->umur_bulan)
                        : 0;
                    $statusKey = strtolower((string) $a->status);
                    $badgeVariant = match($statusKey) {
                        'aktif' => 'success',
                        'habis_susut' => 'warning',
                        'dilepas', 'dijual', 'rusak' => 'danger',
                        default => 'neutral',
                    };
                    $statusLabel = match($statusKey) {
                        'aktif' => 'Aktif',
                        'habis_susut' => 'Habis Susut',
                        'dilepas' => 'Dilepas',
                        default => strtoupper($statusKey),
                    };
                @endphp
                <tr>
                    <td class="px-4 py-3">
                        <div class="font-mono text-sm font-semibold text-merah-600">{{ $a->kode_aset }}</div>
                        <div class="text-sm font-medium text-ink-900">{{ $a->nama_aset }}</div>
                    </td>
                    <td class="px-4 py-3 text-sm capitalize text-ink-700">{{ $a->kategori }}</td>
                    <td class="whitespace-nowrap px-4 py-3 font-mono text-sm tabular-nums text-ink-700">
                        {{ $a->tgl_perolehan->format('d M Y') }}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm tabular-nums">
                        {{ number_format($a->nilai_perolehan, 0, ',', '.') }}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm tabular-nums text-ink-700">
                        @if($susutPerBulan > 0)
                            {{ number_format($susutPerBulan, 0, ',', '.') }}
                            <div class="text-xs text-ink-500">{{ $a->umur_bulan }} bln</div>
                        @elseif(strtolower((string) $a->kategori) !== 'tanah' && strtolower((string) $a->status) === 'aktif' && (int) $a->umur_bulan <= 0)
                            <span class="inline-flex items-center rounded-md bg-padi-100 px-2 py-0.5 font-sans text-xs font-semibold text-padi-600">
                                Umur belum diatur
                            </span>
                        @else
                            <span class="text-ink-500">—</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm tabular-nums text-ink-700">
                        {{ number_format($a->akum_penyusutan, 0, ',', '.') }}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm font-bold tabular-nums">
                        {{ number_format($nilaiBuku, 0, ',', '.') }}
                    </td>
                    <td class="px-4 py-3 text-center">
                        <x-ui.status-badge :variant="$badgeVariant" :label="$statusLabel" />
                    </td>
                    <td class="px-4 py-3 text-right">
                        <a href="{{ route('akuntansi.aset-tetap.edit', $a->id_aset) }}"
                           class="inline-flex items-center rounded-md bg-padi-100 px-2.5 py-1 text-sm font-semibold text-padi-600 transition-colors hover:bg-padi-500 hover:text-ink-950">
                            Edit
                        </a>
                    </td>
                </tr>
            @endforeach

            @if($aset->hasPages())
                <x-slot:pagination>
                    {{ $aset->links() }}
                </x-slot:pagination>
            @endif
        </x-ui.data-table>
    @endif

</x-layouts.akuntansi>
