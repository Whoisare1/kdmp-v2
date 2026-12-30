<x-layouts.app :title="$title" eyebrow="Perencanaan Pengadaan">
    <div class="mx-auto max-w-6xl space-y-4">
        @if (session('status'))
            <div class="rounded-sm border border-sawah-500/40 bg-sawah-100 px-4 py-3 text-sm text-ink-900">
                <span class="font-semibold text-sawah-700">Berhasil:</span> {{ session('status') }}
            </div>
        @endif
        @if (session('success'))
            <div class="rounded-sm border border-sawah-500/40 bg-sawah-100 px-4 py-3 text-sm text-ink-900">
                <span class="font-semibold text-sawah-700">Berhasil:</span> {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div class="rounded-sm border border-merah-400/50 bg-merah-50 px-4 py-3 text-sm text-merah-800">
                <span class="font-semibold">Gagal:</span> {{ session('error') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="rounded-sm border border-merah-400/50 bg-merah-50 px-4 py-3 text-sm text-merah-800">
                <span class="font-semibold">Pengajuan belum terkirim:</span>
                <ul class="mt-1 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div>
            <p class="font-mono text-[11px] uppercase tracking-wide text-ink-600/60">Perencanaan Pengadaan</p>
            <h1 class="mt-1 font-display text-2xl font-semibold text-ink-900">Rekomendasi Pengadaan Desa</h1>
        </div>
        <details class="rounded-sm border border-paper-300 bg-paper-50" open>
            <summary class="flex cursor-pointer list-none items-center justify-between px-4 py-3 font-display text-lg font-semibold text-ink-900">
                <span>Permintaan Pengadaan Terbaru</span>
                <span class="text-xs font-normal text-ink-600">{{ $permintaanPengadaan->count() }} PR · buka/tutup</span>
            </summary>
            <div class="border-t border-paper-300 p-4">
            @if ($permintaanPengadaan->isEmpty() && $notifikasiPengadaan->isEmpty())
                <p class="text-sm text-ink-600">Belum ada PR atau informasi pengadaan terbaru.</p>
            @else
                @if ($notifikasiPengadaan->isNotEmpty())
                    <div class="mb-3 space-y-2">
                        @foreach ($notifikasiPengadaan as $notifikasi)
                            <a href="{{ $notifikasi->data['url'] ?? route('notifications.index') }}" class="block rounded-sm border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 hover:bg-amber-100">
                                <span class="font-semibold">{{ $notifikasi->data['title'] ?? 'Informasi Gudang' }}</span>
                                <span class="block text-xs">{{ $notifikasi->data['message'] ?? '' }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            @if ($permintaanPengadaan->isNotEmpty())
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-paper-300 text-xs text-ink-600">
                            <tr>
                                <th class="px-3 py-2">Kode PR</th>
                                <th class="px-3 py-2">Barang</th>
                                <th class="px-3 py-2">Gudang tujuan</th>
                                <th class="px-3 py-2">Status</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($permintaanPengadaan as $pr)
                                <tr class="border-b border-paper-200 last:border-0">
                                    <td class="px-3 py-2 font-medium">{{ $pr->kode_permintaan }}</td>
                                    <td class="px-3 py-2">{{ $pr->detail->first()?->barang?->nama_barang ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ $pr->gudang?->nama_gudang ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ $pr->status_label }}</td>
                                    <td class="px-3 py-2 text-right">
                                        <a href="{{ route('perencanaan.permintaan-pengadaan.show', $pr->id_permintaan) }}" class="font-semibold text-sawah-800 underline">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @endif
            </div>
        </details>
        <section class="space-y-4">
            <div>
                <h2 class="font-display text-xl font-semibold text-ink-900">Perencanaan Pengadaan Antar-Desa</h2>
                <p class="mt-1 text-sm text-ink-600">Setiap komoditas surplus atau defisit di desa Anda dapat direkomendasikan ke semua desa yang memiliki kebutuhan berlawanan pada periode yang sama.</p>
                <p class="mt-1 text-xs text-ink-600">Sistem mengirim penawaran ke desa-desa yang cocok. Desa pertama yang menyetujui menjadi pasangan terpilih; permintaan lain otomatis ditutup. Gudang tetap harus menyetujui sebelum rekomendasi diteruskan.</p>
            </div>
            @if ($calonPerencanaanSektor->isEmpty())
                <div class="rounded-sm border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                    Belum ada hasil kalkulasi surplus atau defisit untuk desa aktif. Lengkapi data desa dan jalankan kalkulasi terlebih dahulu.
                    <a href="{{ route('perencanaan.kebutuhan-komoditas.index') }}" class="ml-1 font-semibold underline">Buka Kalkulasi Kebutuhan Desa</a>
                </div>
            @else
                <div class="space-y-3">
                    @foreach ($calonPerencanaanSektor as $sektor => $rencanaSektor)
                        <details class="rounded-sm border border-paper-300 bg-paper-50">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 hover:bg-paper-100">
                                <span class="font-display text-base font-semibold text-ink-900">{{ ucwords(str_replace('_', ' ', $sektor)) }}</span>
                                <span class="text-xs text-ink-600">{{ $rencanaSektor->count() }} komoditas <span aria-hidden="true">⌄</span></span>
                            </summary>
                            <div class="divide-y divide-paper-200 border-t border-paper-200">
                                @forelse ($rencanaSektor as $rencanaKomoditas)
                                    @php
                                        $contoh = $rencanaKomoditas->first();
                                        $namaKomoditas = $contoh['hasil']->komoditas?->nama ?? 'Komoditas tidak ditemukan';
                                        $rencanaPeriode = $rencanaKomoditas->groupBy(fn ($rencana) => $rencana['periode'].'|'.$rencana['hasil']->tahun);
                                    @endphp
                                    <details class="border-b border-paper-200 last:border-b-0">
                                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-ink-900 hover:bg-paper-100">
                                            <span>{{ $namaKomoditas }}</span>
                                            <span class="text-xs font-normal text-ink-600">{{ $rencanaPeriode->count() }} periode panen <span aria-hidden="true">⌄</span></span>
                                        </summary>
                                        <div class="space-y-2 border-t border-paper-200 px-4 py-3">
                                            @foreach ($rencanaPeriode as $periodeKey => $rencanaDalamPeriode)
                                                @php
                                                    [$namaPeriode, $tahunPeriode] = explode('|', $periodeKey, 2);
                                                @endphp
                                                <details class="rounded-sm border border-paper-300 bg-white">
                                                    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-3 py-2 text-xs font-semibold text-ink-800 hover:bg-paper-100">
                                                        <span>Periode {{ ucfirst($namaPeriode) }} · Tahun {{ $tahunPeriode }}</span>
                                                        <span class="text-ink-600">{{ $rencanaDalamPeriode->count() }} hasil <span aria-hidden="true">⌄</span></span>
                                                    </summary>
                                                    <div class="space-y-2 border-t border-paper-200 p-3">
                                                        @foreach ($rencanaDalamPeriode as $rencana)
                                                @php
                                                    $hasil = $rencana['hasil'];
                                                    $milikSendiriDefisit = $hasil->status_surplus_defisit === 'defisit';
                                                    $statusLabelSendiri = $milikSendiriDefisit ? 'Defisit' : 'Surplus';
                                                    $statusLabelPasangan = $milikSendiriDefisit ? 'Surplus' : 'Defisit';
                                                    $statusClassSendiri = $milikSendiriDefisit ? 'border-merah-200 bg-merah-50/60 text-merah-700' : 'border-sawah-200 bg-sawah-50/60 text-sawah-800';
                                                    $calonBelumDiajukan = $rencana['calonSupplier']->filter(function ($calon) use ($milikSendiriDefisit, $hasil, $permintaanTerkini): bool {
                                                        $idDefisit = $milikSendiriDefisit ? $hasil->id_hasil : $calon->id_hasil;
                                                        $idSurplus = $milikSendiriDefisit ? $calon->id_hasil : $hasil->id_hasil;
                                                        $kunciPermintaan = min($idDefisit, $idSurplus).'|'.max($idDefisit, $idSurplus);
                                                        $permintaan = $permintaanTerkini->get($kunciPermintaan);

                                                        return ! $permintaan || in_array($permintaan->status, ['ditolak', 'kadaluarsa'], true);
                                                    })->values();
                                                @endphp
                                                <div class="space-y-3 rounded-sm bg-paper-100/70 px-3 py-3 text-xs">
                                                    <div class="grid gap-3 sm:grid-cols-2">
                                                        <div class="rounded-sm border px-3 py-2 {{ $statusClassSendiri }}">
                                                            <p class="font-semibold">Komoditas {{ $statusLabelSendiri }} Desa Sendiri · {{ $hasil->wilayah?->nama ?? 'Desa aktif' }}</p>
                                                            <p class="mt-1 text-ink-700">Periode {{ ucfirst($rencana['periode']) }} · Tahun {{ $hasil->tahun }}</p>
                                                            <p class="mt-1 text-ink-700">Kebutuhan {{ number_format((float) $hasil->total_kebutuhan, 2, ',', '.') }} · Tersedia {{ number_format((float) $hasil->total_ketersediaan, 2, ',', '.') }}</p>
                                                            <p class="mt-1 font-semibold">{{ $statusLabelSendiri }} {{ number_format(abs((float) $hasil->selisih), 2, ',', '.') }}</p>
                                                        </div>
                                                        <div class="rounded-sm border border-paper-300 bg-paper-50 px-3 py-2">
                                                            <p class="font-semibold text-ink-900">{{ $statusLabelPasangan }} Komoditas Desa Lain</p>
                                                            @if ($rencana['calonSupplier']->isNotEmpty())
                                                                <p class="mt-1 text-ink-600">Pasangan komoditas sama, periode dan tahun sama; hanya hasil terbaru ditampilkan.</p>
                                                                <ul class="mt-1 space-y-1 text-sawah-800">
                                                                    @foreach ($rencana['calonSupplier'] as $calonPasangan)
                                                                        <li>
                                                                            @php
                                                                                $idDefisitPasangan = $milikSendiriDefisit ? $hasil->id_hasil : $calonPasangan->id_hasil;
                                                                                $idSurplusPasangan = $milikSendiriDefisit ? $calonPasangan->id_hasil : $hasil->id_hasil;
                                                                                $kunciPermintaan = min($idDefisitPasangan, $idSurplusPasangan).'|'.max($idDefisitPasangan, $idSurplusPasangan);
                                                                                $permintaanPasangan = $permintaanTerkini->get($kunciPermintaan);
                                                                            @endphp
                                                                                <span class="font-semibold">{{ $calonPasangan->wilayah?->nama ?? 'Desa lain' }}</span>
                                                                                · {{ ucfirst($statusLabelPasangan) }} {{ number_format(abs((float) $calonPasangan->selisih), 2, ',', '.') }}
                                                                                <span class="block text-[11px] text-ink-600">Kebutuhan {{ number_format((float) $calonPasangan->total_kebutuhan, 2, ',', '.') }} · Tersedia {{ number_format((float) $calonPasangan->total_ketersediaan, 2, ',', '.') }} · Periode {{ ucfirst(\App\Support\Perencanaan\PeriodeKalkulasi::fromMonth((int) $calonPasangan->bulan)) }} {{ $calonPasangan->tahun }}</span>
                                                                            @if ($permintaanPasangan)
                                                                                @php
                                                                                    $labelStatus = match ($permintaanPasangan->status) {
                                                                                        'terkirim' => 'Menunggu persetujuan kedua entitas',
                                                                                        'disetujui' => 'Disetujui kedua entitas; menunggu Gudang melempar',
                                                                                        'dilempar' => 'Sudah dilempar ke Penjualan/Pembelian',
                                                                                        'kadaluarsa' => 'Kedaluwarsa',
                                                                                        'ditolak' => 'Ditolak',
                                                                                        default => ucfirst($permintaanPasangan->status),
                                                                                    };
                                                                                @endphp
                                                                                <span class="mt-1 inline-block rounded-sm bg-amber-50 px-2 py-1 font-semibold text-amber-800">
                                                                                    {{ $labelStatus }}
                                                                                </span>
                                                                            @endif
                                                                        </li>
                                                                    @endforeach
                                                                </ul>
                                                            @else
                                                                <p class="mt-1 text-ink-600">Belum ada desa lain dengan status {{ strtolower($statusLabelPasangan) }} untuk periode dan tahun ini.</p>
                                                            @endif
                                                        </div>
                                                    </div>

                                                    @if ($calonBelumDiajukan->isNotEmpty())
                                                        <form method="POST" action="{{ route('perencanaan.rekomendasi-pengadaan.broadcast') }}" class="flex flex-wrap items-end gap-2">
                                                            @csrf
                                                            <input type="hidden" name="id_hasil" value="{{ $hasil->id_hasil }}">
                                                            <button type="submit" class="rounded-sm bg-sawah-700 px-4 py-2 font-semibold text-white shadow-sm hover:bg-sawah-800 focus:outline-none focus:ring-2 focus:ring-sawah-500 focus:ring-offset-2">
                                                                Kirim ke semua desa yang cocok
                                                            </button>
                                                            <span class="text-[11px] text-ink-600">Desa pertama yang menyetujui akan dipilih otomatis.</span>
                                                        </form>
                                                        <form method="POST" action="{{ route('perencanaan.rekomendasi-pengadaan.ajukan-ke-gudang') }}" class="flex flex-wrap items-end gap-2">
                                                            @csrf
                                                            <input type="hidden" name="id_hasil_pengaju" value="{{ $hasil->id_hasil }}">
                                                            <label for="pasangan-{{ $hasil->id_hasil }}" class="grid gap-1 text-[11px] font-medium text-ink-700">
                                                                    Pilih desa {{ $milikSendiriDefisit ? 'surplus' : 'defisit' }}
                                                                    <select id="pasangan-{{ $hasil->id_hasil }}" name="id_hasil_penerima" required class="min-w-60 rounded-sm border border-paper-300 bg-white px-2 py-2 text-xs text-ink-800">
                                                                        <option value="">Pilih desa</option>
                                                                    @foreach ($calonBelumDiajukan as $calonPasangan)
                                                                        <option value="{{ $calonPasangan->id_hasil }}">{{ $calonPasangan->wilayah?->nama ?? 'Desa lain' }} — {{ ucfirst($statusLabelPasangan) }} {{ number_format(abs((float) $calonPasangan->selisih), 2, ',', '.') }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </label>
                                                            <button type="submit" class="rounded-sm bg-merah-600 px-4 py-2 font-semibold text-white shadow-sm hover:bg-merah-700 focus:outline-none focus:ring-2 focus:ring-merah-500 focus:ring-offset-2">
                                                                Ajukan pencocokan ke Gudang
                                                            </button>
                                                        </form>
                                                    @else
                                                        <button type="button" disabled class="inline-flex cursor-not-allowed rounded-sm bg-paper-200 px-4 py-2 font-semibold text-ink-600">
                                                            {{ $rencana['calonSupplier']->isNotEmpty() ? 'Semua pasangan sudah direkomendasikan' : 'Belum ada pasangan untuk direkomendasikan' }}
                                                        </button>
                                                    @endif
                                                </div>
                                                        @endforeach
                                                    </div>
                                                </details>
                                            @endforeach
                                        </div>
                                    </details>
                                @empty
                                    <p class="px-4 py-3 text-xs text-ink-600">
                                        Belum ada hasil surplus atau defisit pada sektor ini untuk desa dan periode yang tersedia.
                                    </p>
                                @endforelse
                            </div>
                        </details>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-layouts.app>
