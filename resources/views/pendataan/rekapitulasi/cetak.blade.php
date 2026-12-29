<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rekapitulasi Data {{ $desaAktif?->nama ?? 'Desa' }} — {{ $periodeSurveiLabel }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 12mm 16mm 12mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Arial, Helvetica, sans-serif;
            color: #111827;
            background: #f3f4f6;
            font-size: 9.5pt;
            line-height: 1.4;
        }
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 20;
            background: #18181b;
            color: #fff;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .toolbar-info {
            font-size: 12px;
            color: #d4d4d8;
        }
        .toolbar-actions {
            display: flex;
            gap: 8px;
        }
        .btn {
            border: none;
            border-radius: 6px;
            padding: 7px 14px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-primary {
            background: #059669;
            color: #fff;
        }
        .btn-secondary {
            background: #3f3f46;
            color: #fff;
        }
        .sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 16px auto;
            background: #fff;
            padding: 14mm 12mm;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
        }
        .kop {
            border-bottom: 2.5px solid #111827;
            padding-bottom: 10px;
            margin-bottom: 14px;
            text-align: center;
        }
        .kop h1 {
            margin: 0;
            font-size: 14pt;
            letter-spacing: 0.4px;
            text-transform: uppercase;
        }
        .kop p {
            margin: 3px 0 0;
            font-size: 9.5pt;
            color: #374151;
        }
        .meta-bar {
            display: table;
            width: 100%;
            margin-bottom: 14px;
            border: 1px solid #d1d5db;
            background: #f9fafb;
            padding: 8px 10px;
            font-size: 9pt;
        }
        .meta-row {
            display: table-row;
        }
        .meta-cell {
            display: table-cell;
            padding: 2px 6px;
            width: 50%;
        }
        .summary-grid {
            display: table;
            width: 100%;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 16px;
        }
        .summary-card {
            display: table-cell;
            border: 1px solid #d1d5db;
            border-radius: 4px;
            padding: 8px 10px;
            background: #f9fafb;
            vertical-align: top;
        }
        .summary-card .lbl {
            font-size: 7.5pt;
            text-transform: uppercase;
            color: #6b7280;
            letter-spacing: 0.4px;
        }
        .summary-card .val {
            font-size: 11.5pt;
            font-weight: 700;
            margin-top: 2px;
            color: #111827;
        }
        .summary-card .sub {
            font-size: 7.5pt;
            color: #4b5563;
            margin-top: 2px;
        }
        h2.section-title {
            font-size: 10.5pt;
            font-weight: 700;
            margin: 16px 0 6px;
            padding: 5px 8px;
            background: #f3f4f6;
            border-left: 3px solid #111827;
            break-after: avoid;
            page-break-after: avoid;
        }
        h3.cat-title {
            font-size: 9.5pt;
            font-weight: 700;
            margin: 10px 0 4px;
            color: #1f2937;
            break-after: avoid;
            page-break-after: avoid;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 8.5pt;
        }
        table.data-table thead {
            display: table-header-group;
        }
        table.data-table tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }
        table.data-table th,
        table.data-table td {
            border: 1px solid #cbd5e1;
            padding: 4.5px 6px;
            vertical-align: top;
        }
        table.data-table th {
            background: #f1f5f9;
            font-weight: 700;
            text-align: left;
            font-size: 8pt;
            text-transform: uppercase;
            color: #1e293b;
        }
        .num {
            text-align: right;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .center {
            text-align: center;
        }
        .muted {
            color: #6b7280;
            font-size: 7.5pt;
        }
        .bold {
            font-weight: 700;
        }
        .ttd-wrap {
            margin-top: 24px;
            width: 100%;
            display: table;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .ttd-col {
            display: table-cell;
            width: 50%;
            text-align: center;
            vertical-align: top;
            font-size: 9pt;
        }
        .ttd-space {
            height: 54px;
        }
        @media print {
            body {
                background: #fff;
            }
            .toolbar {
                display: none !important;
            }
            .sheet {
                width: auto;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>

    <div class="toolbar">
        <div class="toolbar-info">
            Pratinjau Dokumen A4 — <strong>{{ $desaAktif?->nama ?? 'Desa' }}</strong> ({{ $periodeSurveiLabel }})
        </div>
        <div class="toolbar-actions">
            <button type="button" class="btn btn-primary" onclick="window.print()">Cetak / Simpan PDF</button>
            <button type="button" class="btn btn-secondary" onclick="window.close()">Tutup</button>
        </div>
    </div>

    <div class="sheet">
        <div class="kop">
            <h1>Rekapitulasi Data Penduduk &amp; Potensi Komoditas Desa</h1>
            <p>
                <strong>{{ $desaAktif?->nama ?? 'Desa' }}</strong>,
                Kecamatan {{ $desaAktif?->parent?->nama ?? 'Batangan' }},
                Kabupaten {{ $desaAktif?->parent?->parent?->nama ?? 'Pati' }}
            </p>
        </div>

        <div class="meta-bar">
            <div class="meta-row">
                <div class="meta-cell"><strong>Periode Survei:</strong> {{ $periodeSurveiLabel }}</div>
                <div class="meta-cell"><strong>Tanggal Cetak:</strong> {{ $tanggalCetak }}</div>
            </div>
            <div class="meta-row">
                <div class="meta-cell"><strong>Wilayah:</strong> {{ $desaAktif?->nama ?? 'Desa' }}</div>
                <div class="meta-cell"><strong>Total Entri:</strong> {{ $totalJenisKomoditas }} Komoditas &bull; {{ $totalProdusenAktif }} Produsen</div>
            </div>
        </div>

        <div class="summary-grid">
            <div class="summary-card">
                <div class="lbl">Total Penduduk</div>
                <div class="val">{{ number_format($demografi['total']) }} Jiwa</div>
                <div class="sub">{{ $demografi['jumlah_rt'] }} data RT/RW</div>
            </div>
            <div class="summary-card">
                <div class="lbl">Komoditas &amp; Produsen</div>
                <div class="val">{{ number_format($totalJenisKomoditas) }} Jenis</div>
                <div class="sub">{{ number_format($totalProdusenAktif) }} produsen aktif</div>
            </div>
            <div class="summary-card">
                <div class="lbl">Total Produksi</div>
                <div class="val">{{ $totalTonDesa }}</div>
                <div class="sub">Ekraf: {{ $totalPcsDesa }}</div>
            </div>
            <div class="summary-card">
                <div class="lbl">Nilai Ekonomi</div>
                <div class="val">Rp {{ number_format($totalNilaiDesa, 0, ',', '.') }}</div>
                <div class="sub">Akumulasi desa</div>
            </div>
        </div>

        {{-- BAGIAN I --}}
        <h2 class="section-title">I. Rekapitulasi Penduduk &amp; Kebutuhan Dasar Warga</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>RT / RW</th>
                    <th class="num">Balita (0–4)</th>
                    <th class="num">Anak (5–9)</th>
                    <th class="num">Remaja (10–19)</th>
                    <th class="num">Dewasa (20–59)</th>
                    <th class="num">Lansia (60+)</th>
                    <th class="num">Total Jiwa</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pendudukRows as $pr)
                    <tr>
                        <td class="bold">{{ $pr->labelRtRw() !== '-' ? $pr->labelRtRw() : ($desaAktif?->nama ?? 'Desa') }}</td>
                        <td class="num">{{ number_format($pr->balita) }}</td>
                        <td class="num">{{ number_format($pr->anak) }}</td>
                        <td class="num">{{ number_format($pr->remaja) }}</td>
                        <td class="num">{{ number_format($pr->dewasa) }}</td>
                        <td class="num">{{ number_format($pr->lansia) }}</td>
                        <td class="num bold">{{ number_format($pr->total_penduduk) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="center muted">Belum ada data penduduk tercatat.</td>
                    </tr>
                @endforelse
                @if($pendudukRows->isNotEmpty())
                    <tr style="background: #f1f5f9;">
                        <td class="bold">TOTAL DESA</td>
                        <td class="num bold">{{ number_format($demografi['balita']) }}</td>
                        <td class="num bold">{{ number_format($demografi['anak']) }}</td>
                        <td class="num bold">{{ number_format($demografi['remaja']) }}</td>
                        <td class="num bold">{{ number_format($demografi['dewasa']) }}</td>
                        <td class="num bold">{{ number_format($demografi['lansia']) }}</td>
                        <td class="num bold">{{ number_format($demografi['total']) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>

        {{-- BAGIAN II --}}
        <h2 class="section-title">II. Ringkasan Potensi Komoditas per Kategori</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Kategori Komoditas</th>
                    <th class="num">Jumlah Komoditas</th>
                    <th class="num">Jumlah Produsen</th>
                    <th class="num">Total Produksi</th>
                    <th class="num">Estimasi Nilai Ekonomi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rekapKategori as $rk)
                    <tr>
                        <td class="bold">{{ $rk['nama'] }}</td>
                        <td class="num">{{ $rk['jumlah_komoditas'] }}</td>
                        <td class="num">{{ $rk['jumlah_produsen'] }} org</td>
                        <td class="num bold">{{ $rk['total_produksi_ton'] }}</td>
                        <td class="num bold">{{ $rk['total_nilai'] > 0 ? 'Rp ' . number_format($rk['total_nilai'], 0, ',', '.') : '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{-- BAGIAN III --}}
        <h2 class="section-title">III. Rekapitulasi Lengkap Komoditas Desa ({{ $periodeSurveiLabel }})</h2>
        @forelse($komoditasByKategori as $grp)
            <h3 class="cat-title">{{ $grp['kategori']->nama }} ({{ $grp['items']->count() }} Komoditas)</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 26px;" class="center">No</th>
                        <th>Nama Komoditas</th>
                        <th class="num">Produsen</th>
                        <th class="num">Total Produksi</th>
                        <th class="num">Harga &amp; Kuantitas Termurah</th>
                        <th class="num">Total Nilai</th>
                        <th>Periode</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($grp['items'] as $idx => $it)
                        <tr>
                            <td class="center">{{ $idx + 1 }}</td>
                            <td>
                                <span class="bold">{{ $it['nama_item'] }}</span>
                                <div class="muted">{{ $it['nama_master'] }}</div>
                            </td>
                            <td class="num">{{ $it['jumlah_produsen'] }} org</td>
                            <td class="num bold">
                                {{ $it['total_ton'] ?: $it['total_produksi'] }}
                                @if($it['total_ton'])
                                    <div class="muted">({{ $it['total_produksi'] }})</div>
                                @endif
                            </td>
                            <td class="num">
                                <span class="bold">{{ $it['harga_termurah'] }}</span>
                                @if($it['kuantitas_termurah'] !== '-')
                                    <div class="muted">Qty: {{ $it['kuantitas_termurah'] }}</div>
                                @endif
                                @if(!empty($it['produsen_termurah']))
                                    <div class="muted">{{ $it['produsen_termurah'] }}</div>
                                @endif
                            </td>
                            <td class="num bold">{{ $it['total_nilai'] > 0 ? 'Rp ' . number_format($it['total_nilai'], 0, ',', '.') : '-' }}</td>
                            <td>{{ $it['periode_produksi'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @empty
            <p class="muted">Belum ada data komoditas pada periode survei ini.</p>
        @endforelse

        {{-- BAGIAN IV --}}
        <h2 class="section-title">IV. Daftar Produsen (Petani / Peternak / Pelaku Usaha)</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 26px;" class="center">No</th>
                    <th style="width: 115px;">Nama Produsen</th>
                    <th style="width: 85px;">No. HP</th>
                    <th style="width: 140px;">Alamat &amp; RT/RW</th>
                    <th>Komoditas yang Dihasilkan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($daftarProdusen as $idx => $p)
                    <tr>
                        <td class="center">{{ $idx + 1 }}</td>
                        <td class="bold">{{ $p->nama_lengkap }}</td>
                        <td>{{ $p->nomor_hp }}</td>
                        <td>
                            {{ $p->alamat }}
                            <div class="muted">{{ $p->rt_rw }}</div>
                        </td>
                        <td>{{ $p->komoditas_text }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="center muted">Belum ada data produsen pada periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="ttd-wrap">
            <div class="ttd-col"></div>
            <div class="ttd-col">
                <div>{{ $desaAktif?->nama ?? 'Desa' }}, {{ $tanggalCetak }}</div>
                <div class="bold" style="margin-top: 2px;">Manajer Koperasi Desa</div>
                <div class="ttd-space"></div>
                <div>( ........................................ )</div>
            </div>
        </div>
    </div>

</body>
</html>
