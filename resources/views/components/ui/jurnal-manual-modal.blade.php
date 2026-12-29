@php
    $jmEntitasId = app()->bound('entitas_aktif') ? app('entitas_aktif') : null;
    $jmAkunList = collect();
    $jmDefaultKasKode = '';

    try {
        if ($jmEntitasId) {
            \App\Services\TenantAkuntansiService::switchToTenant((int) $jmEntitasId);
        }
        $jmBankMap = \App\Models\Akuntansi\Coa::bankMapForEntitas($jmEntitasId ? (int) $jmEntitasId : null);

        $jmDefaultKas = \App\Models\Master\KasBank::when($jmEntitasId, fn ($q) => $q->where('id_entitas', $jmEntitasId))
            ->where('is_active', 1)
            ->orderByDesc('is_default')
            ->orderBy('id_kas_bank')
            ->first(['kode_akun']);
        $jmDefaultKasKode = (string) ($jmDefaultKas?->kode_akun ?? '1111');

        $jmAkunList = \App\Models\Akuntansi\Coa::where('is_transaction', 'T')
            ->where('is_active', true)
            ->where('kode_anak', '<>', '0')
            ->orderBy('urutan_laporan')
            ->orderBy('kode_anak')
            ->get(['kode_anak', 'nama_rekening', 'kelompok', 'posisi_normal'])
            ->map(function ($a) use ($jmBankMap) {
                return [
                    'kode_anak'     => (string) $a->kode_anak,
                    'nama_rekening' => isset($jmBankMap[$a->kode_anak]) ? (string) $jmBankMap[$a->kode_anak]->nama : (string) $a->nama_rekening,
                    'kelompok'      => (string) $a->kelompok,
                    'posisi_normal' => (string) $a->posisi_normal,
                ];
            })
            ->values();
    } catch (\Throwable $e) {
        // Biarkan kosong jika DB akuntansi belum terinisialisasi
    }
@endphp

<div
    x-data="transaksiAkuntansiModal({
        storeUrl: @js(Route::has('akuntansi.jurnal.store') ? route('akuntansi.jurnal.store') : ''),
        csrf: @js(csrf_token()),
        hasEntitas: @js((bool) $jmEntitasId),
        defaultKasKode: @js($jmDefaultKasKode),
        initialAkun: @js($jmAkunList),
        today: @js(date('Y-m-d')),
    })"
    @open-transaksi-modal.window="openModal($event.detail?.jenis || 'masuk')"
    @open-jurnal-manual.window="openModal('jurnal_manual')"
    @keydown.escape.window="if (isOpen && !isMinimized) { closeModal() }"
    class="print:hidden"
