@php
    $bulanSingkat = \App\Support\KomoditasHelper::BULAN_SINGKAT;
    $reqExpr = $isRequiredExpr ?? 'true';
@endphp

<div class="space-y-3">
    {{-- KHUSUS SATUAN PCS (EKRAF): PRODUKSI PER BULAN OTOMATIS TANPA KLIK BULAN SATU PER SATU --}}
    <div x-show="isMonthlyPcs(row)" x-cloak
         class="rounded-xl border border-emerald-200 bg-emerald-50/40 p-3 sm:p-4 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <span class="text-xs font-semibold text-ink-900">Periode Produksi</span>
                <p class="text-[11px] text-paper-600 mt-0.5">Satuan pcs dicatat rutin setiap bulan (Jan–Des), tidak perlu memilih bulan satu per satu.</p>
            </div>
            <span class="text-[11px] font-semibold text-white bg-emerald-700 px-3 py-1 rounded-full shrink-0">
                Bulanan (Jan–Des &middot; 12x/thn)
            </span>
        </div>

        <div x-show="row.acuan" x-cloak
             class="rounded-lg bg-white/90 border border-emerald-200 px-3 py-2 text-[11px] text-emerald-900 flex flex-wrap items-center justify-between gap-2">
            <div>
                <strong x-text="'Acuan ' + (row.acuan ? row.acuan.item : '') + ':'"></strong>
                <span x-text="row.acuan && row.acuan.durasi ? row.acuan.durasi : ''"></span>
            </div>
            <span x-show="row.acuan && row.acuan.sumber" class="text-[10px] text-emerald-700 font-mono" x-text="row.acuan ? row.acuan.sumber : ''"></span>
        </div>
    </div>

    {{-- KOMODITAS KG / NON-PCS: KLIK BULAN PANEN --}}
    <div x-show="!isMonthlyPcs(row)"
         data-tts-step
         data-tts-mode="multi"
         data-tts-prompt="Sekarang pilih bulan panennya pada daftar bulan di bawah, lalu klik Lanjut."
         class="rounded-xl border border-paper-200 bg-white p-3 sm:p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <span class="text-xs font-semibold text-ink-900">Bulan Panen <span class="text-red-500">*</span></span>
                <p class="text-[11px] text-paper-500 mt-0.5">Tinggal klik bulan panennya (boleh pilih 1 atau beberapa bulan).</p>
            </div>
            <span class="text-[11px] font-mono text-paper-700 bg-paper-50 px-2.5 py-0.5 rounded border border-paper-200" x-text="formatPeriodeSummary(row)"></span>
        </div>

        <div x-show="row.acuan" x-cloak
             class="rounded-lg bg-emerald-50/80 border border-emerald-200 px-3 py-2 text-[11px] text-emerald-900 flex flex-wrap items-center justify-between gap-2">
            <div>
                <strong x-text="'Acuan ' + (row.acuan ? row.acuan.item : '') + ':'"></strong>
                <span x-text="row.acuan && row.acuan.durasi ? row.acuan.durasi : ''"></span>
            </div>
            <span x-show="row.acuan && row.acuan.sumber" class="text-[10px] text-emerald-700 font-mono" x-text="row.acuan ? row.acuan.sumber : ''"></span>
        </div>

        <div x-show="!row.acuan" x-cloak
             class="text-[11px] text-paper-500 bg-paper-50/80 rounded-lg border border-paper-200 px-3 py-1.5">
            Siklus panen otomatis mengikuti bulan panen yang Anda klik di bawah.
        </div>

        <div>
            <div class="flex items-center justify-between gap-2 mb-2">
                <span class="text-[11px] font-medium text-paper-600">Pilih bulan panen:</span>
                <button type="button" @click="toggleAllBulan(row)"
                        class="text-[11px] text-paper-600 hover:text-ink-900 underline cursor-pointer shrink-0">
                    <span x-text="row.bulan_panen.length === 12 ? 'Kosongkan Bulan' : 'Pilih Semua (Jan–Des)'"></span>
                </button>
            </div>

            <div class="grid grid-cols-3 min-[360px]:grid-cols-4 sm:grid-cols-6 gap-1.5">
                @foreach($bulanSingkat as $num => $namaBulan)
                    <label class="relative flex items-center justify-center py-2 px-2 rounded-lg border text-xs font-medium cursor-pointer transition select-none"
                           :class="row.bulan_panen.includes({{ $num }}) ? 'bg-ink-900 text-white border-ink-900 shadow-2xs' : 'bg-paper-50 text-paper-700 border-paper-200 hover:border-ink-700'">
                        <input type="checkbox"
                               class="sr-only"
                               :name="{{ $prefix }} + '[bulan_panen][]'"
                               value="{{ $num }}"
                               :checked="row.bulan_panen.includes({{ $num }})"
                               @change="toggleBulan(row, {{ $num }})">
                        <span>{{ $namaBulan }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div x-show="getSuggestedMonths(row).length > 0" x-cloak
             class="rounded-lg bg-amber-50/80 border border-amber-200 px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-[11px] text-amber-950">
            <span>
                Perkiraan panen berikutnya sesuai siklus tumbuh:
                <strong x-text="formatMonthNames(getSuggestedMonths(row))"></strong>
            </span>
            <button type="button" @click="applySuggestedMonths(row)"
                    class="px-2.5 py-1 rounded-md bg-amber-600 hover:bg-amber-700 text-white font-semibold text-[11px] cursor-pointer transition shrink-0">
                + Tambah <span x-text="formatMonthNames(getSuggestedMonths(row))"></span>
            </button>
        </div>

        <div x-show="getCycleGapWarning(row)" x-cloak
             class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-[11px] text-amber-900"
             x-text="getCycleGapWarning(row)">
        </div>
    </div>

    <input type="hidden" :name="{{ $prefix }} + '[pola_panen]'" :value="resolveEffectivePola(row)">
    <input type="hidden" :name="{{ $prefix }} + '[frekuensi_per_tahun]'" :value="resolveEffectiveFrek(row)">
    <input type="hidden" :name="{{ $prefix }} + '[periode_panen]'" :value="formatPeriodeSummary(row)">
</div>

@push('scripts')
@once
<script>
window.__kdmpPeriodePanen = {
    bulanSingkat: @json(\App\Support\KomoditasHelper::BULAN_SINGKAT),

    isMonthlyPcs(row) {
        if (!row) return false;
        const sat = String(row.satuan || row.newItem?.satuan_standar || '').trim().toLowerCase();
        return sat === 'pcs';
    },

    normalizeBulanList(raw) {
        if (!Array.isArray(raw)) return [];
        const set = new Set();
        raw.forEach((v) => {
            const num = parseInt(v, 10);
            if (!Number.isNaN(num) && num >= 1 && num <= 12) {
                set.add(num);
            }
        });
        return Array.from(set).sort((a, b) => a - b);
    },

    toggleBulan(row, num) {
        const list = Array.isArray(row.bulan_panen) ? [...row.bulan_panen] : [];
        const idx = list.indexOf(num);
        if (idx >= 0) {
            list.splice(idx, 1);
        } else {
            list.push(num);
        }
        row.bulan_panen = list.sort((a, b) => a - b);
    },

    toggleAllBulan(row) {
        if (Array.isArray(row.bulan_panen) && row.bulan_panen.length === 12) {
            row.bulan_panen = [];
        } else {
            row.bulan_panen = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
        }
    },

    getSuggestedMonths(row) {
        if (this.isMonthlyPcs(row)) return [];
        const acuan = row.acuan;
        const picked = Array.isArray(row.bulan_panen) ? row.bulan_panen : [];
        if (!acuan || acuan.is_routine) return [];
        const freq = parseInt(acuan.frekuensi || 0, 10);
        const step = parseInt(acuan.step_months || 0, 10);
        if (freq < 2 || freq > 6 || step <= 0 || step >= 12) return [];
        if (picked.length === 0 || picked.length >= freq) return [];

        const firstMonth = picked[0];
        const suggestions = [];
        for (let k = 1; k < freq; k++) {
            const candidate = ((firstMonth - 1 + (step * k)) % 12) + 1;
            if (!picked.includes(candidate) && !suggestions.includes(candidate)) {
                suggestions.push(candidate);
            }
        }
        return suggestions.sort((a, b) => a - b);
    },

    getCycleGapWarning(row) {
        if (this.isMonthlyPcs(row)) return '';
        const acuan = row?.acuan;
        const picked = Array.isArray(row?.bulan_panen) ? [...row.bulan_panen].sort((a, b) => a - b) : [];
        if (!acuan || acuan.is_routine || picked.length < 2 || !acuan.lama_panen_min_hari) {
            return '';
        }
        const minMonths = Math.floor(Number(acuan.lama_panen_min_hari) / 30);
        if (minMonths < 2) return '';

        let shortest = 12;
        for (let i = 0; i < picked.length - 1; i++) {
            shortest = Math.min(shortest, picked[i + 1] - picked[i]);
        }
        if (shortest < minMonths) {
            return `Catatan: jarak antar panen ${shortest} bulan lebih rapat dari masa tumbuh/pelihara ${acuan.item} (${acuan.lama_panen_teks}). Wajar jika panen bergilir antar petak atau panen bertahap.`;
        }
        return '';
    },

    applySuggestedMonths(row) {
        const suggestions = this.getSuggestedMonths(row);
        if (suggestions.length === 0) return;
        const merged = new Set([...(row.bulan_panen || []), ...suggestions]);
        row.bulan_panen = Array.from(merged).sort((a, b) => a - b);
    },

    formatMonthNames(monthNums) {
        if (!Array.isArray(monthNums) || monthNums.length === 0) return '';
        return monthNums.map((m) => this.bulanSingkat[m] || m).join(', ');
    },

    resolveEffectivePola(row) {
        if (this.isMonthlyPcs(row)) {
            return 'bulanan';
        }
        if (row.acuan && row.acuan.pola_panen) {
            return row.acuan.pola_panen;
        }
        const count = Array.isArray(row.bulan_panen) ? row.bulan_panen.length : 0;
        if (count >= 12) return 'bulanan';
        if (count >= 3) return 'triwulan';
        if (count === 2) return 'semester';
        return 'musiman';
    },

    resolveEffectiveFrek(row) {
        if (this.isMonthlyPcs(row)) {
            return 12;
        }
        const count = Array.isArray(row.bulan_panen) ? row.bulan_panen.length : 0;
        if (row.acuan && row.acuan.is_routine && row.acuan.frekuensi) {
            return parseInt(row.acuan.frekuensi, 10);
        }
        if (count > 0) {
            return count;
        }
        if (row.acuan && row.acuan.frekuensi) {
            return parseInt(row.acuan.frekuensi, 10);
        }
        return 1;
    },

    formatSummary(row) {
        if (this.isMonthlyPcs(row)) {
            return 'Bulanan (Jan–Des)';
        }
        const bulanNums = Array.isArray(row.bulan_panen) ? [...row.bulan_panen].sort((a, b) => a - b) : [];
        const monthText = bulanNums.length === 12
            ? 'Jan–Des'
            : this.formatMonthNames(bulanNums);
        const pola = this.resolveEffectivePola(row);
        const frek = this.resolveEffectiveFrek(row);

        if (pola === 'harian') {
            return 'Harian' + (monthText && bulanNums.length < 12 ? ` (${monthText})` : ' (Setiap Hari)');
        }
        if (pola === 'mingguan') {
            return 'Mingguan' + (monthText && bulanNums.length < 12 ? ` (${monthText})` : ' (Setiap Minggu)');
        }
        if (pola === 'bulanan') {
            return 'Bulanan' + (monthText ? ` (${monthText})` : ' (Setiap Bulan)');
        }
        if (row.acuan && row.acuan.lama_panen_teks) {
            const rentangStr = row.acuan.rentang ? String(row.acuan.rentang) : String(frek);
            const freqLabel = rentangStr.includes('x') ? rentangStr : `${rentangStr}x/thn`;
            return `Siklus ${row.acuan.lama_panen_teks} (${monthText ? monthText : freqLabel})`;
        }
        if (bulanNums.length === 0) {
            return 'Pilih bulan panen';
        }
        return `${bulanNums.length}x/tahun` + (monthText ? ` (${monthText})` : '');
    },

    methods() {
        const helper = this;
        return {
            isMonthlyPcs(row) { return helper.isMonthlyPcs(row); },
            toggleBulan(row, num) { helper.toggleBulan(row, num); },
            toggleAllBulan(row) { helper.toggleAllBulan(row); },
            getSuggestedMonths(row) { return helper.getSuggestedMonths(row); },
            getCycleGapWarning(row) { return helper.getCycleGapWarning(row); },
            applySuggestedMonths(row) { helper.applySuggestedMonths(row); },
            formatMonthNames(nums) { return helper.formatMonthNames(nums); },
            resolveEffectivePola(row) { return helper.resolveEffectivePola(row); },
            resolveEffectiveFrek(row) { return helper.resolveEffectiveFrek(row); },
            formatPeriodeSummary(row) { return helper.formatSummary(row); },
        };
    }
};
</script>
@endonce
@endpush
