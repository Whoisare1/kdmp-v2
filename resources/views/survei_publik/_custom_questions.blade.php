@props([
    'pertanyaanCustom',
    'sectionTitle' => 'Pertanyaan Tambahan',
])

@if($pertanyaanCustom->isNotEmpty())
    <div class="pt-6 border-t border-paper-200 space-y-4" data-tts-section>
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
            <div class="min-w-0">
                <h2 class="text-xs font-semibold text-ink-900 uppercase tracking-wider">{{ $sectionTitle }}</h2>
                <p class="text-[11px] text-paper-500 mt-0.5">Jawab pertanyaan tambahan berikut sesuai kondisi di lapangan.</p>
            </div>
            <x-tts-button class="self-start sm:self-auto" :guided="true" text="Bagian pertanyaan tambahan. Silakan isi atau pilih jawaban pada setiap pertanyaan berikut sesuai kondisi sebenarnya." label="Dengar Bagian Ini" />
        </div>

        <div class="space-y-4">
            @foreach($pertanyaanCustom as $idx => $q)
                @php
                    $fieldKey = 'custom.' . $q->id;
                    $fieldName = 'custom[' . $q->id . ']';
                    $oldVal = old($fieldKey);
                    $opsi = is_array($q->opsi_pilihan) ? $q->opsi_pilihan : [];
                    $customAutoFormat = \App\Support\AlamatHelper::inferQuestionKind($q->teks_pertanyaan, $q->deskripsi);
                    $ttsMode = match ($q->tipe_jawaban) {
                        \App\Models\Pendataan\SurveiPertanyaanCustom::TIPE_YA_TIDAK,
                        \App\Models\Pendataan\SurveiPertanyaanCustom::TIPE_PILIHAN_GANDA => 'radio',
                        \App\Models\Pendataan\SurveiPertanyaanCustom::TIPE_KOTAK_CENTANG => 'multi',
                        default => 'text',
                    };
                    $ttsQuestion = 'Pertanyaan ' . ($idx + 1) . '. ' . $q->teks_pertanyaan
                        . ($q->deskripsi ? '. ' . $q->deskripsi : '')
                        . ($q->tipe_jawaban === 'ya_tidak' ? '. Pilih Ya atau Tidak.' : '')
                        . (count($opsi) > 0 ? '. Pilihan: ' . implode(', ', $opsi) . '.' : '');
                @endphp

                <div data-tts-step
                     data-tts-mode="{{ $ttsMode }}"
                     data-tts-prompt="{{ $ttsQuestion }}"
                     class="rounded-2xl border border-paper-200 bg-paper-50/70 p-3.5 sm:p-5 space-y-3">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2.5">
                            <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                                <span class="px-2 py-0.5 rounded bg-ink-900 text-white text-[11px] font-mono font-semibold">#{{ $idx + 1 }}</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-paper-200 text-[10px] font-medium text-paper-600">{{ $q->tipeLabel() }}</span>
                                @if($q->wajib)
                                    <span class="px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-[10px] font-medium text-amber-800">Wajib</span>
                                @endif
                            </div>
                            <x-tts-button :text="$ttsQuestion" label="Dengarkan" />
                        </div>
                        <h3 class="text-sm font-semibold text-ink-900 leading-snug">
                            {{ $q->teks_pertanyaan }} @if($q->wajib)<span class="text-red-500">*</span>@endif
                        </h3>
                        @if($q->deskripsi)
                            <p class="text-xs text-paper-500">{{ $q->deskripsi }}</p>
                        @endif
                    </div>

                    @if($q->tipe_jawaban === \App\Models\Pendataan\SurveiPertanyaanCustom::TIPE_TEKS_SINGKAT)
                        <x-speech-input
                            :name="$fieldName"
                            type="text"
                            :autoformat="$customAutoFormat"
                            :required="$q->wajib"
                            :value="is_string($oldVal) ? $oldVal : ''"
                            placeholder="Tulis atau ucapkan jawaban singkat..."
                        />
                    @elseif($q->tipe_jawaban === \App\Models\Pendataan\SurveiPertanyaanCustom::TIPE_PARAGRAF)
                        <x-speech-input
                            :name="$fieldName"
                            type="textarea"
                            :autoformat="$customAutoFormat"
                            :rows="3"
                            :required="$q->wajib"
                            :value="is_string($oldVal) ? $oldVal : ''"
                            placeholder="Tulis atau ucapkan jawaban lengkap..."
                        />
                    @elseif($q->tipe_jawaban === \App\Models\Pendataan\SurveiPertanyaanCustom::TIPE_ANGKA)
                        <x-speech-input
                            :name="$fieldName"
                            type="number"
                            step="any"
                            :required="$q->wajib"
                            :value="is_scalar($oldVal) ? (string) $oldVal : ''"
                            placeholder="Masukkan angka..."
                        />
                    @elseif($q->tipe_jawaban === \App\Models\Pendataan\SurveiPertanyaanCustom::TIPE_YA_TIDAK)
                        <div class="grid grid-cols-2 gap-2.5" x-data="{ picked: {{ Js::from(is_string($oldVal) ? $oldVal : '') }} }">
                            <label class="flex items-center justify-center gap-2 py-2.5 px-3 rounded-xl border text-xs sm:text-sm font-medium cursor-pointer transition select-none"
                                   :class="picked === 'Ya' ? 'bg-emerald-700 text-white border-emerald-700 shadow-xs' : 'bg-white text-ink-800 border-paper-300 hover:border-emerald-600'">
                                <input type="radio" class="sr-only" name="{{ $fieldName }}" value="Ya" x-model="picked" @if($q->wajib) required @endif>
                                <span>Ya</span>
                            </label>
                            <label class="flex items-center justify-center gap-2 py-2.5 px-3 rounded-xl border text-xs sm:text-sm font-medium cursor-pointer transition select-none"
                                   :class="picked === 'Tidak' ? 'bg-ink-900 text-white border-ink-900 shadow-xs' : 'bg-white text-ink-800 border-paper-300 hover:border-ink-700'">
                                <input type="radio" class="sr-only" name="{{ $fieldName }}" value="Tidak" x-model="picked" @if($q->wajib) required @endif>
                                <span>Tidak</span>
                            </label>
                        </div>
                    @elseif($q->tipe_jawaban === \App\Models\Pendataan\SurveiPertanyaanCustom::TIPE_PILIHAN_GANDA)
                        <div class="space-y-2" x-data="{ picked: {{ Js::from(is_string($oldVal) ? $oldVal : '') }} }">
                            @foreach($opsi as $opt)
                                <label class="flex items-center gap-3 p-3 rounded-xl border cursor-pointer transition select-none"
                                       :class="picked === {{ Js::from($opt) }} ? 'bg-ink-900 text-white border-ink-900 shadow-xs' : 'bg-white text-ink-800 border-paper-300 hover:border-ink-800'">
                                    <input type="radio" name="{{ $fieldName }}" value="{{ $opt }}" x-model="picked"
                                           @if($q->wajib) required @endif
                                           class="text-ink-900 focus:ring-ink-800">
                                    <span class="text-xs sm:text-sm font-medium">{{ $opt }}</span>
                                </label>
                            @endforeach
                        </div>
                    @elseif($q->tipe_jawaban === \App\Models\Pendataan\SurveiPertanyaanCustom::TIPE_KOTAK_CENTANG)
                        @php $oldChecked = is_array($oldVal) ? $oldVal : []; @endphp
                        <div class="space-y-2">
                            @foreach($opsi as $opt)
                                <label class="flex items-center gap-3 p-3 rounded-xl border bg-white border-paper-300 hover:border-ink-800 cursor-pointer transition select-none text-ink-800">
                                    <input type="checkbox" name="{{ $fieldName }}[]" value="{{ $opt }}"
                                           @checked(in_array($opt, $oldChecked, true))
                                           class="rounded border-paper-300 text-ink-900 focus:ring-ink-800">
                                    <span class="text-xs sm:text-sm font-medium">{{ $opt }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif

                    @error($fieldKey)
                        <p class="text-xs text-red-600 font-medium mt-1">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach
        </div>
    </div>
@endif
