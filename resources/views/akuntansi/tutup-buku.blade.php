<x-layouts.akuntansi title="Tutup Buku">

    {{-- ===== Header Banner Gelap ===== --}}
    <x-ui.page-banner
        title="Tutup Buku Akhir Tahun"
        eyebrow="Akuntansi · Finalisasi Periode"
        subtitle="Sistem memfinalisasi saldo akhir 12 bulan ke tabel Neraca dan mengunci periode buku secara permanen dengan masa tenggang (grace period) hingga Maret tahun berikutnya."
        :count="'Tahun ' . $tahun"
    >
        <x-slot:actions>
            <form method="GET" action="{{ route('akuntansi.tutup-buku.index') }}" class="flex items-center gap-2">
                <input
                    type="number"
                    name="tahun"
                    value="{{ $tahun }}"
                    min="2000"
                    max="2099"
                    class="w-24 rounded-lg border border-ink-700 bg-ink-800 px-2.5 py-2 font-mono text-sm tabular-nums text-white focus:border-merah-500 focus:outline-none"
                >
                <button type="submit" class="rounded-lg bg-merah-500 px-3.5 py-2 text-sm font-semibold text-white transition-colors hover:bg-merah-600">
                    Cek Status
                </button>
            </form>
        </x-slot:actions>
    </x-ui.page-banner>

    @if(isset($message))
        <div class="mb-5 rounded-xl border border-padi-500/50 border-l-4 border-l-padi-500 bg-padi-100/80 px-4 py-3 text-sm text-ink-900">
            {{ $message }}
        </div>
    @else
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">

        {{-- ===== Kolom Kiri: Pra-Kondisi & Preview Laba/Rugi ===== --}}
        <div class="space-y-6 lg:col-span-3">

            {{-- Pra-Kondisi --}}
            <x-ui.data-table
                title="Pra-Kondisi Sebelum Finalisasi"
                subtitle="Seluruh syarat harus berstatus Siap sebelum periode dikunci"
            >
                <x-slot:head>
                    <tr>
                        <th class="w-8 px-4 py-3 text-left">#</th>
                        <th class="px-4 py-3 text-left">Kondisi</th>
                        <th class="w-28 px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-left">Keterangan</th>
                    </tr>
                </x-slot:head>

                @foreach($praKondisi as $p)
                    <tr class="{{ $p['lulus'] ? '' : 'bg-merah-50/60' }}">
                        <td class="px-4 py-3 font-mono text-sm text-ink-600">{{ $p['no'] }}</td>
                        <td class="px-4 py-3 text-sm font-medium">{{ $p['label'] }}</td>
                        <td class="px-4 py-3 text-center">
                            <x-ui.status-badge
                                :status="$p['lulus'] ? 'valid' : 'error'"
                                :label="$p['lulus'] ? '✓ Siap' : '✕ Belum'"
                            />
                        </td>
                        <td class="px-4 py-3 font-mono text-sm text-ink-700">
                            {{ $p['detail'] ?? '—' }}
                        </td>
                    </tr>
                @endforeach
            </x-ui.data-table>

            {{-- Preview Laba/Rugi --}}
            <div class="rounded-xl border border-paper-300 bg-white p-5 shadow-xs">
                <x-ui.section-header
                    title="Ringkasan Laba/Rugi Tahun {{ $tahun }}"
                    subtitle="Bersumber dari akumulasi 12 bulan tabel buku_besar"
                />
                <div class="divide-y divide-paper-200 overflow-hidden rounded-lg border border-paper-300">
                    <div class="flex items-center justify-between px-4 py-3">
                        <span class="text-sm font-medium text-ink-700 sm:text-sm">Total Pendapatan Penjualan</span>
                        <span class="text-right font-mono text-sm font-semibold tabular-nums text-sawah-600">
                            Rp {{ number_format($ringkasan['total_pendapatan'], 0, ',', '.') }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between px-4 py-3">
                        <span class="text-sm font-medium text-ink-700 sm:text-sm">Total Harga Pokok Penjualan (HPP)</span>
                        <span class="text-right font-mono text-sm font-semibold tabular-nums text-merah-600">
                            (Rp {{ number_format($ringkasan['total_hpp'], 0, ',', '.') }})
                        </span>
                    </div>
                    <div class="flex items-center justify-between px-4 py-3">
                        <span class="text-sm font-medium text-ink-700 sm:text-sm">Total Biaya Operasional &amp; Beban</span>
                        <span class="text-right font-mono text-sm font-semibold tabular-nums text-merah-600">
                            (Rp {{ number_format($ringkasan['total_biaya'], 0, ',', '.') }})
                        </span>
                    </div>
                    <div class="flex items-center justify-between border-t-2 border-paper-300 bg-paper-50 px-4 py-3.5">
                        <span class="text-sm font-bold text-ink-900">Laba / (Rugi) Bersih Tahun Berjalan</span>
                        <span class="text-right font-mono text-base font-bold tabular-nums {{ $ringkasan['laba_bersih'] >= 0 ? 'text-sawah-600' : 'text-merah-600' }}">
                            {{ $ringkasan['laba_bersih'] >= 0 ? '' : '(' }}Rp {{ number_format(abs($ringkasan['laba_bersih']), 0, ',', '.') }}{{ $ringkasan['laba_bersih'] >= 0 ? '' : ')' }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== Kolom Kanan: Form Finalisasi Tutup Buku ===== --}}
        <div class="lg:col-span-2">
            <div class="space-y-4 rounded-xl border border-paper-300 border-t-4 {{ $isLocked ? 'border-t-ink-700' : ($semuaLulus ? 'border-t-merah-500' : 'border-t-padi-500') }} bg-white p-5 shadow-xs">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-ink-900">
                        🔒 Finalisasi Tutup Buku {{ $tahun }}
                    </h2>
                    @if($isLocked)
                        <x-ui.status-badge status="neutral" label="LOCKED" />
                    @elseif($semuaLulus)
                        <x-ui.status-badge status="valid" label="Siap Finalisasi" />
                    @else
                        <x-ui.status-badge status="warning" label="Belum Siap" />
                    @endif
                </div>

                @if($isLocked)
                    <div class="rounded-lg border border-paper-300 bg-paper-50 px-3.5 py-3 text-sm text-ink-700">
                        <p class="font-semibold text-ink-900">Tahun Buku Ini Sudah Dikunci (LOCKED)</p>
                        <p class="mt-1 leading-relaxed">
                            Seluruh mutasi tahun {{ $tahun }} telah dibukukan permanen ke tabel Neraca dan tidak dapat diubah kembali.
                        </p>
                    </div>
                @elseif($semuaLulus)
                    <div class="rounded-lg border border-padi-500/50 border-l-4 border-l-padi-500 bg-padi-100/80 px-3.5 py-2.5 text-sm text-ink-900">
                        <strong>Peringatan Penting:</strong>
                        <ul class="mt-1 list-inside list-disc space-y-1">
                            <li>Tindakan ini <strong>PERMANEN</strong> dan mengunci pembukuan tahun {{ $tahun }}.</li>
                            <li>Saldo akhir seluruh rekening akan disimpan ke tabel <strong>Neraca</strong>.</li>
                            <li>Transaksi di tahun buku baru tetap dapat berjalan normal secara terisolasi.</li>
                        </ul>
                    </div>

                    <form method="POST" action="{{ route('akuntansi.tutup-buku.store') }}">
                        @csrf
                        <input type="hidden" name="tahun" value="{{ $tahun }}">

                        <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-paper-300 bg-paper-50 p-3">
                            <input type="checkbox" name="konfirmasi" value="1" id="cb_konfirmasi"
                                   class="mt-0.5 h-4 w-4 rounded border-paper-300 text-merah-600 focus:ring-merah-500"
                                   onchange="document.getElementById('btn_finalisasi').disabled = !this.checked">
                            <span class="text-sm text-ink-900">
                                Saya memahami bahwa tindakan penutupan buku ini permanen dan tidak dapat dibatalkan.
                            </span>
                        </label>

                        <button type="submit" id="btn_finalisasi" disabled
                                class="mt-4 w-full rounded-lg bg-merah-500 px-4 py-3 text-sm font-bold text-white shadow-xs transition hover:bg-merah-600 disabled:cursor-not-allowed disabled:opacity-40">
                            ⚠️ Finalisasi Tutup Buku {{ $tahun }}
                        </button>
                    </form>
                @else
                    <p class="text-sm text-ink-700">
                        Tombol Finalisasi akan aktif setelah semua pra-kondisi di sebelah kiri berstatus <strong>Siap</strong>.
                    </p>

                    @php
                        $belumLulus = collect($praKondisi)->where('lulus', false);
                    @endphp
                    <ul class="space-y-1.5 rounded-lg border border-merah-400/50 bg-merah-50 p-3">
                        @foreach($belumLulus as $bl)
                            <li class="flex items-start gap-2 text-xs text-merah-600">
                                <span class="mt-0.5 shrink-0 font-bold">✕</span>
                                <span>{{ $bl['label'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
    @endif

</x-layouts.akuntansi>
