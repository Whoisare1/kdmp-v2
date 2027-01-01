<x-layouts.app :title="$title" eyebrow="Tingkat 1 Hierarki Komoditas">

    @if(session('success'))
        <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-800 shadow-xs">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="mb-4 rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-800 shadow-xs">
            {{ session('error') }}
        </div>
    @endif

    {{-- Header --}}
    <div class="mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="min-w-0">
            <h2 class="text-lg sm:text-xl font-sans font-semibold text-ink-900">Kategori Komoditas</h2>
            <p class="text-xs text-paper-500 mt-0.5">Kelompok besar komoditas (Pertanian, Peternakan, Perikanan, Ekraf).</p>
        </div>

        <a href="{{ route('master.kategori-komoditas.create') }}"
           class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 h-9 px-4 rounded-lg bg-ink-900 hover:bg-ink-800 text-white font-medium text-xs shadow-xs transition shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Tambah Kategori
        </a>
    </div>

    {{-- Filter Bar --}}
    <div class="mb-5 rounded-xl border border-paper-200 bg-white p-3.5 sm:p-4 shadow-xs">
        <form method="GET" action="{{ route('master.kategori-komoditas.index') }}" class="flex flex-col sm:flex-row sm:items-end gap-2.5">
            <div class="flex-1 min-w-0">
                <x-speech-input
                    name="q"
                    label="Pencarian Kategori"
                    :value="$search"
                    placeholder="Cari nama atau kode kategori..."
                />
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <button type="submit"
                        class="flex-1 sm:flex-initial h-10 px-4 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium shadow-2xs transition cursor-pointer">
                    Cari
                </button>
                @if($search)
                    <a href="{{ route('master.kategori-komoditas.index') }}"
                       class="h-10 inline-flex items-center justify-center px-3.5 rounded-lg border border-paper-300 bg-white text-xs font-medium text-paper-600 hover:text-ink-900 hover:bg-paper-50 transition">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    {{-- Tabel --}}
    <div class="table-responsive-wrapper rounded-xl border border-paper-200 bg-white shadow-xs">
        <table class="w-full min-w-[600px] text-left text-sm">
            <thead class="border-b border-paper-200 bg-paper-50/70 text-[10px] uppercase tracking-wider text-paper-500 font-semibold">
                <tr>
                    <th class="px-4 sm:px-5 py-3 whitespace-nowrap">Kode</th>
                    <th class="px-4 sm:px-5 py-3">Nama Kategori</th>
                    <th class="px-4 sm:px-5 py-3 text-center whitespace-nowrap">Jumlah Master</th>
                    <th class="px-4 sm:px-5 py-3 text-center whitespace-nowrap">Status</th>
                    <th class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-paper-100 text-xs sm:text-sm">
                @forelse($items as $kat)
                    <tr class="hover:bg-paper-50/60 transition-colors">
                        <td class="px-4 sm:px-5 py-3 font-mono text-xs text-paper-500 whitespace-nowrap">{{ $kat->kode }}</td>
                        <td class="px-4 sm:px-5 py-3 font-semibold text-ink-900">{{ $kat->nama }}</td>
                        <td class="px-4 sm:px-5 py-3 text-center whitespace-nowrap">
                            <a href="{{ route('master.master-komoditas.index', ['kategori_id' => $kat->id]) }}"
                               class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-paper-100 text-ink-800 border border-paper-200 hover:bg-paper-200 transition">
                                {{ $kat->master_komoditas_count }} Master
                            </a>
                        </td>
                        <td class="px-4 sm:px-5 py-3 text-center whitespace-nowrap">
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold {{ $kat->is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200' }}">
                                {{ $kat->is_active ? 'Aktif' : 'Non-aktif' }}
                            </span>
                        </td>
                        <td class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-3 text-xs">
                                <a href="{{ route('master.kategori-komoditas.edit', $kat) }}" class="text-ink-800 hover:underline font-medium">Edit</a>
                                <form action="{{ route('master.kategori-komoditas.destroy', $kat) }}" method="POST" class="inline" onsubmit="return confirm('Hapus kategori ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:underline cursor-pointer">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-5 py-10 text-center text-xs text-paper-500">Belum ada kategori komoditas.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if($items->hasPages())
            <div class="px-4 py-3 border-t border-paper-200 bg-paper-50/40">
                {{ $items->links() }}
            </div>
        @endif
    </div>

</x-layouts.app>
