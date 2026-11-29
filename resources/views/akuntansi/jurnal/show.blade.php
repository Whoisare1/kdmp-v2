<x-layouts.akuntansi title="Detail Transaksi Jurnal #{{ $jurnal->nota }}">

    @php
        $totalDebetNota = $barisSatuNota->sum('debet');
        $totalKreditNota = $barisSatuNota->sum('kredit');
        $isNotaBalance = abs($totalDebetNota - $totalKreditNota) < 0.01;
    @endphp

    <div x-data="{ openBalikModal: {{ request()->boolean('balik') && $bisaDibalik ? 'true' : 'false' }} }">

        {{-- ===== Header Banner Gelap ===== --}}
        <x-ui.page-banner
            title="Nota Jurnal {{ $jurnal->nota }}"
            eyebrow="Akuntansi · Detail Jurnal"
            subtitle="Rincian baris debet dan kredit untuk transaksi nota {{ $jurnal->nota }}."
            :count="$barisSatuNota->count() . ' baris'"
        >
            <x-slot:actions>
                <a
                    href="{{ route('akuntansi.jurnal.index') }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-ink-700 bg-ink-800 px-3.5 py-2 text-sm font-medium text-paper-100 transition-colors hover:bg-ink-700 hover:text-white"
                >
                    <span>&larr; Kembali ke Buku Jurnal</span>
                </a>

                @if($isPembalik)
                    <x-ui.status-badge variant="warning" label="JURNAL PEMBALIK" />
                @elseif($jurnalPembalik)
                    <a
                        href="{{ route('akuntansi.jurnal.show', $jurnalPembalik->id_jurnal) }}"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-padi-500 bg-padi-500 px-3.5 py-2 text-sm font-semibold text-ink-950 transition-colors hover:bg-padi-600"
                    >
                        <span>Lihat Pembalik ({{ $jurnalPembalik->nota }}) &rarr;</span>
                    </a>
                @elseif($bisaDibalik)
                    <button
                        type="button"
                        @click="openBalikModal = true"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-merah-500 px-4 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-merah-600"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                        </svg>
                        <span>Buat Jurnal Pembalik</span>
                    </button>
                @endif

                @if(! $jurnal->status_posting)
                    <form action="{{ route('akuntansi.jurnal.posting-semua') }}" method="POST">
                        @csrf
                        <input type="hidden" name="nota" value="{{ $jurnal->nota }}">
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-padi-500 px-4 py-2 text-sm font-semibold text-ink-950 transition-colors hover:bg-padi-600">
                            <span>⚡ Posting Sekarang</span>
                        </button>
                    </form>
                @endif
            </x-slot:actions>
        </x-ui.page-banner>

        {{-- ===== Banner Info Jika Sudah Dibalik ===== --}}
        @if($jurnalPembalik)
            <div class="mb-5 flex flex-col gap-3 rounded-xl border border-padi-500/50 border-l-4 border-l-padi-500 bg-padi-100/80 px-4 py-3.5 text-sm text-ink-900 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <strong>Nota ini sudah dinetralkan dengan Jurnal Pembalik</strong>
                    (<span class="font-mono font-bold">{{ $jurnalPembalik->nota }}</span> pada {{ \Carbon\Carbon::parse($jurnalPembalik->tanggal_transaksi)->format('d M Y') }}).
                    Jejak audit transaksi asli tetap disimpan sesuai standar akuntansi.
                </div>
                <a
                    href="{{ route('akuntansi.jurnal.show', $jurnalPembalik->id_jurnal) }}"
                    class="inline-flex shrink-0 items-center rounded-lg bg-ink-900 px-3.5 py-2 text-sm font-semibold text-paper-50 hover:bg-ink-800"
                >
                    Buka {{ $jurnalPembalik->nota }} &rarr;
                </a>
            </div>
        @endif

        {{-- ===== Metadata Transaksi ===== --}}
        <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
            <x-ui.kpi-card
                label="Waktu Transaksi"
                value="{{ \Carbon\Carbon::parse($jurnal->tanggal_transaksi)->translatedFormat('d F Y') }}"
                caption="Pukul {{ \Carbon\Carbon::parse($jurnal->tanggal_transaksi)->format('H:i:s') }}"
                accent="ink"
                :mono="false"
            />
            <x-ui.kpi-card
                label="Entitas / Unit"
                value="{{ $jurnal->entitas?->nama_entitas ?? 'Entitas #' . $jurnal->id_entitas }}"
                caption="Unit pencatat transaksi"
                accent="sawah"
                :mono="false"
            />
            <x-ui.kpi-card
                label="Keterangan"
                value="{{ $jurnal->keterangan ?? '—' }}"
                caption="Status: {{ $jurnal->status_posting ? 'POSTED di Buku Besar' : 'PENDING (Antrean)' }}"
                accent="padi"
                :mono="false"
            />
        </div>

        {{-- ===== Tabel Baris Satu Nota ===== --}}
        <x-ui.data-table
            title="Rincian Baris Jurnal ({{ $jurnal->nota }})"
            subtitle="{{ $barisSatuNota->count() }} baris debet/kredit tercatat"
        >
            <x-slot:header>
                <x-ui.status-badge
                    :status="$isNotaBalance ? 'balanced' : 'unbalanced'"
                    :label="$isNotaBalance ? 'Balance (Seimbang)' : 'Tidak Balance'"
                />
            </x-slot:header>

            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-left">Kode Akun</th>
                    <th class="px-4 py-3 text-left">Nama Rekening</th>
                    <th class="px-4 py-3 text-right">Debet (Rp)</th>
                    <th class="px-4 py-3 text-right">Kredit (Rp)</th>
                    <th class="px-4 py-3 text-right">Saldo Akun (Saat Transaksi)</th>
                    <th class="px-4 py-3 text-center">Status</th>
                </tr>
            </x-slot:head>

            @foreach($barisSatuNota as $row)
                <tr class="{{ $row->id_jurnal === $jurnal->id_jurnal ? 'bg-padi-100/40' : '' }}">
                    <td class="px-4 py-3 font-mono text-sm font-semibold text-merah-600">
                        {{ $row->kode_anak }}
                    </td>
                    <td class="px-4 py-3 text-sm font-medium text-ink-900">
                        {{ $row->akun?->nama_rekening ?? '-' }}
                    </td>
                    <td class="px-4 py-3 text-right font-mono text-sm font-semibold tabular-nums">
                        {{ $row->debet > 0 ? number_format($row->debet, 0, ',', '.') : '—' }}
                    </td>
                    <td class="px-4 py-3 text-right font-mono text-sm font-semibold tabular-nums">
                        {{ $row->kredit > 0 ? number_format($row->kredit, 0, ',', '.') : '—' }}
                    </td>
                    <td class="px-4 py-3 text-right font-mono text-sm font-bold tabular-nums {{ $row->saldo < 0 ? 'text-merah-600' : 'text-sawah-600' }}">
                        {{ number_format($row->saldo, 0, ',', '.') }}
                    </td>
                    <td class="px-4 py-3 text-center">
                        <x-ui.status-badge
                            :status="$row->status_posting ? 'posted' : 'pending'"
                            :label="$row->status_posting ? 'POSTED' : 'PENDING'"
                        />
                    </td>
                </tr>
            @endforeach

            <x-slot:foot>
                <tr class="text-sm">
                    <td colspan="2" class="px-4 py-3 text-right text-xs font-bold uppercase tracking-wider text-ink-700">Total Transaksi:</td>
                    <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($totalDebetNota, 0, ',', '.') }}</td>
                    <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($totalKreditNota, 0, ',', '.') }}</td>
                    <td colspan="2" class="px-4 py-3 text-center">
                        <x-ui.status-badge
                            :status="$isNotaBalance ? 'balanced' : 'unbalanced'"
                            :label="$isNotaBalance ? '✓ Balance (Seimbang)' : '✕ Tidak Balance'"
                        />
                    </td>
                </tr>
            </x-slot:foot>
        </x-ui.data-table>

        {{-- ===== MODAL KONFIRMASI JURNAL PEMBALIK ===== --}}
        @if($bisaDibalik)
            <div
                x-show="openBalikModal"
                x-transition.opacity
                x-cloak
                @keydown.escape.window="openBalikModal = false"
                class="fixed inset-0 z-50 flex items-center justify-center bg-ink-950/65 p-4 backdrop-blur-[2px]"
            >
                <div @click.stop class="flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-xl border border-paper-300 bg-white shadow-2xl">
                    <div class="flex items-center justify-between bg-ink-900 px-5 py-4 text-paper-50">
                        <div>
                            <h3 class="font-display text-lg font-semibold text-white">Buat Jurnal Pembalik</h3>
                            <p class="text-xs text-paper-200">Menetralkan nota <span class="font-mono font-bold text-padi-300">{{ $jurnal->nota }}</span> dengan membalik posisi Debet &harr; Kredit.</p>
                        </div>
                        <button type="button" @click="openBalikModal = false" class="rounded-lg p-1.5 text-paper-200 hover:bg-ink-700 hover:text-white">✕</button>
                    </div>

                    <form method="POST" action="{{ route('akuntansi.jurnal.balik', $jurnal->id_jurnal) }}" class="custom-scrollbar flex-1 overflow-y-auto p-5 space-y-4">
                        @csrf
                        @idempotency

                        <div class="rounded-lg border border-padi-500/50 border-l-4 border-l-padi-500 bg-padi-100/70 px-4 py-3 text-sm text-ink-900">
                            <strong>Catatan Audit:</strong> Jurnal asli tidak dihapus, melainkan dibuatkan jurnal pembalik baru (<span class="font-mono font-semibold">REV-{{ $jurnal->nota }}</span>) sehingga saldo Buku Besar &amp; Neraca kembali netral. Setelah dibalik, Anda bisa menginput ulang transaksi yang benar.
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-ink-800">
                                    Tanggal Pembalik <span class="text-merah-500">*</span>
                                </label>
                                <input
                                    type="date"
                                    name="tanggal_pembalik"
                                    value="{{ old('tanggal_pembalik', \Carbon\Carbon::parse($jurnal->tanggal_transaksi)->toDateString()) }}"
                                    required
                                    class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2.5 font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                                >
                            </div>
                            <div class="sm:col-span-2">
                                <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-ink-800">
                                    Alasan Pembalikan <span class="text-merah-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    name="alasan"
                                    value="{{ old('alasan') }}"
                                    required
                                    minlength="3"
                                    maxlength="200"
                                    placeholder="Contoh: Salah nominal, salah pilih akun COA, atau input ganda"
                                    class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2.5 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                                >
                            </div>
                        </div>

                        {{-- Pratinjau Baris Pembalik (Debet <-> Kredit ditukar) --}}
                        <div>
                            <p class="mb-2 text-xs font-bold uppercase tracking-wider text-ink-800">Pratinjau Jurnal Pembalik yang Akan Dibuat:</p>
                            <div class="overflow-hidden rounded-lg border border-paper-300">
                                <table class="w-full text-left text-sm">
                                    <thead class="border-b border-paper-300 bg-paper-100 text-xs font-bold uppercase tracking-wider text-ink-800">
                                        <tr>
                                            <th class="px-3.5 py-2">Akun COA</th>
                                            <th class="px-3.5 py-2 text-right">Debet Baru (Rp)</th>
                                            <th class="px-3.5 py-2 text-right">Kredit Baru (Rp)</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-paper-200 bg-white">
                                        @foreach($barisSatuNota as $row)
                                            <tr>
                                                <td class="px-3.5 py-2">
                                                    <span class="font-mono font-semibold text-merah-600">{{ $row->kode_anak }}</span>
                                                    <span class="ml-1 text-ink-900">{{ $row->akun?->nama_rekening ?? '-' }}</span>
                                                </td>
                                                {{-- Kredit lama menjadi Debet baru --}}
                                                <td class="px-3.5 py-2 text-right font-mono font-semibold tabular-nums text-sawah-600">
                                                    {{ $row->kredit > 0 ? number_format($row->kredit, 0, ',', '.') : '—' }}
                                                </td>
                                                {{-- Debet lama menjadi Kredit baru --}}
                                                <td class="px-3.5 py-2 text-right font-mono font-semibold tabular-nums text-padi-600">
                                                    {{ $row->debet > 0 ? number_format($row->debet, 0, ',', '.') : '—' }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-2.5 border-t border-paper-200 pt-4">
                            <button
                                type="button"
                                @click="openBalikModal = false"
                                class="rounded-lg border border-paper-300 bg-white px-4 py-2.5 text-sm font-semibold text-ink-800 hover:bg-paper-200"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-merah-500 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-merah-600"
                            >
                                <span>↺ Konfirmasi &amp; Posting Pembalik</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

    </div>

</x-layouts.akuntansi>
