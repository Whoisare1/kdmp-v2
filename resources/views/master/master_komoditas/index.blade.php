<x-layouts.app :title="$title" eyebrow="Tingkat 2 Hierarki Komoditas">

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
            <h2 class="text-lg sm:text-xl font-sans font-semibold text-ink-900">Master Komoditas</h2>
            <p class="text-xs text-paper-500 mt-0.5">Kelompok komoditas utama (Contoh: Beras, Cabai, Bawang, Kopi, Ayam, Ikan, Garam).</p>
        </div>

        <a href="{{ route('master.master-komoditas.create') }}"
           class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 h-9 px-4 rounded-lg bg-ink-900 hover:bg-ink-800 text-white font-medium text-xs shadow-xs transition shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Tambah Master
        </a>
    </div>

    {{-- Filter Bar --}}
    <div class="mb-5 rounded-xl border border-paper-200 bg-white p-3.5 sm:p-4 shadow-xs">
        <form method="GET" action="{{ route('master.master-komoditas.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <div class="lg:col-span-4 min-w-0">
                <label class="block text-xs font-medium text-paper-700 mb-1.5">Kategori Komoditas</label>
                <select name="kategori_id" onchange="this.form.submit()"
                        class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm text-ink-900 shadow-2xs focus:border-ink-800 focus:outline-none">
                    <option value="">Semua Kategori</option>
                    @foreach($kategoriList as $kat)
                        <option value="{{ $kat->id }}" @selected($kategoriId == $kat->id)>{{ $kat->nama }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-6 min-w-0">
                <x-speech-input
                    name="q"
                    label="Pencarian Master"
                    :value="$search"
                    placeholder="Cari nama atau kode master komoditas..."
                />
            </div>

            <div class="sm:col-span-2 lg:col-span-2 flex items-center gap-2">
                <button type="submit"
                        class="flex-1 h-10 px-4 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium shadow-2xs transition cursor-pointer">
                    Filter
                </button>
                @if($kategoriId || $search)
                    <a href="{{ route('master.master-komoditas.index') }}"
                       class="h-10 inline-flex items-center justify-center px-3 rounded-lg border border-paper-300 bg-white text-xs font-medium text-paper-600 hover:text-ink-900 hover:bg-paper-50 transition shrink-0">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    {{-- Tabel --}}
    <div class="table-responsive-wrapper rounded-xl border border-paper-200 bg-white shadow-xs">
        <table class="w-full min-w-[640px] text-left text-sm">
            <thead class="border-b border-paper-200 bg-paper-50/70 text-[10px] uppercase tracking-wider text-paper-500 font-semibold">
                <tr>
                    <th class="px-4 sm:px-5 py-3 whitespace-nowrap">Kode</th>
                    <th class="px-4 sm:px-5 py-3">Master Komoditas</th>
                    <th class="px-4 sm:px-5 py-3 whitespace-nowrap">Kategori</th>
                    <th class="px-4 sm:px-5 py-3 text-center whitespace-nowrap">Subjenis / Item</th>
                    <th class="px-4 sm:px-5 py-3 text-center whitespace-nowrap">Status</th>
                    <th class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-paper-100 text-xs sm:text-sm">
                @forelse($items as $m)
                    <tr class="hover:bg-paper-50/60 transition-colors">
                        <td class="px-4 sm:px-5 py-3 font-mono text-xs text-paper-500 whitespace-nowrap">{{ $m->kode }}</td>
                        <td class="px-4 sm:px-5 py-3 font-semibold text-ink-900">{{ $m->nama }}</td>
                        <td class="px-4 sm:px-5 py-3 whitespace-nowrap">
                            <span class="inline-flex px-2 py-0.5 rounded bg-paper-100 border border-paper-200 text-xs font-medium text-ink-800">
                                {{ $m->kategori?->nama ?? '-' }}
                            </span>
                        </td>
                        <td class="px-4 sm:px-5 py-3 text-center whitespace-nowrap">
                            <a href="{{ route('master.item-komoditas.index', ['master_id' => $m->id]) }}"
                               class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100 transition">
                                {{ $m->items_count }} Item
                            </a>
                        </td>
                        <td class="px-4 sm:px-5 py-3 text-center whitespace-nowrap">
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold {{ $m->is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200' }}">
                                {{ $m->is_active ? 'Aktif' : 'Non-aktif' }}
                            </span>
                        </td>
                        <td class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-3 text-xs">
                                <a href="{{ route('master.master-komoditas.edit', $m) }}" class="text-ink-800 hover:underline font-medium">Edit</a>
                                <form action="{{ route('master.master-komoditas.destroy', $m) }}" method="POST" class="inline" onsubmit="return confirm('Hapus master komoditas ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:underline cursor-pointer">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-5 py-10 text-center text-xs text-paper-500">Belum ada master komoditas.</td>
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
