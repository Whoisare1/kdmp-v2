<x-layouts.app :title="$title" eyebrow="Tingkat 3 Hierarki Komoditas">

    <div x-data="{
        modalOpen: false,
        selectedItem: '',
        selectedMaster: '',
        selectedDetailUrl: '',
        petaniList: [],
        openPetani(itemNama, masterNama, detailUrl, list) {
            this.selectedItem = itemNama;
            this.selectedMaster = masterNama;
            this.selectedDetailUrl = detailUrl;
            this.petaniList = list;
            this.modalOpen = true;
        }
    }" @keydown.escape.window="modalOpen = false">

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
                <h2 class="text-lg sm:text-xl font-sans font-semibold text-ink-900">Item / Subjenis Komoditas</h2>
                <p class="text-xs text-paper-500 mt-0.5">Varian spesifik komoditas (Contoh: Beras Mentik, Cabai Rawit, Bawang Merah, Kopi Robusta).</p>
            </div>

            <a href="{{ route('master.item-komoditas.create') }}"
               class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 h-9 px-4 rounded-lg bg-ink-900 hover:bg-ink-800 text-white font-medium text-xs shadow-xs transition shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Tambah Item
            </a>
        </div>

        {{-- Antrean Item Baru di Master "Lainnya" untuk Dikelompokkan --}}
        @if(isset($waitingItems) && $waitingItems->isNotEmpty())
            <div id="waiting-item-alert" class="mb-5 rounded-xl border border-amber-300 bg-amber-50/90 p-4 sm:p-5 shadow-xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-sans font-semibold text-amber-950">
                            Ada {{ $waitingItems->count() }} Item Baru Menunggu Dikelompokkan (Master &ldquo;Lainnya&rdquo;)
                        </h3>
                        <p class="text-xs text-amber-800 mt-0.5">
                            Pilih Master Komoditas yang sesuai atau buat Master baru agar item ini masuk ke hierarki resmi.
                        </p>
                    </div>
                </div>

                @if($errors->any())
                    <div class="rounded-lg bg-red-50 border border-red-200 p-3 text-xs text-red-800">
                        <ul class="list-disc pl-4 space-y-0.5">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="space-y-3">
                    @foreach($waitingItems as $wItem)
                        @php
                            $wKatId = $wItem->masterKomoditas?->id_kategori;
                            $wIsEkraf = \App\Support\KomoditasHelper::isEkrafKategori(
                                $wItem->masterKomoditas?->kategori?->kode,
                                $wItem->masterKomoditas?->kategori?->nama
                            );
                            $wSatuan = $wIsEkraf ? 'pcs' : 'kg';
                        @endphp
                        <div class="rounded-xl border border-amber-200 bg-white p-3.5 sm:p-4 shadow-2xs"
                             x-data="{ mode: '{{ old('waiting_item_id') == $wItem->id ? old('mode', 'existing') : 'existing' }}' }">
                            <form action="{{ route('master.item-komoditas.waiting.assign', $wItem) }}" method="POST" class="space-y-3">
                                @csrf
                                <input type="hidden" name="satuan_standar" value="{{ $wSatuan }}">

                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-900 text-[11px] font-semibold">
                                            {{ $wItem->masterKomoditas?->kategori?->nama ?? 'Kategori' }}
                                        </span>
                                        <span class="text-xs text-paper-500 font-mono">
                                            {{ $wItem->petani_count }} produsen &bull; satuan {{ $wSatuan }}
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-3 text-xs">
                                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                            <input type="radio" name="mode" value="existing" x-model="mode" class="text-ink-900">
                                            <span>Pilih Master Ada</span>
                                        </label>
                                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                            <input type="radio" name="mode" value="new_master" x-model="mode" class="text-ink-900">
                                            <span>Buat Master Baru</span>
                                        </label>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                                    <div class="sm:col-span-4">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">Nama Item</label>
                                        <input type="text" name="nama" value="{{ old('waiting_item_id') == $wItem->id ? old('nama', $wItem->nama) : $wItem->nama }}" required
                                               class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                    </div>

                                    <div class="sm:col-span-5" x-show="mode === 'existing'">
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">Master Komoditas Tujuan</label>
                                        <select name="id_master_komoditas"
                                                class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2.5 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                            <option value="">-- Pilih Master Komoditas --</option>
                                            @foreach($masterList as $m)
                                                <option value="{{ $m->id }}">{{ $m->nama }} ({{ $m->kategori?->nama }})</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="sm:col-span-2" x-show="mode === 'new_master'" x-cloak>
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">Kategori</label>
                                        <select name="new_master_kategori_id"
                                                class="w-full h-9 rounded-lg border border-paper-300 bg-white px-2 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                            @foreach($kategoriList as $katOpt)
                                                <option value="{{ $katOpt->id }}" @selected($wKatId == $katOpt->id)>{{ $katOpt->nama }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="sm:col-span-3" x-show="mode === 'new_master'" x-cloak>
                                        <label class="block text-[11px] font-medium text-paper-700 mb-1">Nama Master Baru</label>
                                        <input type="text" name="new_master_nama" placeholder="Contoh: Bebek, Jamur..."
                                               class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs text-ink-900 focus:border-ink-800 focus:outline-none">
                                    </div>

                                    <div class="sm:col-span-3 flex items-center justify-end gap-2">
                                        <button type="submit"
                                                class="h-9 px-3.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-semibold transition cursor-pointer">
                                            Kelompokkan
                                        </button>
                                        <button type="button"
                                                onclick="if(confirm('Hapus item antrean {{ addslashes($wItem->nama) }}?')) document.getElementById('del-waiting-{{ $wItem->id }}').submit();"
                                                class="h-9 px-3 rounded-lg border border-red-200 bg-white hover:bg-red-50 text-red-600 text-xs font-medium transition cursor-pointer">
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            </form>
                            <form id="del-waiting-{{ $wItem->id }}" action="{{ route('master.item-komoditas.waiting.destroy', $wItem) }}" method="POST" class="hidden">
                                @csrf
                                @method('DELETE')
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Filter Bar --}}
        <div class="mb-5 rounded-xl border border-paper-200 bg-white p-3.5 sm:p-4 shadow-xs">
            <form method="GET" action="{{ route('master.item-komoditas.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="lg:col-span-3 min-w-0">
                    <label class="block text-xs font-medium text-paper-700 mb-1.5">Master Komoditas</label>
                    <select name="master_id" onchange="this.form.submit()"
                            class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm text-ink-900 shadow-2xs focus:border-ink-800 focus:outline-none">
                        <option value="">Semua Master</option>
                        @foreach($masterList as $m)
                            <option value="{{ $m->id }}" @selected($masterId == $m->id)>{{ $m->nama }} ({{ $m->kategori?->nama }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-3 min-w-0">
                    <label class="block text-xs font-medium text-paper-700 mb-1.5">Status Data Petani</label>
                    <select name="status_petani" onchange="this.form.submit()"
                            class="w-full h-10 rounded-lg border border-paper-300 bg-white px-3 text-sm text-ink-900 shadow-2xs focus:border-ink-800 focus:outline-none">
                        <option value="">Semua Status</option>
                        <option value="ada" @selected($statusPetani === 'ada')>Sudah Didata Petani</option>
                        <option value="belum" @selected($statusPetani === 'belum')>Belum Didata Petani</option>
                    </select>
                </div>

                <div class="sm:col-span-2 lg:col-span-4 min-w-0">
                    <x-speech-input
                        name="q"
                        label="Pencarian Item"
                        :value="$search"
                        placeholder="Cari nama atau kode item..."
                    />
                </div>

                <div class="sm:col-span-2 lg:col-span-2 flex items-center gap-2">
                    <button type="submit"
                            class="flex-1 h-10 px-4 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium shadow-2xs transition cursor-pointer">
                        Filter
                    </button>
                    @if($masterId || $statusPetani || $search)
                        <a href="{{ route('master.item-komoditas.index') }}"
                           class="h-10 inline-flex items-center justify-center px-3 rounded-lg border border-paper-300 bg-white text-xs font-medium text-paper-600 hover:text-ink-900 hover:bg-paper-50 transition shrink-0">
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <div class="table-responsive-wrapper rounded-xl border border-paper-200 bg-white shadow-xs">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="border-b border-paper-200 bg-paper-50/70 text-[10px] uppercase tracking-wider text-paper-500 font-semibold">
                    <tr>
                        <th class="px-4 sm:px-5 py-3 whitespace-nowrap">Kode</th>
                        <th class="px-4 sm:px-5 py-3">Nama Subjenis / Item</th>
                        <th class="px-4 sm:px-5 py-3 whitespace-nowrap">Master Komoditas</th>
                        <th class="px-4 sm:px-5 py-3 whitespace-nowrap">Kategori</th>
                        <th class="px-4 sm:px-5 py-3 whitespace-nowrap">Satuan</th>
                        <th class="px-4 sm:px-5 py-3 text-center whitespace-nowrap">Petani</th>
                        <th class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-paper-100">
                    @forelse($items as $it)
                        <tr class="hover:bg-paper-50/60">
                            <td class="px-5 py-3 font-mono text-xs text-paper-500">{{ $it->kode }}</td>
                            <td class="px-5 py-3">
                                <a href="{{ route('master.item-komoditas.show', $it) }}" class="font-semibold text-blue-700 hover:underline">
                                    {{ $it->nama }}
                                </a>
                            </td>
                            <td class="px-5 py-3 text-xs text-paper-800 font-medium">{{ $it->masterKomoditas?->nama ?? '-' }}</td>
                            <td class="px-5 py-3 text-xs text-paper-600">
                                <span class="inline-flex px-2 py-0.5 rounded bg-paper-100 text-[11px]">
                                    {{ $it->masterKomoditas?->kategori?->nama ?? '-' }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-xs font-mono text-paper-600">{{ $it->satuan_standar }}</td>
                            <td class="px-5 py-3 text-center">
                                @php
                                    $petaniJson = $it->petani->map(function ($p) {
                                        $rtRw = [];
                                        if ($p->rt) $rtRw[] = 'RT ' . $p->rt;
                                        if ($p->rw) $rtRw[] = 'RW ' . $p->rw;
                                        $rtRwStr = !empty($rtRw) ? implode(' / ', $rtRw) : '-';

                                        $wilayahDesa = $p->desa ?: ($p->wilayah?->nama ?: '');
                                        $wilayahKec = $p->kecamatan ?: ($p->wilayah?->parent?->nama ?: '');
                                        $wilayahKab = $p->kabupaten ?: '';

                                        return [
                                            'id' => $p->id,
                                            'nama' => $p->nama_lengkap,
                                            'nomor_hp' => $p->nomor_hp ?: '-',
                                            'alamat' => $p->alamat ?: '-',
                                            'rt_rw' => $rtRwStr,
                                            'desa' => $wilayahDesa ?: '-',
                                            'kecamatan' => $wilayahKec ?: '-',
                                            'kabupaten' => $wilayahKab ?: '-',
                                            'estimasi_panen' => $p->pivot?->estimasi_volume_panen ? number_format($p->pivot->estimasi_volume_panen, 0, ',', '.') . ' ' . ($p->pivot->satuan ?? 'kg') : '-',
                                            'harga_satuan' => $p->pivot?->harga_satuan ? 'Rp ' . number_format($p->pivot->harga_satuan, 0, ',', '.') . '/' . ($p->pivot->satuan ?? 'kg') : '-',
                                            'total_nilai' => $p->pivot?->total_nilai ? 'Rp ' . number_format($p->pivot->total_nilai, 0, ',', '.') : '-',
                                            'periode' => $p->pivot?->periode_panen ?: '-',
                                            'show_url' => route('pendataan.petani.show', $p),
                                        ];
                                    });
                                @endphp

                                <button type="button"
                                        @click='openPetani(@json($it->nama), @json($it->masterKomoditas?->nama ?? "-"), @json(route("master.item-komoditas.show", $it)), @json($petaniJson))'
                                        class="group inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold {{ $it->petani_count > 0 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 hover:border-emerald-300' : 'bg-paper-100 text-paper-600 border border-paper-200 hover:bg-paper-200' }} transition-all cursor-pointer focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                                        title="Klik untuk melihat daftar petani penghasil {{ $it->nama }}">
                                    @if($it->petani_count > 0)
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 group-hover:scale-125 transition-transform"></span>
                                    @endif
                                    <span>{{ $it->petani_count }} Petani</span>
                                </button>
                            </td>
                            <td class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-3 text-xs">
                                    <a href="{{ route('master.item-komoditas.show', $it) }}" class="text-emerald-700 hover:underline font-medium">Detail</a>
                                    <a href="{{ route('master.item-komoditas.edit', $it) }}" class="text-ink-800 hover:underline font-medium">Edit</a>
                                    <form action="{{ route('master.item-komoditas.destroy', $it) }}" method="POST" class="inline" onsubmit="return confirm('Hapus item komoditas ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:underline cursor-pointer">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-8 text-center text-sm text-paper-400">Belum ada item / subjenis komoditas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            @if($items->hasPages())
                <div class="p-4 border-t border-paper-200">
                    {{ $items->links() }}
                </div>
            @endif
        </div>

        {{-- Modal Daftar Petani Produsen --}}
        <div x-cloak
             x-show="modalOpen"
             class="fixed inset-0 z-50 overflow-y-auto"
             role="dialog"
             aria-modal="true">
            <!-- Backdrop -->
            <div x-show="modalOpen"
                 x-transition:enter="ease-out duration-200"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-150"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 @click="modalOpen = false"
                 class="fixed inset-0 bg-ink-950/50 backdrop-blur-sm transition-opacity"></div>

            <!-- Dialog Box -->
            <div class="flex min-h-full items-center justify-center p-3 sm:p-6 text-center">
                <div x-show="modalOpen"
                     x-transition:enter="ease-out duration-200"
                     x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                     x-transition:leave="ease-in duration-150"
                     x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                     x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                     class="relative w-full max-w-4xl transform overflow-hidden rounded-2xl bg-white text-left shadow-2xl transition-all border border-paper-200 flex flex-col max-h-[90vh]">
                    
                    <!-- Modal Header -->
                    <div class="px-4 sm:px-6 py-3 sm:py-4 border-b border-paper-200 bg-paper-50 flex items-center justify-between shrink-0">
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="text-base font-display font-semibold text-ink-900">
                                    Daftar Petani Produsen
                                </h3>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                      x-text="petaniList.length + ' Petani Terdaftar'"></span>
                            </div>
                            <p class="text-xs text-paper-600 mt-1">
                                Komoditas: <span class="font-semibold text-ink-900" x-text="selectedItem"></span>
                                <span class="text-paper-400 mx-1">&bull;</span>
                                Master: <span class="text-paper-700" x-text="selectedMaster"></span>
                            </p>
                        </div>
                        <button type="button"
                                @click="modalOpen = false"
                                class="rounded-lg p-1.5 text-paper-400 hover:text-ink-800 hover:bg-paper-200 transition focus:outline-none"
                                aria-label="Tutup modal">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- Modal Body -->
                    <div class="p-6 overflow-y-auto flex-1">
                        <!-- If Empty -->
                        <template x-if="petaniList.length === 0">
                            <div class="text-center py-12 px-4">
                                <div class="mx-auto w-12 h-12 rounded-full bg-paper-100 flex items-center justify-center text-paper-400 mb-3">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                                    </svg>
                                </div>
                                <h4 class="text-sm font-semibold text-ink-900">Belum Ada Data Petani</h4>
                                <p class="text-xs text-paper-500 mt-1 max-w-sm mx-auto">
                                    Belum ada data petani yang terdaftar memproduksi komoditas ini. Petani dapat dihubungkan melalui menu pendataan potensi produksi petani.
                                </p>
                            </div>
                        </template>

                        <!-- If List Available -->
                        <template x-if="petaniList.length > 0">
                            <div class="overflow-x-auto rounded-xl border border-paper-200">
                                <table class="w-full text-left text-xs">
                                    <thead class="border-b border-paper-200 bg-paper-50 font-mono text-[11px] uppercase tracking-wide text-ink-600">
                                        <tr>
                                            <th class="px-4 py-3 w-10 text-center">No</th>
                                            <th class="px-4 py-3">Nama Petani</th>
                                            <th class="px-4 py-3">No. HP / Kontak</th>
                                            <th class="px-4 py-3">Alamat & RT / RW</th>
                                            <th class="px-4 py-3">Wilayah (Desa, Kec)</th>
                                            <th class="px-4 py-3">Estimasi Produksi</th>
                                            <th class="px-4 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-paper-100">
                                        <template x-for="(p, idx) in petaniList" :key="p.id">
                                            <tr class="hover:bg-paper-50/60 transition">
                                                <td class="px-4 py-3 text-center font-mono text-paper-400" x-text="idx + 1"></td>
                                                <td class="px-4 py-3 font-semibold text-ink-900">
                                                    <a :href="p.show_url" class="text-blue-700 hover:underline inline-flex items-center gap-1" x-text="p.nama"></a>
                                                </td>
                                                <td class="px-4 py-3 font-mono">
                                                    <template x-if="p.nomor_hp !== '-'">
                                                        <a :href="'tel:' + p.nomor_hp" class="text-ink-800 hover:text-emerald-700 hover:underline" x-text="p.nomor_hp"></a>
                                                    </template>
                                                    <template x-if="p.nomor_hp === '-'">
                                                        <span class="text-paper-400">-</span>
                                                    </template>
                                                </td>
                                                <td class="px-4 py-3">
                                                    <div class="text-ink-800" x-text="p.alamat"></div>
                                                    <div class="mt-0.5 inline-flex items-center px-1.5 py-0.5 rounded bg-paper-100 text-[10px] font-mono text-paper-700 border border-paper-200" x-text="p.rt_rw"></div>
                                                </td>
                                                <td class="px-4 py-3 text-paper-700">
                                                    <div class="font-medium" x-text="p.desa"></div>
                                                    <div class="text-[11px] text-paper-500" x-text="'Kec. ' + p.kecamatan + (p.kabupaten !== '-' ? ', ' + p.kabupaten : '')"></div>
                                                </td>
                                                <td class="px-4 py-3">
                                                    <div class="font-mono font-medium text-ink-900" x-text="p.estimasi_panen"></div>
                                                    <div class="text-[11px] text-emerald-800 font-mono font-medium" x-text="p.harga_satuan"></div>
                                                    <div class="text-[11px] text-emerald-700 font-mono font-bold" x-text="'Total: ' + p.total_nilai"></div>
                                                    <div class="text-[10px] text-paper-500" x-text="'Siklus: ' + p.periode"></div>
                                                </td>
                                                <td class="px-4 py-3 text-right">
                                                    <a :href="p.show_url" class="inline-flex items-center text-xs font-medium text-emerald-700 hover:text-emerald-800 hover:underline">
                                                        Detail Petani &rarr;
                                                    </a>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </template>
                    </div>

                    <!-- Modal Footer -->
                    <div class="px-6 py-3 border-t border-paper-200 bg-paper-50 flex items-center justify-between shrink-0">
                        <a :href="selectedDetailUrl" class="text-xs text-blue-700 hover:underline font-semibold inline-flex items-center gap-1">
                            Lihat Detail Komoditas &rarr;
                        </a>
                        <button type="button"
                                @click="modalOpen = false"
                                class="rounded-lg border border-paper-300 bg-white px-4 py-1.5 text-xs font-medium text-ink-800 hover:bg-paper-100 transition focus:outline-none">
                            Tutup
                        </button>
                    </div>

                </div>
            </div>
        </div>
    </div>

</x-layouts.app>
