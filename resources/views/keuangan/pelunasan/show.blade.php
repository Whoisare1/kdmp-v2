<x-layouts.akuntansi title="Detail Pelunasan — {{ $pelunasan->kode_pelunasan }}" :showQuickNav="false">

    <div class="mx-auto max-w-5xl space-y-5">

        {{-- ===== Header Banner Gelap ===== --}}
        <x-ui.page-banner
            :title="$pelunasan->kode_pelunasan"
            :eyebrow="$pelunasan->jenis === 'terima_piutang' ? 'Penjualan · Pelunasan Piutang' : 'Pembelian · Pelunasan Hutang'"
            :subtitle="'Tanggal ' . $pelunasan->tanggal->format('d M Y') . ' · Pihak: ' . ($pelunasan->pihak->nama ?? '-')"
        >
            <x-slot:actions>
                <a href="{{ route('keuangan.pelunasan.index', ['jenis' => $pelunasan->jenis]) }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-ink-700 bg-ink-800 px-3 py-2 text-sm font-medium text-paper-100 transition-colors hover:bg-ink-700 hover:text-white">
                    &larr; Daftar Pelunasan
                </a>
                @if($pelunasan->status_posting === 'T')
                    <x-ui.status-badge status="posted" :label="'✓ Posted — Jurnal #' . $pelunasan->id_jurnal" />
                    <a href="{{ route('akuntansi.jurnal.show', $pelunasan->id_jurnal) }}"
                       class="inline-flex items-center gap-1.5 rounded-lg {{ $pelunasan->jenis === 'bayar_hutang' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-merah-500 hover:bg-merah-600' }} px-3.5 py-1.5 text-sm font-semibold text-white transition-colors">
                        Lihat Jurnal &rarr;
                    </a>
                @else
                    <x-ui.status-badge status="draft" label="Draft" />
                @endif
            </x-slot:actions>
        </x-ui.page-banner>

        {{-- ===== KPI Ringkas ===== --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.kpi-card
                label="Tanggal"
                :value="$pelunasan->tanggal->format('d M Y')"
                accent="blue"
                :mono="false"
            />
            <x-ui.kpi-card
                label="Pihak"
                :value="$pelunasan->pihak->nama ?? '-'"
                accent="teal"
                :mono="false"
            />
            <x-ui.kpi-card
                label="Kas / Bank"
                :value="$pelunasan->kasBank->nama ?? '-'"
                accent="amber"
                :mono="false"
            />
            <x-ui.kpi-card
                label="Total Nilai"
                value="Rp {{ number_format($pelunasan->total_nilai, 2, ',', '.') }}"
                accent="emerald"
            />
        </div>

        {{-- ===== Rincian Transfer / Catatan ===== --}}
        @if(($pelunasan->jenis === 'terima_piutang' && $pelunasan->transfer_penerima_rekening) || $pelunasan->catatan)
            <div class="space-y-3">
                @if($pelunasan->jenis === 'terima_piutang' && $pelunasan->transfer_penerima_rekening)
                    <div class="rounded-xl border border-paper-300 border-l-4 border-l-ink-700 bg-paper-100 p-4 text-xs">
                        <p class="font-bold uppercase tracking-wider text-ink-900">Rincian Transfer Pelunasan</p>
                        <div class="mt-2.5 grid gap-3 text-ink-900 sm:grid-cols-3">
                            <div>
                                <p class="text-xs uppercase text-ink-700">Rekening Pengirim</p>
                                <p class="mt-1 font-semibold">{{ $pelunasan->transfer_pengirim_nama }} · {{ $pelunasan->transfer_pengirim_bank }}</p>
                                <p class="font-mono">{{ $pelunasan->transfer_pengirim_rekening }}</p>
                            </div>
                            <div>
                                <p class="text-xs uppercase text-ink-700">Rekening Penerima</p>
                                <p class="mt-1 font-semibold">{{ $pelunasan->transfer_penerima_nama }}</p>
                                <p class="font-mono">{{ $pelunasan->transfer_penerima_rekening }}</p>
                            </div>
                            <div>
                                <p class="text-xs uppercase text-ink-700">Referensi Transfer</p>
                                <p class="mt-1 break-all font-mono font-semibold">{{ $pelunasan->transfer_no_referensi }}</p>
                                <p class="mt-1 text-sm text-ink-700">
                                    Dikonfirmasi{{ $pelunasan->transfer_dikonfirmasi_pada ? ' pada '.$pelunasan->transfer_dikonfirmasi_pada->format('d M Y H:i') : '' }}
                                </p>
                            </div>
                        </div>
                    </div>
                @endif

                @if($pelunasan->catatan)
                    <div class="rounded-xl border border-paper-300 bg-white p-4 text-xs">
                        <p class="font-semibold uppercase tracking-wider text-ink-600">Catatan</p>
                        <p class="mt-1 text-ink-900">{{ $pelunasan->catatan }}</p>
                    </div>
                @endif
            </div>
        @endif

        {{-- ===== Tabel Alokasi Pembayaran ===== --}}
        <x-ui.data-table
            title="Alokasi Pembayaran"
            :subtitle="$pelunasan->jenis === 'terima_piutang' ? 'Daftar piutang yang dilunasi pada transaksi ini' : 'Daftar hutang yang dilunasi pada transaksi ini'"
        >
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-left">#</th>
                    <th class="px-4 py-3 text-left">Jenis</th>
                    <th class="px-4 py-3 text-left">Akun</th>
                    <th class="px-4 py-3 text-left">Sumber</th>
                    <th class="px-4 py-3 text-right">Nilai Awal (Rp)</th>
                    <th class="px-4 py-3 text-right">Dibayar Sekarang (Rp)</th>
                    <th class="px-4 py-3 text-center">Status Akhir</th>
                </tr>
            </x-slot:head>

            @foreach ($pelunasan->detail as $i => $det)
                @php
                    $ref = $det->piutang ?? $det->hutang;
                    $tipe = $det->piutang ? 'Piutang' : 'Hutang';
                @endphp
                <tr>
                    <td class="px-4 py-3 font-mono text-sm text-ink-600">{{ $i + 1 }}</td>
                    <td class="px-4 py-3">
                        <x-ui.status-badge variant="success" :label="$tipe" />
                    </td>
                    <td class="px-4 py-3 font-mono text-sm {{ $pelunasan->jenis === 'bayar_hutang' ? 'text-emerald-700' : 'text-merah-600' }}">{{ $ref->kode_akun ?? '-' }}</td>
                    <td class="px-4 py-3 text-sm text-ink-700">{{ $ref->sumber_tipe ?? '-' }}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm tabular-nums">
                        {{ $ref ? number_format($ref->nilai_awal, 2, ',', '.') : '-' }}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-sm font-semibold tabular-nums">
                        {{ number_format($det->nilai_bayar, 2, ',', '.') }}
                    </td>
                    <td class="px-4 py-3 text-center">
                        @if($ref)
                            @if($ref->status === 'lunas')
                                <x-ui.status-badge status="lunas" label="Lunas" />
                            @elseif($ref->status === 'sebagian')
                                <x-ui.status-badge status="sebagian" label="Sebagian" />
                            @else
                                <x-ui.status-badge variant="success" label="Belum Lunas" />
                            @endif
                        @endif
                    </td>
                </tr>
            @endforeach

            <x-slot:foot>
                <tr class="text-xs">
                    <td colspan="5" class="px-4 py-3 text-right uppercase tracking-wider text-ink-700">
                        Total Dibayar
                    </td>
                    <td class="px-4 py-3 text-right font-mono text-sm font-bold tabular-nums {{ $pelunasan->jenis === 'bayar_hutang' ? 'text-emerald-700' : 'text-merah-600' }}">
                        Rp {{ number_format($pelunasan->total_nilai, 2, ',', '.') }}
                    </td>
                    <td></td>
                </tr>
            </x-slot:foot>
        </x-ui.data-table>

    </div>

</x-layouts.akuntansi>
