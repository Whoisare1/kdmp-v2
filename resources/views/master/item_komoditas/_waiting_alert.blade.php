@if(($waitingItems ?? collect())->isNotEmpty())
    @php
        $hasWaitingValidationError = $errors->any() && old('waiting_item_id');
    @endphp
    <div id="waiting-item-alert"
         x-data="{ openWaiting: true }"
         class="mb-6 rounded-xl border border-amber-300 bg-amber-50/80 shadow-xs overflow-hidden">

        <div class="px-4 sm:px-5 py-3.5 bg-amber-100/70 border-b border-amber-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
            <div class="flex items-start gap-2.5">
                <svg class="w-5 h-5 text-amber-700 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86l-7.18 12.43A1.5 1.5 0 004.4 18.5h15.2a1.5 1.5 0 001.29-2.21L13.71 3.86a1.5 1.5 0 00-2.42 0z" />
                </svg>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-sm font-semibold text-amber-950">
                            Ada {{ $waitingItems->count() }} item yang masuk kategori master &ldquo;Lainnya&rdquo;, silakan kelompokkan
                        </h3>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-200 text-amber-900">
                            {{ $waitingItems->count() }} Waiting Item
                        </span>
                    </div>
                    <p class="text-xs text-amber-900 mt-0.5">
                        Pilih master tujuan yang sesuai atau buatkan master baru agar item ini tampil sebagai komoditas resmi.
                    </p>
                </div>
            </div>

            <button type="button"
                    @click="openWaiting = !openWaiting"
                    class="px-3 py-1.5 rounded-lg border border-amber-300 bg-white hover:bg-amber-50 text-amber-900 text-xs font-medium transition cursor-pointer shrink-0">
                <span x-text="openWaiting ? 'Sembunyikan' : 'Tampilkan Daftar'">Sembunyikan</span>
            </button>
        </div>

        <div x-show="openWaiting" class="p-4 sm:p-5 space-y-3.5">
            @foreach($waitingItems as $wItem)
                @php
                    $isOldTarget = (string) old('waiting_item_id') === (string) $wItem->id;
                    $initialMode = $isOldTarget ? old('mode', 'existing') : 'existing';
                    $kategoriAwalId = $wItem->masterKomoditas?->id_kategori;
                    $kategoriAwalNama = $wItem->masterKomoditas?->kategori?->nama ?? 'Belum diketahui';
                    $selectedMasterId = $isOldTarget ? old('id_master_komoditas', '') : '';
                    $selectedNewKategoriId = $isOldTarget ? old('new_master_kategori_id', $kategoriAwalId) : $kategoriAwalId;
                    $sameCategoryMasters = $masterList->where('id_kategori', $kategoriAwalId);
                    $otherCategoryMasters = $masterList->where('id_kategori', '!=', $kategoriAwalId);
                    $currentSatuan = $isOldTarget ? old('satuan_standar', $wItem->satuan_standar ?: 'kg') : ($wItem->satuan_standar ?: 'kg');
                @endphp

                <div x-data="{ mode: '{{ $initialMode === 'new_master' ? 'new_master' : 'existing' }}' }"
                     class="rounded-xl border {{ $isOldTarget && $hasWaitingValidationError ? 'border-red-300 ring-1 ring-red-200' : 'border-amber-200' }} bg-white p-4 space-y-3.5 shadow-2xs">

                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-paper-100 pb-2.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-semibold text-ink-900">{{ $wItem->nama }}</span>
                            <span class="px-2 py-0.5 rounded bg-paper-100 text-ink-700 text-[11px] font-medium">
                                Kategori awal: {{ $kategoriAwalNama }}
                            </span>
                            @foreach($wItem->petani as $p)
                                <span class="px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px]">
                                    {{ $p->nama_lengkap }} ({{ $p->wilayah?->nama ?? $p->desa ?? '-' }})
                                    @if((float) ($p->pivot?->estimasi_volume_panen ?? 0) > 0)
                                        &bull; {{ rtrim(rtrim(number_format((float) $p->pivot->estimasi_volume_panen, 2, ',', '.'), '0'), ',') }} {{ $p->pivot->satuan ?: $wItem->satuan_standar }}
                                    @endif
                                </span>
                            @endforeach
                        </div>
                        <span class="text-[11px] font-mono text-paper-500 shrink-0">{{ $wItem->created_at?->diffForHumans() ?? '-' }}</span>
                    </div>

                    @if($isOldTarget && $errors->any())
                        <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-800 space-y-0.5">
                            @foreach($errors->all() as $err)
                                <div>&bull; {{ $err }}</div>
                            @endforeach
                        </div>
                    @endif

                    <form id="waiting-assign-form-{{ $wItem->id }}" method="POST" action="{{ route('master.item-komoditas.waiting.assign', $wItem) }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="waiting_item_id" value="{{ $wItem->id }}">
                        <input type="hidden" name="mode" :value="mode">

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-medium text-paper-700 mb-1">
                                    Nama Item (1 item tanpa &ldquo;/&rdquo;) <span class="text-red-500">*</span>
                                </label>
                                <input type="text"
                                       name="nama"
                                       required
                                       value="{{ $isOldTarget ? old('nama', $wItem->nama) : $wItem->nama }}"
                                       class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs sm:text-sm text-ink-900 focus:border-ink-800 focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-paper-700 mb-1">Satuan Standar</label>
                                <select name="satuan_standar"
                                        class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs sm:text-sm text-ink-900 focus:border-ink-800 focus:outline-none">
                                    <option value="kg" @selected($currentSatuan === 'kg')>kg (Kilogram)</option>
                                    <option value="pcs" @selected($currentSatuan === 'pcs')>pcs (Pcs &mdash; Ekraf)</option>
                                </select>
                            </div>
                        </div>

                        <div class="rounded-lg border border-paper-200 bg-paper-50/50 p-3 space-y-2.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button"
                                        @click="mode = 'existing'"
                                        :class="mode === 'existing' ? 'bg-ink-900 text-white border-ink-900' : 'bg-white text-ink-700 border-paper-300 hover:bg-paper-50'"
                                        class="px-3 py-1 rounded-lg border text-xs font-medium transition cursor-pointer">
                                    Pilih Master yang Ada
                                </button>
                                <button type="button"
                                        @click="mode = 'new_master'"
                                        :class="mode === 'new_master' ? 'bg-emerald-700 text-white border-emerald-700' : 'bg-white text-ink-700 border-paper-300 hover:bg-paper-50'"
                                        class="px-3 py-1 rounded-lg border text-xs font-medium transition cursor-pointer">
                                    + Buat Master Baru
                                </button>
                            </div>

                            <div x-show="mode === 'existing'">
                                <select name="id_master_komoditas"
                                        :disabled="mode !== 'existing'"
                                        class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs sm:text-sm text-ink-900 focus:border-ink-800 focus:outline-none">
                                    <option value="">-- Pilih Kelompok Master Tujuan --</option>
                                    @if($sameCategoryMasters->isNotEmpty())
                                        <optgroup label="Kategori Awal ({{ $kategoriAwalNama }})">
                                            @foreach($sameCategoryMasters as $m)
                                                <option value="{{ $m->id }}" @selected((string) $selectedMasterId === (string) $m->id)>
                                                    {{ $m->nama }} ({{ $m->kategori?->nama ?? '-' }})
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                    @if($otherCategoryMasters->isNotEmpty())
                                        <optgroup label="Kategori Lainnya">
                                            @foreach($otherCategoryMasters as $m)
                                                <option value="{{ $m->id }}" @selected((string) $selectedMasterId === (string) $m->id)>
                                                    {{ $m->nama }} ({{ $m->kategori?->nama ?? '-' }})
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                </select>
                            </div>

                            <div x-show="mode === 'new_master'" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <select name="new_master_kategori_id"
                                        :disabled="mode !== 'new_master'"
                                        class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs sm:text-sm text-ink-900 focus:border-ink-800 focus:outline-none">
                                    <option value="">-- Pilih Kategori --</option>
                                    @foreach($kategoriList as $kat)
                                        <option value="{{ $kat->id }}" @selected((string) $selectedNewKategoriId === (string) $kat->id)>
                                            {{ $kat->nama }}
                                        </option>
                                    @endforeach
                                </select>
                                <input type="text"
                                       name="new_master_nama"
                                       :disabled="mode !== 'new_master'"
                                       value="{{ $isOldTarget ? old('new_master_nama', '') : '' }}"
                                       placeholder="Nama Master Baru (mis. Olahan Singkong)"
                                       class="w-full h-9 rounded-lg border border-paper-300 bg-white px-3 text-xs sm:text-sm text-ink-900 focus:border-ink-800 focus:outline-none">
                            </div>
                        </div>
                    </form>

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2 pt-0.5">
                        <form method="POST"
                              action="{{ route('master.item-komoditas.waiting.destroy', $wItem) }}"
                              data-confirm="Hapus item antrean '{{ $wItem->nama }}'? Data produksi terkait item ini akan dilepas."
                              data-confirm-title="Hapus Item Antrean">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-xs font-medium text-red-600 hover:text-red-700 hover:underline cursor-pointer">
                                Hapus Item Antrean
                            </button>
                        </form>

                        <button type="submit"
                                form="waiting-assign-form-{{ $wItem->id }}"
                                class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-medium text-xs shadow-xs transition cursor-pointer">
                            Kelompokkan &amp; Simpan ke Master
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
