<x-layouts.app :title="$title" eyebrow="Konsinyasi">
    @php
        $setoran = $item ?? null;
        $isEdit = $setoran !== null;
        $selectedPenerima = (string) old('id_entitas_penerima_dana', $selectedPenerimaId ?? ($setoran?->id_entitas_penerima_dana ?? ''));
        $selectedKasPenerima = (string) old('id_kas_bank_penerima', $setoran?->id_kas_bank_penerima ?? '');
    @endphp

    <div class="mb-4">
        <a href="{{ $isEdit ? route('konsinyasi.setoran.show', $setoran->id_setoran) : route('konsinyasi.setoran.index') }}" class="text-sm font-medium text-ink-700 hover:text-merah-600">
            &larr; {{ $isEdit ? 'Kembali ke Detail Setoran' : 'Kembali ke Setoran Konsinyasi' }}
        </a>
    </div>

    <div class="mx-auto max-w-4xl space-y-5">
        @if ($ringkasanMitra->isNotEmpty())
            <div class="overflow-hidden rounded-sm border border-paper-300 bg-paper-50">
                <div class="border-b border-paper-300 px-5 py-3">
                    <h2 class="font-display text-sm font-semibold text-ink-900">Referensi Hak Penjualan Titipan Per Desa Pemilik</h2>
                    <p class="mt-0.5 text-xs text-ink-600">Dihitung dari barang titipan yang sudah terjual di entitas ini dibandingkan setoran yang sudah tercatat.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-paper-200 bg-paper-200/50 font-mono uppercase text-ink-600/80">
                                <th class="px-4 py-2">Desa Pemilik</th>
                                <th class="px-4 py-2 text-right">Nilai Terjual</th>
                                <th class="px-4 py-2 text-right">Setoran Tercatat</th>
                                <th class="px-4 py-2 text-right">Selisih Belum Disetor</th>
                                <th class="px-4 py-2 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($ringkasanMitra as $mitra)
                                <tr class="border-b border-paper-200 last:border-0">
                                    <td class="px-4 py-2 font-medium text-ink-900">{{ $mitra['nama_entitas'] }}</td>
                                    <td class="px-4 py-2 text-right">Rp {{ number_format($mitra['nilai_terjual'], 2, ',', '.') }}</td>
                                    <td class="px-4 py-2 text-right">Rp {{ number_format($mitra['total_setoran'], 2, ',', '.') }}</td>
                                    <td class="px-4 py-2 text-right font-semibold {{ $mitra['sisa_belum_disetor'] > 0 ? 'text-merah-600' : 'text-sawah-600' }}">
                                        Rp {{ number_format($mitra['sisa_belum_disetor'], 2, ',', '.') }}
                                    </td>
                                    <td class="px-4 py-2 text-right">
                                        @if ($mitra['sisa_belum_disetor'] > 0)
                                            <button type="button"
                                                data-prefill-penerima="{{ $mitra['id_entitas'] }}"
                                                data-prefill-nilai="{{ number_format($mitra['sisa_belum_disetor'], 2, '.', '') }}"
                                                class="prefill-mitra font-medium text-merah-600 hover:underline">
                                                Gunakan Sisa
                                            </button>
                                        @else
                                            <span class="text-ink-500">Cocok</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="rounded-sm border border-paper-300 bg-paper-50 p-6">
            <div class="mb-5">
                <h1 class="text-xl font-semibold text-ink-900">{{ $isEdit ? 'Ubah Draft Setoran Konsinyasi' : 'Catat Setoran Hasil Konsinyasi' }}</h1>
                <p class="mt-1 text-sm text-ink-600">
                    Mencatat penyetoran dana hasil penjualan barang titipan dari <strong>{{ $entitasPenyetor->nama_entitas }}</strong> ke desa pemilik.
                </p>
            </div>

            <div class="mb-5 rounded-sm border border-padi-500/40 bg-padi-50 px-4 py-3 text-sm text-padi-700">
                Setoran yang disimpan dari modul Konsinyasi berstatus <strong>Belum diposting</strong>. Posting jurnal akuntansi (KST/KTR) tetap dilakukan melalui modul Keuangan.
            </div>

            <form method="POST" action="{{ $isEdit ? route('konsinyasi.setoran.update', $setoran->id_setoran) : route('konsinyasi.setoran.store') }}" class="space-y-5">
                @csrf
                @if ($isEdit)
                    @method('PUT')
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="kode_setoran" class="mb-1 block text-sm font-medium text-ink-700">Kode Setoran</label>
                        <input id="kode_setoran" type="text" name="kode_setoran" maxlength="30" value="{{ old('kode_setoran', $setoran?->kode_setoran ?? 'SET-'.now()->format('ymdHis')) }}" required class="w-full rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm focus:border-merah-400 focus:outline-none">
                        @error('kode_setoran')<p class="mt-1 text-sm text-merah-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="tanggal" class="mb-1 block text-sm font-medium text-ink-700">Tanggal Setoran</label>
                        <input id="tanggal" type="date" name="tanggal" value="{{ old('tanggal', $setoran?->tanggal?->format('Y-m-d') ?? now()->format('Y-m-d')) }}" required class="w-full rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm focus:border-merah-400 focus:outline-none">
                        @error('tanggal')<p class="mt-1 text-sm text-merah-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-ink-700">Desa Penyetor</label>
                        <input type="text" value="{{ $entitasPenyetor->nama_entitas }}" disabled class="w-full rounded-sm border border-paper-300 bg-paper-200/50 px-3 py-2 text-sm text-ink-700">
                    </div>
                    <div>
                        <label for="id_entitas_penerima_dana" class="mb-1 block text-sm font-medium text-ink-700">Desa Penerima Dana (Pemilik Barang)</label>
                        <select id="id_entitas_penerima_dana" name="id_entitas_penerima_dana" required class="w-full rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm focus:border-merah-400 focus:outline-none">
                            <option value="">Pilih desa penerima dana</option>
                            @foreach ($entitasPenerima as $entity)
                                <option value="{{ $entity->id_entitas }}" @selected($selectedPenerima === (string) $entity->id_entitas)>
                                    {{ $entity->nama_entitas }}
                                </option>
                            @endforeach
                        </select>
                        @error('id_entitas_penerima_dana')<p class="mt-1 text-sm text-merah-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="id_kas_bank_penyetor" class="mb-1 block text-sm font-medium text-ink-700">Kas / Bank Penyetor</label>
                        <select id="id_kas_bank_penyetor" name="id_kas_bank_penyetor" required class="w-full rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm focus:border-merah-400 focus:outline-none">
                            <option value="">Pilih akun kas/bank penyetor</option>
                            @foreach ($kasBankPenyetor as $kas)
                                <option value="{{ $kas->id_kas_bank }}" @selected((string) old('id_kas_bank_penyetor', $setoran?->id_kas_bank_penyetor ?? '') === (string) $kas->id_kas_bank)>
                                    {{ $kas->nama }} ({{ strtoupper($kas->jenis) }}@if ($kas->no_rekening) — {{ $kas->no_rekening }}@endif)
                                </option>
                            @endforeach
                        </select>
                        @error('id_kas_bank_penyetor')<p class="mt-1 text-sm text-merah-600">{{ $message }}</p>@enderror
                        @if ($kasBankPenyetor->isEmpty())
                            <p class="mt-1 text-xs text-merah-600">Entitas penyetor belum memiliki akun kas/bank aktif.</p>
                        @endif
                    </div>
                    <div>
                        <label for="id_kas_bank_penerima" class="mb-1 block text-sm font-medium text-ink-700">Kas / Bank Penerima Dana</label>
                        <select id="id_kas_bank_penerima" name="id_kas_bank_penerima" required class="w-full rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm focus:border-merah-400 focus:outline-none">
                            <option value="">Pilih desa penerima terlebih dahulu</option>
                        </select>
                        @error('id_kas_bank_penerima')<p class="mt-1 text-sm text-merah-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="total_nilai" class="mb-1 block text-sm font-medium text-ink-700">Total Nilai Setoran (Rp)</label>
                    <input id="total_nilai" type="number" name="total_nilai" value="{{ old('total_nilai', $setoran ? number_format((float) $setoran->total_nilai, 2, '.', '') : '') }}" min="0.01" step="0.01" required class="w-full rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm focus:border-merah-400 focus:outline-none">
                    @error('total_nilai')<p class="mt-1 text-sm text-merah-600">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="catatan" class="mb-1 block text-sm font-medium text-ink-700">Catatan (opsional)</label>
                    <textarea id="catatan" name="catatan" rows="3" class="w-full rounded-sm border border-paper-300 bg-paper-50 px-3 py-2 text-sm focus:border-merah-400 focus:outline-none">{{ old('catatan', $setoran?->catatan ?? '') }}</textarea>
                    @error('catatan')<p class="mt-1 text-sm text-merah-600">{{ $message }}</p>@enderror
                </div>

                <div class="flex justify-end gap-3">
                    <a href="{{ $isEdit ? route('konsinyasi.setoran.show', $setoran->id_setoran) : route('konsinyasi.setoran.index') }}" class="rounded-sm border border-paper-300 px-4 py-2 text-sm text-ink-700 hover:border-merah-400">Batal</a>
                    <button type="submit" @disabled($kasBankPenyetor->isEmpty() || $entitasPenerima->isEmpty()) class="rounded-sm bg-merah-500 px-4 py-2 text-sm font-medium text-paper-50 hover:bg-merah-600 disabled:cursor-not-allowed disabled:opacity-50">
                        {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Setoran' }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function () {
            const kasBankPenerimaData = @json($kasBankPenerimaData);
            const penerimaSelect = document.getElementById('id_entitas_penerima_dana');
            const kasPenerimaSelect = document.getElementById('id_kas_bank_penerima');
            const totalNilaiInput = document.getElementById('total_nilai');
            let initialKasPenerima = @json($selectedKasPenerima);

            function renderKasPenerima() {
                const entitasId = penerimaSelect.value;
                const currentSelection = initialKasPenerima || kasPenerimaSelect.value;
                initialKasPenerima = '';

                kasPenerimaSelect.innerHTML = '';

                if (!entitasId) {
                    const opt = document.createElement('option');
                    opt.value = '';
                    opt.textContent = 'Pilih desa penerima terlebih dahulu';
                    kasPenerimaSelect.appendChild(opt);
                    kasPenerimaSelect.disabled = true;
                    return;
                }

                const matching = kasBankPenerimaData.filter(item => String(item.entitas) === String(entitasId));
                if (matching.length === 0) {
                    const opt = document.createElement('option');
                    opt.value = '';
                    opt.textContent = 'Desa penerima belum memiliki kas/bank aktif';
                    kasPenerimaSelect.appendChild(opt);
                    kasPenerimaSelect.disabled = true;
                    return;
                }

                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = 'Pilih akun kas/bank penerima';
                kasPenerimaSelect.appendChild(placeholder);

                matching.forEach(item => {
                    const opt = document.createElement('option');
                    opt.value = String(item.id);
                    const rek = item.no_rekening ? ` — ${item.no_rekening}` : '';
                    opt.textContent = `${item.nama} (${String(item.jenis).toUpperCase()}${rek})`;
                    if (String(item.id) === String(currentSelection)) {
                        opt.selected = true;
                    }
                    kasPenerimaSelect.appendChild(opt);
                });

                kasPenerimaSelect.disabled = false;
            }

            penerimaSelect.addEventListener('change', renderKasPenerima);

            document.querySelectorAll('.prefill-mitra').forEach(btn => {
                btn.addEventListener('click', () => {
                    penerimaSelect.value = btn.dataset.prefillPenerima;
                    renderKasPenerima();
                    if (totalNilaiInput && btn.dataset.prefillNilai) {
                        totalNilaiInput.value = btn.dataset.prefillNilai;
                    }
                });
            });

            renderKasPenerima();
        })();
    </script>
</x-layouts.app>