>
    {{-- =====================================================================
         DOCKED MINIMIZED BAR (Pojok kanan bawah saat di-Minimize "−")
    ===================================================================== --}}
    <div
        x-show="isOpen && isMinimized"
        x-transition
        x-cloak
        class="fixed bottom-5 right-5 z-50 flex items-center gap-3 rounded-xl border-2 border-padi-500 bg-ink-900 px-4 py-3 text-paper-50 shadow-2xl"
    >
        <div class="flex items-center gap-2.5">
            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-merah-500 font-mono text-sm font-bold text-white">T</span>
            <div class="leading-tight">
                <p class="text-sm font-bold text-white" x-text="'Catat Transaksi · ' + jenisLabel"></p>
                <p class="font-mono text-xs text-paper-200">
                    <span x-text="rows.length + ' baris'"></span> ·
                    <span :class="isBalanced ? 'text-sawah-100 font-semibold' : 'text-padi-300'" x-text="isBalanced ? 'Balance (' + formatRp(totalDebet) + ')' : ('Selisih ' + formatRp(Math.abs(selisih)))"></span>
                </p>
            </div>
        </div>
        <div class="ml-2 flex items-center gap-1.5">
            <button
                type="button"
                @click="isMinimized = false"
                class="rounded-lg bg-padi-500 px-3 py-1.5 text-xs font-bold text-ink-950 transition hover:bg-padi-600"
                title="Buka kembali jendela"
            >
                Buka
            </button>
            <button
                type="button"
                @click="closeModal()"
                class="flex h-7 w-7 items-center justify-center rounded-lg border border-ink-600 bg-ink-800 text-paper-200 transition hover:bg-merah-500 hover:text-white"
                title="Tutup"
            >
                ✕
            </button>
        </div>
    </div>

    {{-- =====================================================================
         UNIFIED WINDOWED MODAL (Normal / Maximized) — Semua Jenis Transaksi & Jurnal
    ===================================================================== --}}
    <div
        x-show="isOpen && !isMinimized"
        x-transition.opacity
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-ink-950/60 p-3 backdrop-blur-[2px] sm:p-5"
    >
        <div
            @click.stop
            :class="isMaximized
                ? 'h-[95vh] w-[98vw] max-w-none rounded-xl'
                : 'max-h-[92vh] w-full max-w-5xl rounded-xl'"
            class="flex flex-col overflow-hidden border border-paper-300 bg-white shadow-2xl transition-all duration-200"
        >
            {{-- ===== WINDOW TITLE BAR (Minimize − | Maximize ⛶ | Close ×) ===== --}}
            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-ink-800 bg-ink-900 px-5 py-3.5 text-paper-50">
                <div class="flex flex-wrap items-center gap-3 min-w-0">
                    <h2 class="font-display text-lg font-semibold tracking-tight text-white sm:text-xl">
                        Catat Transaksi &amp; Jurnal
                    </h2>
                    <span
                        x-show="totalDebet > 0 || totalKredit > 0"
                        x-cloak
                        :class="isBalanced ? 'border-sawah-500/50 bg-sawah-600 text-white' : 'border-padi-500/60 bg-padi-500 text-ink-950'"
                        class="inline-flex items-center rounded-full border px-3 py-0.5 font-mono text-xs font-semibold"
                        x-text="isBalanced ? '✓ Balance' : 'Selisih: ' + formatRp(Math.abs(selisih))"
                    ></span>
                </div>

                {{-- Desktop Window Controls --}}
                <div class="flex items-center gap-1.5 shrink-0">
                    <button
                        type="button"
                        @click="isMinimized = true"
                        class="flex h-8 w-8 items-center justify-center rounded-lg border border-ink-700 bg-ink-800 text-paper-100 transition hover:bg-ink-700 hover:text-white"
                        title="Perkecil (Minimize)"
                        aria-label="Minimize"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14" />
                        </svg>
                    </button>
                    <button
                        type="button"
                        @click="isMaximized = !isMaximized"
                        class="flex h-8 w-8 items-center justify-center rounded-lg border border-ink-700 bg-ink-800 text-paper-100 transition hover:bg-ink-700 hover:text-white"
                        :title="isMaximized ? 'Ukuran Normal' : 'Perbesar Penuh (Maximize)'"
                        aria-label="Maximize"
                    >
                        <svg x-show="!isMaximized" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 8V4h4M20 8V4h-4M4 16v4h4M20 16v4h-4" />
                        </svg>
                        <svg x-show="isMaximized" x-cloak class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 9H4V4m11 5h5V4M9 15H4v5m11-5h5v5" />
                        </svg>
                    </button>
                    <button
                        type="button"
                        @click="closeModal()"
                        class="flex h-8 w-8 items-center justify-center rounded-lg border border-ink-700 bg-ink-800 text-paper-100 transition hover:border-merah-500 hover:bg-merah-500 hover:text-white"
                        title="Tutup"
                        aria-label="Close"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            {{-- ===== MODAL BODY (Scrollable) ===== --}}
            <div class="custom-scrollbar flex-1 overflow-y-auto bg-paper-50 p-5 sm:p-6">

                <template x-if="!hasEntitas">
                    <div class="mb-4 rounded-xl border border-padi-500/60 border-l-4 border-l-padi-500 bg-padi-100/80 px-4 py-3 text-sm text-ink-900">
                        ⚠️ <strong>Entitas belum dipilih.</strong> Harap pilih entitas koperasi pada menu atas sebelum menyimpan transaksi.
                    </div>
                </template>

                <div x-show="errorMsg" x-cloak class="mb-4 rounded-xl border border-merah-400 border-l-4 border-l-merah-500 bg-merah-50 px-4 py-3 text-sm font-medium text-merah-700" x-text="errorMsg"></div>
                <div x-show="successMsg" x-cloak class="mb-4 rounded-xl border border-sawah-500/40 border-l-4 border-l-sawah-500 bg-sawah-100 px-4 py-3 text-sm font-medium text-sawah-600" x-text="successMsg"></div>

                {{-- ===== BAGIAN 1: HEADER TRANSAKSI ===== --}}
                <div class="mb-5 rounded-xl border border-paper-300 bg-white p-4 shadow-2xs sm:p-5 space-y-4">

                    {{-- Jenis Transaksi --}}
                    <div>
                        <label class="mb-2 block text-xs font-bold uppercase tracking-wider text-ink-800">
                            Jenis Transaksi <span class="text-merah-500">*</span>
                        </label>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <button
                                type="button"
                                @click="setJenis('masuk')"
                                :class="jenis === 'masuk'
                                    ? 'border-sawah-500 bg-sawah-100 text-sawah-600 ring-1 ring-sawah-500/40 font-bold'
                                    : 'border-paper-300 bg-paper-50 text-ink-700 hover:bg-paper-100 font-medium'"
                                class="flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm transition"
                            >
                                <span class="h-2.5 w-2.5 rounded-full bg-sawah-500"></span>
                                <span>Kas Masuk</span>
                            </button>
                            <button
                                type="button"
                                @click="setJenis('keluar')"
                                :class="jenis === 'keluar'
                                    ? 'border-merah-500 bg-merah-50 text-merah-600 ring-1 ring-merah-500/40 font-bold'
                                    : 'border-paper-300 bg-paper-50 text-ink-700 hover:bg-paper-100 font-medium'"
                                class="flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm transition"
                            >
                                <span class="h-2.5 w-2.5 rounded-full bg-merah-500"></span>
                                <span>Kas Keluar</span>
                            </button>
                            <button
                                type="button"
                                @click="setJenis('mutasi_antar_kas')"
                                :class="jenis === 'mutasi_antar_kas'
                                    ? 'border-padi-500 bg-padi-100 text-padi-600 ring-1 ring-padi-500/40 font-bold'
                                    : 'border-paper-300 bg-paper-50 text-ink-700 hover:bg-paper-100 font-medium'"
                                class="flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm transition"
                            >
                                <span class="h-2.5 w-2.5 rounded-full bg-padi-500"></span>
                                <span>Mutasi Kas</span>
                            </button>
                            <button
                                type="button"
                                @click="setJenis('jurnal_manual')"
                                :class="jenis === 'jurnal_manual'
                                    ? 'border-ink-900 bg-ink-900 text-paper-50 ring-1 ring-ink-900 font-bold'
                                    : 'border-paper-300 bg-paper-50 text-ink-700 hover:bg-paper-100 font-medium'"
                                class="flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm transition"
                            >
                                <span class="h-2.5 w-2.5 rounded-full bg-padi-400"></span>
                                <span>Jurnal Manual</span>
                            </button>
                        </div>
                    </div>

                    {{-- Tanggal & No. Nota / Referensi --}}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-ink-800">
                                Tanggal Transaksi <span class="text-merah-500">*</span>
                            </label>
                            <input
                                type="date"
                                x-model="form.tanggal_jurnal"
                                required
                                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2.5 font-mono text-sm tabular-nums text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                            >
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-ink-800">
                                No. Nota / Referensi <span class="font-normal normal-case text-ink-600">(opsional — otomatis jika kosong)</span>
                            </label>
                            <input
                                type="text"
                                x-model="form.nomor_nota"
                                maxlength="60"
                                placeholder="Contoh: KSM-2026-001 / No. Kwitansi"
                                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2.5 font-mono text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                            >
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-ink-800">
                                Keterangan / Memo Utama <span class="text-merah-500">*</span>
                            </label>
                            <input
                                type="text"
                                x-model="form.keterangan"
                                maxlength="255"
                                placeholder="Contoh: Pembayaran listrik & air, setoran modal, atau penyesuaian persediaan..."
                                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2.5 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                            >
                        </div>

                        <div class="sm:col-span-2">
                            <label class="inline-flex cursor-pointer items-center gap-2.5 text-sm font-medium text-ink-800">
                                <input
                                    type="checkbox"
                                    x-model="form.is_penyesuaian"
                                    class="h-4 w-4 rounded border-paper-300 text-merah-500 focus:ring-merah-500"
                                >
                                <span>Tandai sebagai <strong>Jurnal Penyesuaian</strong> (Adjusting Entry)</span>
                            </label>
                        </div>
                    </div>
                </div>

                {{-- ===== BAGIAN 2: BARIS DEBET & KREDIT (Berlaku untuk SEMUA Jenis Transaksi!) ===== --}}
                <div class="rounded-xl border border-paper-300 bg-white p-4 shadow-2xs sm:p-5">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div class="border-l-4 border-merah-500 pl-3">
                            <h3 class="text-base font-bold text-ink-900">Baris Jurnal (Debet &amp; Kredit)</h3>
                            <p class="text-xs text-ink-600" x-text="jenisHint"></p>
                        </div>
                        <button
                            type="button"
                            x-show="Math.abs(selisih) >= 0.01 && (totalDebet > 0 || totalKredit > 0)"
                            x-cloak
                            @click="isiSelisihOtomatis()"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-padi-500 bg-padi-100 px-3 py-1.5 text-xs font-bold text-ink-900 transition hover:bg-padi-500 hover:text-ink-950"
                        >
                            <span>⚡ Isi Selisih Otomatis (<span class="font-mono" x-text="formatRp(Math.abs(selisih))"></span>)</span>
                        </button>
                    </div>

                    <div class="custom-scrollbar overflow-x-auto">
                        <table class="min-w-full border-collapse text-left text-sm">
                            <thead>
                                <tr class="border-b border-paper-300 bg-paper-100 text-xs font-bold uppercase tracking-wider text-ink-800">
                                    <th class="min-w-[290px] px-2.5 py-2.5">Akun COA <span class="text-merah-500">*</span></th>
                                    <th class="w-44 px-2.5 py-2.5 text-right">Debet (Rp)</th>
                                    <th class="w-44 px-2.5 py-2.5 text-right">Kredit (Rp)</th>
                                    <th class="min-w-[170px] px-2.5 py-2.5">Memo Baris</th>
                                    <th class="w-12 px-2 py-2.5 text-center"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-paper-200">
                                <template x-for="(row, idx) in rows" :key="row.uid">
                                    <tr class="hover:bg-paper-50/80">
                                        {{-- Akun COA (Tanpa tombol + tambah COA) --}}
                                        <td class="px-2 py-2">
                                            <select
                                                x-model="row.kode_anak"
                                                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                                            >
                                                <option value="">— Pilih Akun COA —</option>
                                                <template x-for="group in groupedAkun" :key="group.kelompok">
                                                    <optgroup :label="group.kelompok">
                                                        <template x-for="akun in group.items" :key="akun.kode_anak">
                                                            <option :value="akun.kode_anak" :selected="row.kode_anak === akun.kode_anak" x-text="akun.kode_anak + ' — ' + akun.nama_rekening"></option>
                                                        </template>
                                                    </optgroup>
                                                </template>
                                            </select>
                                            <div
                                                x-show="isBarisAsetSusut(row)"
                                                x-cloak
                                                class="mt-1.5 flex flex-wrap items-center gap-2 rounded-md border border-sawah-500/35 bg-sawah-100/50 px-2 py-1 text-xs text-ink-800"
                                            >
                                                <span class="font-semibold text-sawah-600">Kartu Aset:</span>
                                                <label class="inline-flex items-center gap-1">
                                                    <span>Umur (bln)</span>
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        step="1"
                                                        x-model="row.umur_bulan"
                                                        placeholder="opsional"
                                                        class="w-20 rounded border border-paper-300 bg-white px-1.5 py-0.5 text-right font-mono text-xs text-ink-900 focus:border-sawah-500 focus:outline-none"
                                                    >
                                                </label>
                                                <label class="inline-flex items-center gap-1">
                                                    <span>Residu</span>
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        step="1"
                                                        x-model="row.nilai_residu"
                                                        placeholder="0"
                                                        class="w-24 rounded border border-paper-300 bg-white px-1.5 py-0.5 text-right font-mono text-xs text-ink-900 focus:border-sawah-500 focus:outline-none"
                                                    >
                                                </label>
                                            </div>
                                        </td>

                                        {{-- Debet --}}
                                        <td class="px-2 py-2">
                                            <input
                                                type="number"
                                                min="0"
                                                step="1"
                                                x-model="row.debet"
                                                @input="onDebetInput(idx)"
                                                placeholder="0"
                                                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-right font-mono text-sm font-semibold tabular-nums text-ink-900 focus:border-sawah-500 focus:bg-white focus:outline-none"
                                            >
                                        </td>

                                        {{-- Kredit --}}
                                        <td class="px-2 py-2">
                                            <input
                                                type="number"
                                                min="0"
                                                step="1"
                                                x-model="row.kredit"
                                                @input="onKreditInput(idx)"
                                                placeholder="0"
                                                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-right font-mono text-sm font-semibold tabular-nums text-ink-900 focus:border-padi-500 focus:bg-white focus:outline-none"
                                            >
                                        </td>

                                        {{-- Memo Baris --}}
                                        <td class="px-2 py-2">
                                            <input
                                                type="text"
                                                maxlength="200"
                                                x-model="row.memo"
                                                placeholder="Catatan opsional..."
                                                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
                                            >
                                        </td>

                                        {{-- Remove Row --}}
                                        <td class="px-2 py-2 text-center">
                                            <button
                                                type="button"
                                                @click="removeRow(idx)"
                                                class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-merah-500 text-sm font-bold text-white transition hover:bg-merah-600 disabled:opacity-40"
                                                :disabled="rows.length <= 2"
                                                title="Hapus baris"
                                            >
                                                ✕
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    {{-- Tambah Baris Debet / Kredit --}}
                    <div class="mt-3.5 flex flex-wrap items-center gap-2.5">
                        <button
                            type="button"
                            @click="addRow()"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-dashed border-sawah-500 bg-sawah-100/50 px-3.5 py-2 text-sm font-semibold text-sawah-600 transition hover:bg-sawah-100"
                        >
                            <span>+ Tambah Baris Debet</span>
                        </button>
                        <button
                            type="button"
                            @click="addRow()"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-dashed border-padi-500 bg-padi-100/50 px-3.5 py-2 text-sm font-semibold text-padi-600 transition hover:bg-padi-100"
                        >
                            <span>+ Tambah Baris Kredit</span>
                        </button>
                    </div>

                    {{-- Live Balance Strip --}}
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-paper-300 bg-paper-50 px-4 py-3.5">
                        <div class="flex flex-wrap items-center gap-5 text-sm">
                            <div>
                                <span class="text-xs font-bold uppercase tracking-wider text-ink-600">Total Debet</span>
                                <p class="font-mono text-base font-bold tabular-nums text-sawah-600" x-text="formatRp(totalDebet)"></p>
                            </div>
                            <div class="h-8 w-px bg-paper-300"></div>
                            <div>
                                <span class="text-xs font-bold uppercase tracking-wider text-ink-600">Total Kredit</span>
                                <p class="font-mono text-base font-bold tabular-nums text-padi-600" x-text="formatRp(totalKredit)"></p>
                            </div>
                            <div class="h-8 w-px bg-paper-300"></div>
                            <div>
                                <span class="text-xs font-bold uppercase tracking-wider text-ink-600">Selisih</span>
                                <p class="font-mono text-base font-bold tabular-nums" :class="isBalanced ? 'text-sawah-600' : 'text-merah-600'" x-text="formatRp(Math.abs(selisih))"></p>
                            </div>
                        </div>

                        <div>
                            <span x-show="isBalanced" class="inline-flex items-center gap-1.5 rounded-full border border-sawah-500/40 bg-sawah-100 px-3.5 py-1 text-xs font-bold text-sawah-600">
                                <span class="h-2 w-2 rounded-full bg-sawah-600"></span>
                                ✓ Balance — Siap Disimpan
                            </span>
                            <span x-show="!isBalanced" class="inline-flex items-center gap-1.5 rounded-full border border-merah-400/50 bg-merah-50 px-3.5 py-1 text-xs font-bold text-merah-600">
                                <span class="h-2 w-2 rounded-full bg-merah-600"></span>
                                Isi Debet &amp; Kredit hingga selisih = Rp 0
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ===== MODAL FOOTER ===== --}}
            <div class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-paper-300 bg-paper-100 px-5 py-3.5">
                <p class="text-xs font-medium text-ink-700">
                    Otomatis divalidasi balance &amp; diposting ke Buku Besar serta riwayat transaksi.
                </p>
                <div class="flex flex-wrap items-center gap-2.5">
                    <button
                        type="button"
                        @click="submitTransaksi(false)"
                        :disabled="submitting || !canSubmit"
                        class="inline-flex items-center justify-center rounded-lg bg-merah-500 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-merah-600 disabled:cursor-not-allowed disabled:opacity-45"
                    >
                        <span x-text="submitting && submitMode === 'close' ? 'Menyimpan...' : 'Simpan Transaksi'"></span>
                    </button>
                    <button
                        type="button"
                        @click="submitTransaksi(true)"
                        :disabled="submitting || !canSubmit"
                        class="inline-flex items-center justify-center rounded-lg bg-sawah-600 px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-sawah-500 disabled:cursor-not-allowed disabled:opacity-45"
                    >
                        <span x-text="submitting && submitMode === 'new' ? 'Menyimpan...' : 'Simpan & Buat Baru'"></span>
                    </button>
                    <button
                        type="button"
                        @click="closeModal()"
                        class="inline-flex items-center justify-center rounded-lg border border-paper-300 bg-white px-4 py-2.5 text-sm font-semibold text-ink-800 transition hover:bg-paper-200"
                    >
                        Batal
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('alpine:init', () => {
    if (window.__transaksiAkuntansiModalRegistered) return;
    window.__transaksiAkuntansiModalRegistered = true;

    Alpine.data('transaksiAkuntansiModal', (cfg) => ({
        isOpen: false,
        isMinimized: false,
        isMaximized: false,
        hasEntitas: cfg.hasEntitas,
        defaultKasKode: cfg.defaultKasKode || '1111',
        akunList: Array.isArray(cfg.initialAkun) ? cfg.initialAkun : [],

        jenis: 'masuk', // 'masuk' | 'keluar' | 'mutasi_antar_kas' | 'jurnal_manual'
        submitting: false,
        submitMode: 'close',
        errorMsg: '',
        successMsg: '',
        savedAtLeastOnce: false,
        uidCounter: 1,
        idempotencyKey: '',

        form: {
            tanggal_jurnal: cfg.today,
            nomor_nota: '',
            keterangan: '',
            is_penyesuaian: false,
        },
        rows: [],

        init() {
            this.resetForm('masuk');
        },

        newKey() {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                return window.crypto.randomUUID();
            }
            return 'trx-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
        },

        makeRow(kode = '') {
            return { uid: this.uidCounter++, kode_anak: kode, debet: '', kredit: '', memo: '', umur_bulan: '', nilai_residu: '' };
        },

        isBarisAsetSusut(row) {
            if (!['1211', '1214', '1216'].includes(row.kode_anak)) return false;
            return (parseFloat(row.kredit) || 0) <= 0;
        },

        prefillRowsForJenis(targetJenis) {
            const kasExists = this.akunList.some(a => a.kode_anak === this.defaultKasKode);
            const kasKode = kasExists ? this.defaultKasKode : '';

            if (targetJenis === 'masuk') {
                // Baris 1: Kas/Bank di sisi Debet, Baris 2: Akun lawan di sisi Kredit
                this.rows = [this.makeRow(kasKode), this.makeRow('')];
            } else if (targetJenis === 'keluar') {
                // Baris 1: Beban/Akun lawan di sisi Debet, Baris 2: Kas/Bank di sisi Kredit
                this.rows = [this.makeRow(''), this.makeRow(kasKode)];
            } else if (targetJenis === 'mutasi_antar_kas') {
                // Baris 1: Kas/Bank Tujuan (Debet), Baris 2: Kas/Bank Asal (Kredit)
                this.rows = [this.makeRow(''), this.makeRow(kasKode)];
            } else {
                this.rows = [this.makeRow(''), this.makeRow('')];
            }
        },

        resetForm(targetJenis) {
            if (targetJenis) this.jenis = targetJenis;
            this.form = {
                tanggal_jurnal: cfg.today,
                nomor_nota: '',
                keterangan: '',
                is_penyesuaian: false,
            };
            this.prefillRowsForJenis(this.jenis);
            this.errorMsg = '';
            this.idempotencyKey = this.newKey();
        },

        openModal(defaultJenis) {
            if (!this.isOpen) {
                const j = defaultJenis || 'masuk';
                const hasTypedAmounts = this.rows.some(r => (parseFloat(r.debet) || 0) > 0 || (parseFloat(r.kredit) || 0) > 0);
                if (!hasTypedAmounts) {
                    this.resetForm(j);
                }
            }
            this.isOpen = true;
            this.isMinimized = false;
            this.errorMsg = '';
        },

        setJenis(j) {
            this.jenis = j;
            this.errorMsg = '';
            const hasTypedAmounts = this.rows.some(r => (parseFloat(r.debet) || 0) > 0 || (parseFloat(r.kredit) || 0) > 0);
            if (!hasTypedAmounts) {
                this.prefillRowsForJenis(j);
            }
        },

        closeModal() {
            const shouldReload = this.savedAtLeastOnce;
            this.isOpen = false;
            this.isMinimized = false;
            this.successMsg = '';
            this.errorMsg = '';
            if (shouldReload) {
                window.location.reload();
            }
        },

        get jenisLabel() {
            return {
                masuk: 'Kas Masuk',
                keluar: 'Kas Keluar',
                mutasi_antar_kas: 'Mutasi Kas',
                jurnal_manual: 'Jurnal Manual',
            }[this.jenis] || 'Transaksi';
        },

        get jenisHint() {
            return {
                masuk: 'Kas Masuk: isi akun Kas/Bank di sisi Debet dan akun sumber (Pendapatan/Modal/dll.) di sisi Kredit. Bisa tambah baris jika lebih dari satu akun.',
                keluar: 'Kas Keluar: isi akun Biaya/Pengeluaran di sisi Debet dan akun Kas/Bank di sisi Kredit. Bisa tambah baris untuk memecah beberapa pos biaya.',
                mutasi_antar_kas: 'Mutasi Kas: isi rekening Kas/Bank Tujuan di sisi Debet dan rekening Kas/Bank Asal di sisi Kredit.',
                jurnal_manual: 'Jurnal Manual: bebas memilih kombinasi akun COA Debet dan Kredit (termasuk jurnal majemuk banyak baris & penyesuaian).',
            }[this.jenis] || '';
        },

        get groupedAkun() {
            const order = ['Aktiva', 'Kewajiban', 'Modal', 'Pendapatan', 'HPP', 'Biaya'];
            const map = {};
            for (const a of this.akunList) {
                const k = a.kelompok || 'Lainnya';
                if (!map[k]) map[k] = [];
                map[k].push(a);
            }
            const groups = [];
            for (const k of order) {
                if (map[k]) {
                    groups.push({ kelompok: k, items: map[k] });
                    delete map[k];
                }
            }
            for (const [k, items] of Object.entries(map)) {
                groups.push({ kelompok: k, items });
            }
            return groups;
        },

        get totalDebet() {
            return this.rows.reduce((sum, r) => sum + (parseFloat(r.debet) || 0), 0);
        },

        get totalKredit() {
            return this.rows.reduce((sum, r) => sum + (parseFloat(r.kredit) || 0), 0);
        },

        get selisih() {
            return this.totalDebet - this.totalKredit;
        },

        get isBalanced() {
            return this.totalDebet > 0 && Math.abs(this.selisih) < 0.01;
        },

        get canSubmit() {
            if (!this.hasEntitas || !this.isBalanced) return false;
            if (!this.form.tanggal_jurnal || !this.form.keterangan.trim()) return false;
            const validRows = this.rows.filter(r => r.kode_anak && ((parseFloat(r.debet) || 0) > 0 || (parseFloat(r.kredit) || 0) > 0));
            return validRows.length >= 2;
        },

        formatRp(n) {
            return 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
        },

        onDebetInput(idx) {
            if ((parseFloat(this.rows[idx].debet) || 0) > 0) this.rows[idx].kredit = '';
        },

        onKreditInput(idx) {
            if ((parseFloat(this.rows[idx].kredit) || 0) > 0) this.rows[idx].debet = '';
        },

        addRow() {
            this.rows.push(this.makeRow(''));
        },

        removeRow(idx) {
            if (this.rows.length <= 2) return;
            this.rows.splice(idx, 1);
        },

        isiSelisihOtomatis() {
            const diff = this.selisih;
            if (Math.abs(diff) < 0.01) return;

            let target = this.rows.find(r => !(parseFloat(r.debet) > 0) && !(parseFloat(r.kredit) > 0));
            if (!target) {
                target = this.makeRow('');
                this.rows.push(target);
            }

            if (diff > 0) {
                target.kredit = Math.round(diff);
                target.debet = '';
            } else {
                target.debet = Math.round(Math.abs(diff));
                target.kredit = '';
            }
        },

        async submitTransaksi(saveAndNew) {
            this.errorMsg = '';
            this.successMsg = '';

            const barisPayload = this.rows
                .filter(r => r.kode_anak || (parseFloat(r.debet) || 0) > 0 || (parseFloat(r.kredit) || 0) > 0)
                .map(r => ({
                    kode_anak: r.kode_anak,
                    debet: parseFloat(r.debet) || 0,
                    kredit: parseFloat(r.kredit) || 0,
                    memo: r.memo || '',
                    umur_bulan: r.umur_bulan !== '' && r.umur_bulan !== null ? parseInt(r.umur_bulan, 10) : null,
                    nilai_residu: r.nilai_residu !== '' && r.nilai_residu !== null ? parseFloat(r.nilai_residu) : null,
                }));

            if (barisPayload.length < 2) {
                this.errorMsg = 'Minimal harus ada 2 baris jurnal (Debet dan Kredit).';
                return;
            }

            this.submitting = true;
            this.submitMode = saveAndNew ? 'new' : 'close';

            try {
                const res = await fetch(cfg.storeUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': cfg.csrf,
                        'X-Idempotency-Key': this.idempotencyKey,
                    },
                    body: JSON.stringify({
                        jenis_transaksi: this.jenis,
                        tanggal_jurnal: this.form.tanggal_jurnal,
                        nomor_nota: this.form.nomor_nota,
                        keterangan: this.form.keterangan,
                        is_penyesuaian: this.form.is_penyesuaian ? 1 : 0,
                        baris: barisPayload,
                    }),
                });

                const data = await res.json().catch(() => ({}));

                if (!res.ok || !data.success) {
                    const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                    this.errorMsg = firstErr || data.message || 'Gagal menyimpan transaksi.';
                    return;
                }

                this.savedAtLeastOnce = true;

                if (saveAndNew) {
                    const keepJenis = this.jenis;
                    this.resetForm(keepJenis);
                    this.successMsg = data.message || 'Transaksi berhasil disimpan! Silakan lanjutkan input berikutnya.';
                } else {
                    window.location.reload();
                }
            } catch (err) {
                this.errorMsg = 'Terjadi kesalahan jaringan saat menyimpan transaksi.';
            } finally {
                this.submitting = false;
            }
        },
    }));
});
</script>
