@props([
    'action',
    'method' => 'POST',
    'prefix' => 'custom',
    'teksValue' => '',
    'deskripsiValue' => '',
    'tipeValue' => 'teks_singkat',
    'wajibValue' => false,
    'opsiValues' => [],
    'tipeCustomLabels' => [],
    'cancelExpr' => 'showCustomForm = false',
    'submitLabel' => 'Simpan Pertanyaan',
])

@php
    $teksField = $prefix . '_teks';
    $deskripsiField = $prefix . '_deskripsi';
    $tipeField = $prefix . '_tipe';
    $wajibField = $prefix . '_wajib';
    $opsiField = $prefix . '_opsi';
    $initOpsi = is_array($opsiValues) && count($opsiValues) > 0 ? array_values($opsiValues) : ['', ''];
@endphp

<form action="{{ $action }}" method="POST"
      x-data="customQuestionEditor({
          tipe: {{ Js::from($tipeValue ?: 'teks_singkat') }},
          opsi: {{ Js::from($initOpsi) }},
      })"
      class="p-4 sm:p-5 rounded-xl border border-paper-200 bg-paper-50/70 space-y-4">
    @csrf
    @if(strtoupper($method) !== 'POST')
        @method($method)
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-start">
        <div class="sm:col-span-2">
            <x-speech-input
                :name="$teksField"
                label="Teks Pertanyaan Custom"
                :required="true"
                :value="$teksValue"
                placeholder="Contoh: Apa kendala utama di lapangan? / Berapa jumlah KK?"
            />
        </div>
        <div>
            <label class="block text-xs font-medium text-paper-700 mb-1.5">
                Tipe Jawaban <span class="text-red-500">*</span>
            </label>
            <select name="{{ $tipeField }}" x-model="tipe" @change="ensureTwoOptions()" required
                    class="w-full h-10 rounded-lg border border-paper-300 px-3 text-sm bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                @foreach($tipeCustomLabels as $kode => $label)
                    <option value="{{ $kode }}">{{ $label }}</option>
                @endforeach
            </select>
            @error($tipeField) <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center">
        <div class="sm:col-span-2">
            <label class="block text-xs font-medium text-paper-700 mb-1">Petunjuk Tambahan di Bawah Soal (Opsional)</label>
            <input type="text" name="{{ $deskripsiField }}" value="{{ $deskripsiValue }}"
                   placeholder="Contoh: Pilih sesuai kondisi bulan berjalan..."
                   class="w-full h-9 rounded-lg border border-paper-300 px-3 text-xs bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
            @error($deskripsiField) <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
        </div>
        <div class="pt-4 sm:pt-5">
            <label class="inline-flex items-center gap-2 text-xs text-ink-900 font-medium cursor-pointer select-none">
                <input type="checkbox" name="{{ $wajibField }}" value="1" @checked($wajibValue)
                       class="rounded border-paper-300 text-ink-900 focus:ring-ink-800">
                <span>Wajib diisi responden</span>
            </label>
        </div>
    </div>

    <div x-show="tipe === 'pilihan_ganda' || tipe === 'kotak_centang'" x-cloak
         class="p-3.5 rounded-xl bg-white border border-paper-200 space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-semibold text-ink-900">Opsi Pilihan Jawaban (Minimal 2)</span>
            <button type="button" @click="addOption()" class="text-xs font-medium text-ink-900 hover:underline cursor-pointer">
                + Tambah Opsi
            </button>
        </div>
        <div class="space-y-2">
            <template x-for="(opt, idx) in opsi" :key="opt.uid">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-mono text-paper-400 w-5 text-right" x-text="(idx + 1) + '.'"></span>
                    <input type="text" name="{{ $opsiField }}[]" x-model="opt.text"
                           :required="tipe === 'pilihan_ganda' || tipe === 'kotak_centang'"
                           placeholder="Ketik pilihan jawaban..."
                           class="flex-1 h-9 rounded-lg border border-paper-300 px-3 text-xs bg-white text-ink-900 focus:border-ink-800 focus:outline-none">
                    <button type="button" x-show="opsi.length > 2" @click="removeOption(idx)"
                            class="px-2 py-1 text-xs text-paper-400 hover:text-red-600 cursor-pointer" title="Hapus opsi">
                        &times;
                    </button>
                </div>
            </template>
        </div>
        @error($opsiField) <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
    </div>

    <div class="flex justify-end gap-2 pt-1">
        <button type="button" @click="{{ $cancelExpr }}"
                class="px-4 py-2 rounded-lg border border-paper-300 bg-white text-xs font-medium text-ink-700 hover:bg-paper-100 cursor-pointer">
            Batal
        </button>
        <button type="submit"
                class="px-5 py-2 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium cursor-pointer">
            {{ $submitLabel }}
        </button>
    </div>
</form>

@once
    @push('scripts')
    <script>
        window.customQuestionEditor = function (config) {
            let uid = 1;
            const rawOpsi = Array.isArray(config.opsi) && config.opsi.length >= 2
                ? config.opsi
                : [...(config.opsi || []), '', ''].slice(0, 2);

            return {
                tipe: config.tipe || 'teks_singkat',
                opsi: rawOpsi.map(text => ({ uid: uid++, text: text || '' })),
                ensureTwoOptions() {
                    if ((this.tipe === 'pilihan_ganda' || this.tipe === 'kotak_centang') && this.opsi.length < 2) {
                        while (this.opsi.length < 2) {
                            this.opsi.push({ uid: uid++, text: '' });
                        }
                    }
                },
                addOption() {
                    this.opsi.push({ uid: uid++, text: '' });
                },
                removeOption(idx) {
                    if (this.opsi.length > 2) {
                        this.opsi.splice(idx, 1);
                    }
                },
            };
        };
    </script>
    @endpush
@endonce
