<x-layouts.akuntansi title="Detail Piutang">

    {{-- ===== Header Banner Gelap ===== --}}
    <x-ui.page-banner
        title="Detail Piutang"
        eyebrow="Buku Keuangan · Rincian Piutang"
        :subtitle="'Debitur: ' . ($item->pihak->nama ?? '-') . ' · Sumber ' . $item->sumber_tipe . ' #' . $item->sumber_id"
    >
        <x-slot:actions>
            <a href="{{ route('keuangan.piutang.index') }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-ink-700 bg-ink-800 px-3 py-2 text-sm font-medium text-paper-100 transition-colors hover:bg-ink-700 hover:text-white">
                <span>&larr; Kembali ke Daftar Piutang</span>
            </a>
            @if($item->status !== 'lunas')
                <a href="{{ route('keuangan.pelunasan.create', ['jenis' => 'terima_piutang', 'id_pihak' => $item->id_pihak]) }}"
                   class="inline-flex items-center gap-1.5 rounded-lg bg-merah-500 px-3.5 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-merah-600">
                    <span>Terima Pelunasan</span>
                </a>
            @endif
        </x-slot:actions>
    </x-ui.page-banner>

    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
        <div class="rounded-xl border border-paper-300 bg-white p-5 shadow-xs">
            <x-ui.section-header title="Informasi Piutang" />
            <dl class="mt-3 space-y-3 text-sm">
                <div class="flex justify-between border-b border-paper-200 pb-2">
                    <dt class="text-ink-700">Pihak (Debitur)</dt>
                    <dd class="font-semibold text-ink-900">{{ $item->pihak->nama ?? '-' }}</dd>
                </div>
                <div class="flex justify-between border-b border-paper-200 pb-2">
                    <dt class="text-ink-700">Tanggal Transaksi</dt>
                    <dd class="font-mono tabular-nums">{{ $item->tanggal->format('d M Y') }}</dd>
                </div>
                <div class="flex justify-between border-b border-paper-200 pb-2">
                    <dt class="text-ink-700">Jatuh Tempo</dt>
                    <dd class="font-mono tabular-nums {{ $item->tgl_jatuh_tempo->isPast() && $item->status !== 'lunas' ? 'font-bold text-merah-600' : '' }}">
                        {{ $item->tgl_jatuh_tempo->format('d M Y') }}
                    </dd>
                </div>
                <div class="flex justify-between border-b border-paper-200 pb-2">
                    <dt class="text-ink-700">Sumber</dt>
                    <dd class="font-mono text-sm">{{ $item->sumber_tipe }} (ID: {{ $item->sumber_id }})</dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt class="text-ink-700">Status</dt>
                    <dd>
                        @if($item->status === 'lunas')
                            <x-ui.status-badge status="lunas" label="Lunas" />
                        @elseif($item->status === 'sebagian')
                            <x-ui.status-badge status="sebagian" label="Sebagian" />
                        @else
                            <x-ui.status-badge variant="danger" label="Belum Lunas" />
                        @endif
                    </dd>
                </div>
            </dl>
        </div>

        <div class="rounded-xl border border-paper-300 border-t-4 border-t-sawah-500 bg-white p-5 shadow-xs">
            <x-ui.section-header title="Ringkasan Nilai" />
            <dl class="mt-3 space-y-3 text-sm">
                <div class="flex justify-between border-b border-paper-200 pb-2">
                    <dt class="text-ink-700">Nilai Awal</dt>
                    <dd class="font-mono font-semibold tabular-nums">Rp {{ number_format($item->nilai_awal, 2, ',', '.') }}</dd>
                </div>
                <div class="flex justify-between border-b border-paper-200 pb-2">
                    <dt class="text-ink-700">Telah Dibayar</dt>
                    <dd class="font-mono font-semibold tabular-nums text-sawah-600">Rp {{ number_format($item->nilai_terbayar, 2, ',', '.') }}</dd>
                </div>
                <div class="flex items-center justify-between rounded-lg bg-paper-50 px-3 py-2.5 text-base font-bold">
                    <dt class="text-ink-900">Sisa Piutang</dt>
                    <dd class="font-mono tabular-nums {{ $item->sisa() > 0 ? 'text-merah-600' : 'text-sawah-600' }}">
                        Rp {{ number_format($item->sisa(), 2, ',', '.') }}
                    </dd>
                </div>
            </dl>
        </div>
    </div>

</x-layouts.akuntansi>
