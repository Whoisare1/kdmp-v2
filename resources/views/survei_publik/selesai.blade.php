<x-layouts.survei-publik :title="$title" :desa="$desa" :sesi="$sesi">

    <div class="bg-white rounded-2xl border border-paper-200 p-4 sm:p-10 text-center shadow-xs">
        <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
            <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/>
            </svg>
        </div>

        @php
            $isPendingPenduduk = $respon && $respon->jenis === 'penduduk' && $respon->isMenungguVerifikasi();
        @endphp

        <div class="flex flex-col sm:flex-row flex-wrap items-center justify-center gap-2.5">
            <h1 class="text-lg sm:text-xl font-sans font-semibold text-ink-900">
                {{ $isPendingPenduduk ? 'Terima Kasih! Data Warga Menunggu Persetujuan' : 'Terima Kasih! Jawaban Survei Tersimpan' }}
            </h1>
            <x-tts-button
                :text="$isPendingPenduduk
                    ? 'Terima kasih, data jumlah warga untuk ' . ($desa?->nama ?? 'Desa') . ' telah tercatat dan sedang menunggu persetujuan admin desa.'
                    : 'Terima kasih, jawaban survei untuk ' . ($desa?->nama ?? 'Desa') . ' telah tersimpan dan otomatis memperbarui data desa.'"
                label="Dengarkan"
            />
        </div>
        <p class="mx-auto mt-2 max-w-md text-xs sm:text-sm text-paper-600 leading-relaxed">
            @if($isPendingPenduduk)
                Data yang Anda kirim untuk <strong>{{ $desa?->nama ?? 'Desa' }}</strong> pada sesi <strong>{{ $sesi->judul }}</strong> telah tercatat dan sedang <strong>menunggu persetujuan admin desa</strong> sebelum masuk ke Data Penduduk resmi.
            @else
                Data yang Anda kirim untuk <strong>{{ $desa?->nama ?? 'Desa' }}</strong> otomatis memperbarui sistem pendataan desa pada sesi <strong>{{ $sesi->judul }}</strong>.
            @endif
        </p>

        @if($respon)
            <div class="mx-auto mt-6 max-w-md rounded-xl border border-paper-200 bg-paper-50 p-4 text-left text-xs space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-paper-500">Kuesioner</span>
                    <span class="font-semibold text-ink-900">{{ $respon->jenisLabel() }}</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-paper-500">Pengisi</span>
                    <span class="font-medium text-ink-900">{{ $respon->nama_pengisi }}</span>
                </div>
                @if($respon->jenis === 'penduduk')
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-paper-500">Status</span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium {{ $isPendingPenduduk ? 'bg-amber-100 text-amber-900 border border-amber-200' : 'bg-emerald-100 text-emerald-800 border border-emerald-200' }}">
                            {{ $respon->statusVerifikasiLabel() }}
                        </span>
                    </div>
                @endif
                @if($respon->ringkasan)
                    <div class="pt-1.5 border-t border-paper-200">
                        <span class="text-paper-500 block mb-0.5">Ringkasan</span>
                        <span class="font-medium text-ink-800">{{ $respon->ringkasan }}</span>
                    </div>
                @endif
                @php
                    $customSubmitted = array_values(array_filter($respon->data_snapshot['custom'] ?? [], fn ($c) => ! empty($c['tampilan'])));
                @endphp
                @if(! empty($customSubmitted))
                    <div class="pt-1.5 border-t border-paper-200 space-y-1">
                        <span class="text-paper-500 block">Pertanyaan Tambahan</span>
                        @foreach($customSubmitted as $c)
                            <div class="text-[11px] text-ink-800">
                                <strong>{{ $c['teks_pertanyaan'] ?? '-' }}:</strong> {{ $c['tampilan'] ?? '-' }}
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <div class="mt-7 flex flex-wrap items-center justify-center gap-3">
            @if($sesi->isTerbuka())
                @if($jenisTerakhir === 'komoditas' && $sesi->mengizinkanKomoditas())
                    <a href="{{ route('survei-publik.komoditas.create', $sesi->token_komoditas) }}"
                       class="px-5 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium shadow-xs transition">
                        Isi Survei Komoditas Lainnya
                    </a>
                @elseif($jenisTerakhir === 'penduduk' && $sesi->mengizinkanPenduduk())
                    <a href="{{ route('survei-publik.penduduk.create', $sesi->token_penduduk) }}"
                       class="px-5 py-2.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-white text-xs font-medium shadow-xs transition">
                        Isi Data Warga Desa Lainnya
                    </a>
                @endif
            @endif
        </div>
    </div>

</x-layouts.survei-publik>
