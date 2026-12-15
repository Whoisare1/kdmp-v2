<x-layouts.app :title="$title" eyebrow="Konsinyasi">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('konsinyasi.setoran.index') }}" class="text-sm font-medium text-ink-700 hover:text-merah-600">
            &larr; Kembali ke Setoran Konsinyasi
        </a>
        @if ($bolehUbah)
            <div class="flex items-center gap-2">
                <a href="{{ route('konsinyasi.setoran.edit', $item->id_setoran) }}" class="rounded-sm border border-paper-300 px-4 py-2 text-sm font-medium text-ink-700 hover:border-merah-400">
                    Ubah Draft
                </a>
                <form method="POST" action="{{ route('konsinyasi.setoran.destroy', $item->id_setoran) }}" onsubmit="return confirm('Hapus draft setoran ini?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded-sm border border-merah-300 px-4 py-2 text-sm font-medium text-merah-700 hover:border-merah-500">
                        Hapus Draft
                    </button>
                </form>
            </div>
        @endif
    </div>

    @if (session('success'))
        <div class="mb-5 rounded-sm border border-sawah-500/40 bg-sawah-50 px-4 py-3 text-sm text-sawah-700">{{ session('success') }}</div>
    @endif
    @if ($errors->has('edit'))
        <div class="mb-5 rounded-sm border border-merah-500/40 bg-merah-50 px-4 py-3 text-sm text-merah-700">{{ $errors->first('edit') }}</div>
    @endif

    @if ($item->status_posting !== 'T')
        <div class="mb-5 rounded-sm border border-padi-500/40 bg-padi-50 px-4 py-3 text-sm text-padi-700">
            Status setoran masih <strong>Belum diposting</strong>. Posting jurnal penyetor (KST) dan penerima (KTR) dilakukan oleh modul Keuangan.
        </div>
    @endif

    <div class="mb-5 grid gap-4 md:grid-cols-2">
        <div class="rounded-sm border border-paper-300 bg-paper-50 p-5">
            <p class="font-mono text-[11px] uppercase tracking-wide text-ink-600/60">Kode Setoran</p>
            <p class="mt-2 font-display text-xl font-semibold text-ink-900">{{ $item->kode_setoran }}</p>
            <p class="mt-1 text-sm text-ink-600">Tanggal: {{ $item->tanggal?->format('d M Y') ?? '-' }}</p>
            <p class="mt-3 text-xs text-ink-600">
                Peran entitas aktif:
                <span class="font-medium text-ink-800">
                    {{ (int) $item->id_entitas_penyetor === $entitasId ? 'Penyetor dana' : 'Penerima dana' }}
                </span>
            </p>
        </div>

        <div class="rounded-sm border border-paper-300 bg-paper-50 p-5">
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <dt class="text-ink-600">Total nilai setoran</dt>
                <dd class="text-right font-semibold text-ink-900">Rp {{ number_format((float) $item->total_nilai, 2, ',', '.') }}</dd>

                <dt class="text-ink-600">Status posting</dt>
                <dd class="text-right font-medium {{ $item->status_posting === 'T' ? 'text-sawah-600' : 'text-padi-700' }}">
                    {{ $item->status_posting === 'T' ? 'Sudah diposting' : 'Belum diposting' }}
                </dd>

                <dt class="text-ink-600">ID Jurnal Penyetor</dt>
                <dd class="text-right font-mono text-xs text-ink-800">{{ $item->id_jurnal_penyetor ? '#'.$item->id_jurnal_penyetor : '-' }}</dd>

                <dt class="text-ink-600">ID Jurnal Penerima</dt>
                <dd class="text-right font-mono text-xs text-ink-800">{{ $item->id_jurnal_penerima ? '#'.$item->id_jurnal_penerima : '-' }}</dd>
            </dl>
        </div>
    </div>

    <div class="mb-5 grid gap-4 md:grid-cols-2">
        <div class="rounded-sm border border-paper-300 bg-paper-50 p-5">
            <p class="font-mono text-[11px] uppercase tracking-wide text-ink-600/60">Pihak Penyetor</p>
            <p class="mt-2 font-semibold text-ink-900">{{ $item->koperasiPenyetor?->nama_entitas ?? '-' }}</p>
            <p class="mt-1 text-sm text-ink-600">
                Kas/Bank: {{ $item->kasBankPenyetor?->nama ?? '-' }}
                @if ($item->kasBankPenyetor)
                    ({{ strtoupper($item->kasBankPenyetor->jenis) }}@if ($item->kasBankPenyetor->no_rekening) — {{ $item->kasBankPenyetor->no_rekening }}@endif)
                @endif
            </p>
        </div>

        <div class="rounded-sm border border-paper-300 bg-paper-50 p-5">
            <p class="font-mono text-[11px] uppercase tracking-wide text-ink-600/60">Pihak Penerima Dana</p>
            <p class="mt-2 font-semibold text-ink-900">{{ $item->koperasiPenerimaDana?->nama_entitas ?? '-' }}</p>
            <p class="mt-1 text-sm text-ink-600">
                Kas/Bank: {{ $item->kasBankPenerima?->nama ?? '-' }}
                @if ($item->kasBankPenerima)
                    ({{ strtoupper($item->kasBankPenerima->jenis) }}@if ($item->kasBankPenerima->no_rekening) — {{ $item->kasBankPenerima->no_rekening }}@endif)
                @endif
            </p>
        </div>
    </div>

    @if ($item->catatan)
        <div class="rounded-sm border border-paper-300 bg-paper-50 p-4 text-sm text-ink-700">
            <span class="font-medium text-ink-900">Catatan:</span> {{ $item->catatan }}
        </div>
    @endif
</x-layouts.app>
