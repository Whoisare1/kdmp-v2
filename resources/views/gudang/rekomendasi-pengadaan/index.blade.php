<x-layouts.app :title="$title" eyebrow="Rekomendasi Pengadaan">
    @if (session('status'))
        <div class="mb-4 rounded-sm border border-sawah-500/40 bg-sawah-100 px-4 py-3 text-sm text-ink-900">{!! session('status') !!}</div>
    @endif
    <p class="mb-4 text-sm text-ink-600">Rekomendasi pengadaan dari desa lain yang membutuhkan komoditas surplus Anda.</p>
    @forelse ($items as $item)
        <div class="mb-4 rounded-sm border border-paper-300 bg-white p-4">
            <div class="mb-3 flex items-start justify-between">
                <div>
                    <span class="font-semibold text-ink-900">{{ $item->hasilDefisit?->komoditas?->nama }}</span>
                    <span class="text-xs text-ink-600">(Defisit: {{ abs($item->hasilDefisit?->selisih ?? 0) }} KG)</span>
                    <p class="text-sm text-ink-700">Dari: <strong>{{ $item->hasilDefisit?->wilayah?->nama }}</strong></p>
                </div>
                <span class="inline-block rounded-sm {{ $item->status === 'diajukan' ? 'bg-amber-100 text-amber-800' : 'bg-sawah-100 text-sawah-800' }} px-2 py-1 text-xs font-semibold">{{ ucfirst($item->status) }}</span>
            </div>
            @if ($item->status === 'diajukan')
                <div class="flex gap-2">
                    <form method="POST" action="{{ route('gudang.rekomendasi-pengadaan.setujui', $item->id_rekomendasi) }}" class="inline">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-sm bg-sawah-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-sawah-700">✓ Setujui</button>
                    </form>
                </div>
            @endif
        </div>
    @empty
        <div class="rounded-sm border border-paper-300 bg-paper-50 px-6 py-12 text-center">
            <p class="text-ink-600">Tidak ada rekomendasi.</p>
        </div>
    @endforelse
    @if ($items->hasPages())
        <div class="mt-6">{{ $items->links() }}</div>
    @endif
</x-layouts.app>
