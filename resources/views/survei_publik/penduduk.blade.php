<x-layouts.survei-publik :title="$title" :desa="$desa" :sesi="$sesi">

    @if($errors->any())
        <div class="mb-5 rounded-xl bg-red-50 border border-red-200 p-4 text-xs text-red-800 shadow-xs space-y-1">
            <p class="font-semibold">Mohon periksa kembali isian kuesioner Anda:</p>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-paper-200 border-t-4 border-t-ink-950 shadow-xs" x-data="{
        balita: {{ (int) old('balita', 0) }},
        anak: {{ (int) old('anak', 0) }},
        remaja: {{ (int) old('remaja', 0) }},
        dewasa: {{ (int) old('dewasa', 0) }},
        lansia: {{ (int) old('lansia', 0) }},
        get total() {
            return (parseInt(this.balita) || 0) +
                   (parseInt(this.anak) || 0) +
                   (parseInt(this.remaja) || 0) +
                   (parseInt(this.dewasa) || 0) +
                   (parseInt(this.lansia) || 0);
        }
    }">
        <div class="px-4 py-4 sm:px-7 sm:py-5 border-b border-paper-200 bg-paper-50/50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="min-w-0">
                <span class="inline-flex items-center px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-medium mb-1">
                    Survei Tingkat Desa
                </span>
                <div class="flex flex-col sm:flex-row sm:items-center gap-2 mt-0.5">
                    <h1 class="text-base sm:text-lg font-sans font-semibold text-ink-900 leading-snug">Pendataan Jumlah Warga &amp; Kebutuhan Dasar Desa</h1>
                    <x-tts-button
                        class="self-start sm:self-auto"
                        :text="'Pendataan Jumlah Warga tingkat Desa ' . ($desa?->nama ?? '') . '. Silakan isi nama petugas dan jumlah warga desa berdasarkan lima kelompok umur.'"
                        label="Bacakan Panduan"
                    />
                </div>
                <p class="text-xs text-paper-500 mt-1 sm:mt-0.5">{{ $sesi->judul }}</p>
            </div>
            <div class="shrink-0 sm:text-right">
                <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-white border border-paper-200 text-xs font-medium text-ink-800 shadow-2xs">
                    {{ $desa?->nama ?? '-' }}
                </span>
                <p class="text-[11px] text-paper-500 mt-1">
                    Kec. {{ $desa?->parent?->nama ?? 'Juwana' }}, Kab. {{ $desa?->parent?->parent?->nama ?? 'Pati' }}
                </p>
            </div>
        </div>

        <form action="{{ route('survei-publik.penduduk.store', $sesi->token_penduduk) }}" method="POST">
            @csrf

            <div class="p-3.5 sm:p-7 space-y-5 sm:space-y-6">
                @if($sesi->catatan)
                    <div class="p-3 sm:p-3.5 rounded-xl bg-paper-50 border border-paper-200 text-xs text-ink-800 leading-relaxed flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                        <div class="min-w-0"><strong class="font-semibold">Panduan:</strong> {{ $sesi->catatan }}</div>
                        <x-tts-button class="self-start sm:self-auto" :text="'Panduan: ' . $sesi->catatan" label="Dengar" />
                    </div>
                @endif

                <div class="space-y-4" data-tts-section>
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <h2 class="text-xs font-semibold text-ink-900 uppercase tracking-wider">1. Petugas Survei</h2>
                        <x-tts-button class="self-start sm:self-auto" :guided="true" text="Bagian satu, identitas petugas survei. Sebutkan nama petugas dan nomor HP bila ada." label="Dengar Bagian 1" />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                        <div class="min-w-0">
                            <x-speech-input
                                name="nama_pengisi"
                                label="1. Nama Petugas yang mendata"
                                :required="true"
                                :value="old('nama_pengisi')"
                                tts-prompt="Pertanyaan pertama. Siapa nama petugas yang mendata?"
                                placeholder="Contoh: Budi Santoso"
                            />
                        </div>

                        <div class="min-w-0">
                            <x-speech-input
                                name="kontak_pengisi"
                                type="tel"
                                label="2. Nomor HP / WhatsApp Petugas (Opsional)"
                                :value="old('kontak_pengisi')"
                                tts-prompt="Pertanyaan kedua. Berapa nomor HP atau WhatsApp petugas? Klik Lanjut jika ingin melewati."
                                placeholder="Contoh: 081234567890"
                            />
                        </div>
                    </div>
                </div>

                <div class="pt-6 border-t border-paper-200 space-y-4" data-tts-section>
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <h2 class="text-xs font-semibold text-ink-900 uppercase tracking-wider">2. Jumlah Warga per Kelompok Umur (Jiwa)</h2>
                        <x-tts-button class="self-start sm:self-auto" :guided="true" text="Bagian dua, isi nomor RT dan RW yang didata, lalu masukkan jumlah orang untuk kelompok Balita, Anak-anak, Remaja, Dewasa, dan Lansia." label="Dengar Bagian 2" />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                        <div class="min-w-0">
                            <x-speech-input
                                name="rt"
                                label="Nomor RT yang didata"
                                :required="true"
                                :value="old('rt')"
                                tts-prompt="Nomor RT berapa yang didata?"
                                placeholder="Contoh: 01"
                            />
                        </div>

                        <div class="min-w-0">
                            <x-speech-input
                                name="rw"
                                label="Nomor RW yang didata"
                                :required="true"
                                :value="old('rw')"
                                tts-prompt="Nomor RW berapa yang didata?"
                                placeholder="Contoh: 02"
                            />
                        </div>
                        <div class="min-w-0">
                            <x-speech-input name="balita" type="number" label="Berapa jumlah Balita (0–4 tahun)?" :required="true" min="0" x-model.number="balita" tts-prompt="Berapa jumlah Balita usia 0 sampai 4 tahun?" />
                        </div>
                        <div class="min-w-0">
                            <x-speech-input name="anak" type="number" label="Berapa jumlah Anak-anak (5–9 tahun)?" :required="true" min="0" x-model.number="anak" tts-prompt="Berapa jumlah Anak-anak usia 5 sampai 9 tahun?" />
                        </div>
                        <div class="min-w-0">
                            <x-speech-input name="remaja" type="number" label="Berapa jumlah Remaja (10–19 tahun)?" :required="true" min="0" x-model.number="remaja" tts-prompt="Berapa jumlah Remaja usia 10 sampai 19 tahun?" />
                        </div>
                        <div class="min-w-0">
                            <x-speech-input name="dewasa" type="number" label="Berapa jumlah Dewasa (20–59 tahun)?" :required="true" min="0" x-model.number="dewasa" tts-prompt="Berapa jumlah Dewasa usia 20 sampai 59 tahun?" />
                        </div>
                        <div class="sm:col-span-2 min-w-0">
                            <x-speech-input name="lansia" type="number" label="Berapa jumlah Lansia (60 tahun ke atas)?" :required="true" min="0" x-model.number="lansia" tts-prompt="Berapa jumlah Lansia usia 60 tahun ke atas?" />
                        </div>
                    </div>

                    <div class="p-3.5 sm:p-4 rounded-xl bg-paper-50 border border-paper-200 flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-paper-700 uppercase tracking-wide">Total Penduduk (Otomatis)</span>
                        <span class="text-lg font-mono font-bold text-ink-950" x-text="total.toLocaleString('id-ID') + ' Jiwa'"></span>
                    </div>
                </div>

                @include('survei_publik._custom_questions', [
                    'pertanyaanCustom' => $pertanyaanCustom,
                    'sectionTitle' => '3. Pertanyaan Tambahan',
                ])
            </div>

            <div class="px-4 sm:px-7 py-4 border-t border-paper-200 bg-paper-50/60 rounded-b-2xl flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2.5">
                <span class="text-[11px] text-paper-500">Data warga desa ini menjadi acuan pemetaan kebutuhan dasar warga desa.</span>
                <button type="submit" class="w-full sm:w-auto text-center px-6 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium shadow-xs transition cursor-pointer">
                    Kirim Data Warga Desa
                </button>
            </div>
        </form>
    </div>

</x-layouts.survei-publik>
