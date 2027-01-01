@php
    $pendudukItem = $penduduk ?? null;
@endphp

<div class="p-5 sm:p-7 space-y-6">
    @if($errors->any())
        <div class="rounded-xl bg-red-50 border border-red-200 p-4 text-xs text-red-800 space-y-1">
            <p class="font-semibold">Periksa kembali isian berikut:</p>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- RT / RW --}}
    <div class="space-y-3">
        <div>
            <h3 class="text-xs font-semibold text-ink-900 uppercase tracking-wider">RT / RW</h3>
            <p class="text-[11px] text-paper-500 mt-0.5">Isi nomor RT dan RW di {{ $desaAktif?->nama ?? 'desa' }} yang didata oleh petugas.</p>
        </div>

        <div class="grid grid-cols-2 gap-4 items-start">
            <div class="min-w-0">
                <x-speech-input
                    name="rt"
                    label="Nomor RT"
                    :required="true"
                    :value="old('rt', $pendudukItem?->rt)"
                    placeholder="Contoh: 01"
                />
            </div>

            <div class="min-w-0">
                <x-speech-input
                    name="rw"
                    label="Nomor RW"
                    :required="true"
                    :value="old('rw', $pendudukItem?->rw)"
                    placeholder="Contoh: 02"
                />
            </div>
        </div>
    </div>

    {{-- 5 Kelompok Umur Tingkat Desa --}}
    <div class="pt-5 border-t border-paper-200 space-y-4">
        <div>
            <h3 class="text-xs font-semibold text-ink-900 uppercase tracking-wider">Jumlah Warga Tingkat Desa per Kelompok Umur (Jiwa)</h3>
            <p class="text-[11px] text-paper-500 mt-0.5">Data dikumpulkan di tingkat desa sebagai dasar mengetahui kebutuhan dasar warga.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
            <div class="min-w-0">
                <x-speech-input
                    name="balita"
                    type="number"
                    label="Balita (0-4 tahun)"
                    :required="true"
                    min="0"
                    x-model.number="balita"
                />
            </div>

            <div class="min-w-0">
                <x-speech-input
                    name="anak"
                    type="number"
                    label="Anak-anak (5-9 tahun)"
                    :required="true"
                    min="0"
                    x-model.number="anak"
                />
            </div>

            <div class="min-w-0">
                <x-speech-input
                    name="remaja"
                    type="number"
                    label="Remaja (10-19 tahun)"
                    :required="true"
                    min="0"
                    x-model.number="remaja"
                />
            </div>

            <div class="min-w-0">
                <x-speech-input
                    name="dewasa"
                    type="number"
                    label="Dewasa (20-59 tahun)"
                    :required="true"
                    min="0"
                    x-model.number="dewasa"
                />
            </div>

            <div class="sm:col-span-2 min-w-0">
                <x-speech-input
                    name="lansia"
                    type="number"
                    label="Lansia (60 tahun ke atas)"
                    :required="true"
                    min="0"
                    x-model.number="lansia"
                />
            </div>
        </div>

        {{-- Total Penduduk Auto Calculate --}}
        <div class="p-4 rounded-xl bg-paper-50 border border-paper-200 flex items-center justify-between gap-4">
            <span class="text-xs font-semibold text-paper-700 uppercase tracking-wide">Total Penduduk</span>
            <span class="text-lg font-mono font-bold text-ink-950" x-text="total.toLocaleString('id-ID') + ' Jiwa'"></span>
        </div>
    </div>
</div>
