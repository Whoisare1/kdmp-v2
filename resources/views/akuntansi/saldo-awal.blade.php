<x-layouts.akuntansi title="Input Saldo Awal">

    {{-- ===== Header Banner Gelap ===== --}}
    <x-ui.page-banner
        title="Input Saldo Awal"
        eyebrow="Akuntansi · Pembukaan Tahun Buku"
        subtitle="Masukkan saldo neraca pembuka tahun buku. Berlaku untuk semua jenis entitas: koperasi, BUMDes, kelompok tani, pengrajin, atau UMKM."
        :count="'Tahun ' . $tahun"
    >
        <x-slot:actions>
            <form method="GET" action="{{ route('akuntansi.saldo-awal.index') }}" class="flex items-center gap-2">
                <input
                    type="number"
                    name="tahun"
                    value="{{ $tahun }}"
                    min="2000"
                    max="2099"
                    class="w-24 rounded-lg border border-ink-700 bg-ink-800 px-2.5 py-2 font-mono text-sm tabular-nums text-white focus:border-merah-500 focus:outline-none"
                >
                <button type="submit" class="rounded-lg bg-merah-500 px-3 py-2 text-sm font-semibold text-white transition-colors hover:bg-merah-600">
                    Ganti Tahun
                </button>
            </form>
        </x-slot:actions>
    </x-ui.page-banner>

    {{-- ===== Error Validasi ===== --}}
    @if($errors->any())
        <div class="mb-5 rounded-xl border border-merah-400 border-l-4 border-l-merah-500 bg-merah-50 px-4 py-3 text-sm text-merah-600">
            <ul class="list-inside list-disc space-y-1">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
    @endif

    @if(! $idEntitas)
        <div class="rounded-xl border border-padi-500/50 border-l-4 border-l-padi-500 bg-padi-100/80 px-4 py-3.5 text-sm text-ink-900">
            ⚠️ Harap pilih <strong>Entitas</strong> terlebih dahulu (dari menu atas) sebelum mengisi saldo awal.
        </div>
    @else

    {{-- ===== Info jika sudah ada jurnal ===== --}}
    @if($sudahAdaJurnal)
        <div class="mb-5 rounded-xl border border-padi-500/50 border-l-4 border-l-padi-500 bg-padi-100/80 px-4 py-3 text-sm text-ink-900 sm:text-sm">
            ℹ️ Sudah ada saldo awal untuk tahun <strong class="font-mono">{{ $tahun }}</strong> (Jurnal <span class="font-mono font-semibold">#{{ $idJurnalPembuka ?? ('SA-' . $tahun) }}</span>).
            Jika disimpan ulang, data lama otomatis diganti.
        </div>
    @endif

    {{-- ===== Panduan Konsep ===== --}}
    <div class="mb-5 rounded-xl border border-paper-300 bg-white p-4 shadow-xs sm:p-5">
        <x-ui.section-header
            title="Panduan Pengisian Saldo Awal"
            subtitle="Total Debet harus sama dengan Total Kredit (selisih = Rp 0)."
        />
        <div class="grid grid-cols-1 gap-3 text-sm md:grid-cols-2">
            <div class="rounded-lg border border-sawah-500/30 border-l-4 border-l-sawah-500 bg-sawah-100/60 px-3.5 py-2.5">
                <p class="font-semibold text-ink-900">Sisi Kiri — DEBET (Aset)</p>
                <p class="mt-0.5 text-ink-700">Apa yang dimiliki entitas: kas, bank, persediaan barang, piutang, aset tetap.</p>
                <p class="mt-1 font-mono text-sm text-sawah-600">Contoh: Kas Tunai Rp 5.000.000</p>
            </div>
            <div class="rounded-lg border border-padi-500/40 border-l-4 border-l-padi-500 bg-padi-100/70 px-3.5 py-2.5">
                <p class="font-semibold text-ink-900">Sisi Kanan — KREDIT (Modal + Kewajiban)</p>
                <p class="mt-0.5 text-ink-700">Sumber dana: modal awal, hutang supplier, simpanan anggota.</p>
                <p class="mt-1 font-mono text-sm text-padi-600">Contoh: Modal Awal Rp 5.000.000</p>
            </div>
        </div>
    </div>

    {{-- ===== Form Utama ===== --}}
    <form method="POST" action="{{ route('akuntansi.saldo-awal.store') }}" id="form-saldo-awal">
        @csrf
        @idempotency
        <input type="hidden" name="tahun" value="{{ $tahun }}">

        <div class="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-2">

            {{-- ========== KOLOM KIRI: DEBET (Aset) ========== --}}
            <div class="overflow-hidden rounded-xl border border-paper-300 border-t-4 border-t-sawah-500 bg-white shadow-xs">
                <div class="border-b border-paper-300 bg-paper-50 px-4 py-3">
                    <h2 class="text-sm font-bold text-ink-900">Sisi Debet — Aset</h2>
                    <p class="mt-0.5 text-sm text-ink-700">Kas, Bank, Persediaan, Piutang, Aset Tetap, dll.</p>
                </div>
                <div class="space-y-2 p-4" id="tbody-debet">
                    <div class="baris-debet space-y-1.5" data-index="0">
                        <div class="flex items-center gap-2">
                            <input type="hidden" name="baris[d0][posisi]" value="D">
                            <select name="baris[d0][kode_anak]"
                                    class="select-debet flex-1 rounded-lg border border-paper-300 bg-paper-50 px-2.5 py-2 text-sm text-ink-900 focus:border-sawah-500 focus:bg-white focus:outline-none"
                                    onchange="sinkronOpsiAset(this); hitungBalance()">
                                <option value="">— Pilih akun Aset —</option>
                                @foreach($akunList->whereIn('posisi_normal', ['D'])->groupBy('kelompok') as $kel => $grup)
                                    <optgroup label="{{ $kel }}">
                                        @foreach($grup as $akun)
                                            <option value="{{ $akun->kode_anak }}">{{ $akun->kode_anak }} — {{ $akun->nama_rekening }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <input type="number" name="baris[d0][nilai]" value="0" min="0" step="1"
                                   class="input-nilai w-36 rounded-lg border border-paper-300 bg-paper-50 px-2.5 py-2 text-right font-mono text-sm tabular-nums text-ink-900 focus:border-sawah-500 focus:bg-white focus:outline-none"
                                   oninput="hitungBalance()">
                            <button type="button" onclick="hapusBaris(this, 'debet')"
                                    class="rounded-md px-1.5 py-1 text-sm font-bold text-merah-500 transition hover:bg-merah-50 hover:text-merah-600" title="Hapus baris">✕</button>
                        </div>
                        <div class="opsi-aset-tetap hidden flex-wrap items-center gap-2 rounded-lg border border-sawah-500/30 bg-sawah-100/40 px-2.5 py-1.5 text-xs text-ink-700">
                            <span class="font-semibold text-sawah-600">Aset Tetap (otomatis masuk Kartu Aset):</span>
                            <label class="inline-flex items-center gap-1">
                                <span>Umur (bln)</span>
                                <input type="number" name="baris[d0][umur_bulan]" min="0" step="1" placeholder="opsional"
                                       class="input-umur w-20 rounded border border-paper-300 bg-white px-2 py-1 text-right font-mono text-xs text-ink-900 focus:border-sawah-500 focus:outline-none">
                            </label>
                            <label class="inline-flex items-center gap-1">
                                <span>Residu (Rp)</span>
                                <input type="number" name="baris[d0][nilai_residu]" min="0" step="1" placeholder="0"
                                       class="input-residu w-24 rounded border border-paper-300 bg-white px-2 py-1 text-right font-mono text-xs text-ink-900 focus:border-sawah-500 focus:outline-none">
                            </label>
                        </div>
                    </div>
                </div>
                <div class="px-4 pb-4">
                    <button type="button" id="btn-tambah-debet"
                            class="inline-flex items-center gap-1 rounded-lg border border-dashed border-sawah-500/60 px-3 py-2 text-sm font-semibold text-sawah-600 transition hover:bg-sawah-100/60">
                        <span class="text-sm leading-none">+</span> Tambah Akun Aset
                    </button>
                </div>
                <div class="flex justify-between border-t border-paper-300 bg-paper-50 px-4 py-3 text-sm">
                    <span class="font-semibold text-ink-700">Total Debet</span>
                    <span id="total-debet" class="font-mono font-bold tabular-nums text-sawah-600">Rp 0</span>
                </div>
            </div>

            {{-- ========== KOLOM KANAN: KREDIT (Modal & Kewajiban) ========== --}}
            <div class="overflow-hidden rounded-xl border border-paper-300 border-t-4 border-t-padi-500 bg-white shadow-xs">
                <div class="border-b border-paper-300 bg-paper-50 px-4 py-3">
                    <h2 class="text-sm font-bold text-ink-900">Sisi Kredit — Modal &amp; Kewajiban</h2>
                    <p class="mt-0.5 text-sm text-ink-700">Modal Awal, Hutang, Simpanan Anggota, dll.</p>
                </div>
                <div class="space-y-2 p-4" id="tbody-kredit">
                    <div class="baris-kredit flex items-center gap-2" data-index="0">
                        <input type="hidden" name="baris[k0][posisi]" value="K">
                        <select name="baris[k0][kode_anak]"
                                class="select-kredit flex-1 rounded-lg border border-paper-300 bg-paper-50 px-2.5 py-2 text-sm text-ink-900 focus:border-padi-500 focus:bg-white focus:outline-none"
                                onchange="hitungBalance()">
                            <option value="">— Pilih akun Modal/Kewajiban —</option>
                            @foreach($akunList->whereIn('posisi_normal', ['K'])->groupBy('kelompok') as $kel => $grup)
                                <optgroup label="{{ $kel }}">
                                    @foreach($grup as $akun)
                                        <option value="{{ $akun->kode_anak }}">{{ $akun->kode_anak }} — {{ $akun->nama_rekening }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <input type="number" name="baris[k0][nilai]" value="0" min="0" step="1"
                               class="input-nilai w-36 rounded-lg border border-paper-300 bg-paper-50 px-2.5 py-2 text-right font-mono text-sm tabular-nums text-ink-900 focus:border-padi-500 focus:bg-white focus:outline-none"
                               oninput="hitungBalance()">
                        <button type="button" onclick="hapusBaris(this, 'kredit')"
                                class="rounded-md px-1.5 py-1 text-sm font-bold text-merah-500 transition hover:bg-merah-50 hover:text-merah-600" title="Hapus baris">✕</button>
                    </div>
                </div>
                <div class="px-4 pb-4">
                    <button type="button" id="btn-tambah-kredit"
                            class="inline-flex items-center gap-1 rounded-lg border border-dashed border-padi-500/70 px-3 py-2 text-sm font-semibold text-padi-600 transition hover:bg-padi-100/70">
                        <span class="text-sm leading-none">+</span> Tambah Akun Modal/Kewajiban
                    </button>
                </div>
                <div class="flex justify-between border-t border-paper-300 bg-paper-50 px-4 py-3 text-sm">
                    <span class="font-semibold text-ink-700">Total Kredit</span>
                    <span id="total-kredit" class="font-mono font-bold tabular-nums text-padi-600">Rp 0</span>
                </div>
            </div>
        </div>

        {{-- ===== Sticky Form Footer + Live Balance Status ===== --}}
        <x-ui.form-footer
            submitLabel="Simpan Saldo Awal"
            :cancelUrl="route('akuntansi.saldo-awal.index', ['tahun' => $tahun])"
            cancelLabel="Reset"
        >
            <x-slot:left>
                <div id="panel-balance" class="flex flex-wrap items-center gap-3">
                    <div class="text-xs sm:text-sm">
                        <span class="text-ink-700">Selisih Debet &minus; Kredit: </span>
                        <span id="selisih" class="font-mono font-bold tabular-nums text-merah-600">Rp 0</span>
                    </div>
                    <div id="badge-balance" class="hidden">
                        <x-ui.status-badge status="balanced" label="✓ Balance — Siap Disimpan" />
                    </div>
                    <div id="badge-tidak-balance">
                        <x-ui.status-badge status="unbalanced" label="Isi kedua sisi hingga selisih = Rp 0" />
                    </div>
                </div>
            </x-slot:left>
        </x-ui.form-footer>

    </form>

    {{-- ===== Saldo Tersimpan ===== --}}
    @if($saldoTersimpan->isNotEmpty())
        <div class="mt-8">
            <x-ui.data-table
                title="Saldo Awal Tersimpan — {{ $tahun }}"
                subtitle="Posisi neraca pembuka yang sudah dicatat pada tahun buku {{ $tahun }}"
            >
                <x-slot:header>
                    <x-ui.status-badge
                        :status="$isBalance ? 'balanced' : 'unbalanced'"
                        :label="$isBalance ? '✓ Balance' : '✕ Tidak Balance'"
                    />
                </x-slot:header>

                <x-slot:head>
                    <tr>
                        <th class="px-4 py-3 text-left">Kode Akun</th>
                        <th class="px-4 py-3 text-left">Nama Rekening</th>
                        <th class="px-4 py-3 text-left">Kelompok</th>
                        <th class="px-4 py-3 text-right">Debet (Rp)</th>
                        <th class="px-4 py-3 text-right">Kredit (Rp)</th>
                    </tr>
                </x-slot:head>

                @foreach($saldoTersimpan as $baris)
                    <tr>
                        <td class="px-4 py-3 font-mono text-sm font-semibold text-merah-600">
                            {{ $baris->kode_anak }}
                        </td>
                        <td class="px-4 py-3 text-sm font-medium">
                            {{ $baris->nama_rekening }}
                        </td>
                        <td class="px-4 py-3 text-sm text-ink-700">{{ $baris->kelompok }}</td>
                        <td class="px-4 py-3 text-right font-mono text-sm tabular-nums">
                            {{ $baris->debet > 0 ? number_format($baris->debet, 0, ',', '.') : '—' }}
                        </td>
                        <td class="px-4 py-3 text-right font-mono text-sm tabular-nums">
                            {{ $baris->kredit > 0 ? number_format($baris->kredit, 0, ',', '.') : '—' }}
                        </td>
                    </tr>
                @endforeach

                <x-slot:foot>
                    <tr class="text-xs">
                        <td colspan="3" class="px-4 py-3 text-right uppercase tracking-wider text-ink-700">Total</td>
                        <td class="px-4 py-3 text-right font-mono tabular-nums {{ $isBalance ? 'text-sawah-600' : 'text-merah-600' }}">
                            {{ number_format($totalDebet, 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-3 text-right font-mono tabular-nums {{ $isBalance ? 'text-sawah-600' : 'text-merah-600' }}">
                            {{ number_format($totalKredit, 0, ',', '.') }}
                        </td>
                    </tr>
                </x-slot:foot>
            </x-ui.data-table>
        </div>
    @endif

    @endif {{-- end if idEntitas --}}

    <script>
    (function () {
        const optDebet = `@foreach($akunList->whereIn('posisi_normal', ['D'])->groupBy('kelompok') as $kel => $grup)<optgroup label="{{ $kel }}">@foreach($grup as $akun)<option value="{{ $akun->kode_anak }}">{{ $akun->kode_anak }} — {{ $akun->nama_rekening }}</option>@endforeach</optgroup>@endforeach`;
        const optKredit = `@foreach($akunList->whereIn('posisi_normal', ['K'])->groupBy('kelompok') as $kel => $grup)<optgroup label="{{ $kel }}">@foreach($grup as $akun)<option value="{{ $akun->kode_anak }}">{{ $akun->kode_anak }} — {{ $akun->nama_rekening }}</option>@endforeach</optgroup>@endforeach`;

        let idxD = 1, idxK = 1;
        const tbodyD = document.getElementById('tbody-debet');
        const tbodyK = document.getElementById('tbody-kredit');

        function formatRp(n) {
            return 'Rp ' + Math.round(Math.abs(n)).toLocaleString('id-ID');
        }

        window.hitungBalance = function () {
            let d = 0, k = 0;
            document.querySelectorAll('.baris-debet .input-nilai').forEach(el => d += parseFloat(el.value) || 0);
            document.querySelectorAll('.baris-kredit .input-nilai').forEach(el => k += parseFloat(el.value) || 0);

            document.getElementById('total-debet').textContent  = formatRp(d);
            document.getElementById('total-kredit').textContent = formatRp(k);

            const sel = d - k;
            const selEl = document.getElementById('selisih');
            selEl.textContent = (sel >= 0 ? '+' : '−') + 'Rp ' + Math.round(Math.abs(sel)).toLocaleString('id-ID');

            const balanced = Math.abs(sel) < 1 && (d > 0 || k > 0);
            document.getElementById('badge-balance').classList.toggle('hidden', !balanced);
            document.getElementById('badge-tidak-balance').classList.toggle('hidden', balanced);
            selEl.className = balanced
                ? 'font-mono font-bold tabular-nums text-sawah-600'
                : 'font-mono font-bold tabular-nums text-merah-600';
        };

        const akunAsetSusut = ['1211', '1214', '1216'];

        window.sinkronOpsiAset = function (selectEl) {
            const baris = selectEl.closest('.baris-debet');
            if (!baris) return;
            const panel = baris.querySelector('.opsi-aset-tetap');
            if (!panel) return;
            const tampil = akunAsetSusut.includes(selectEl.value);
            panel.classList.toggle('hidden', !tampil);
            panel.classList.toggle('flex', tampil);
        };

        function buatBarisDebet(i) {
            const div = document.createElement('div');
            div.className = 'baris-debet space-y-1.5';
            div.dataset.index = i;
            div.innerHTML = `
                <div class="flex items-center gap-2">
                    <input type="hidden" name="baris[d${i}][posisi]" value="D">
                    <select name="baris[d${i}][kode_anak]"
                            class="select-debet flex-1 rounded-lg border border-paper-300 bg-paper-50 px-2.5 py-2 text-sm text-ink-900 focus:border-sawah-500 focus:bg-white focus:outline-none"
                            onchange="sinkronOpsiAset(this); hitungBalance()">
                        <option value="">— Pilih akun Aset —</option>
                        ${optDebet}
                    </select>
                    <input type="number" name="baris[d${i}][nilai]" value="0" min="0" step="1"
                           class="input-nilai w-36 rounded-lg border border-paper-300 bg-paper-50 px-2.5 py-2 text-right font-mono text-sm tabular-nums text-ink-900 focus:border-sawah-500 focus:bg-white focus:outline-none"
                           oninput="hitungBalance()">
                    <button type="button" onclick="hapusBaris(this,'debet')"
                            class="rounded-md px-1.5 py-1 text-sm font-bold text-merah-500 transition hover:bg-merah-50 hover:text-merah-600" title="Hapus">✕</button>
                </div>
                <div class="opsi-aset-tetap hidden flex-wrap items-center gap-2 rounded-lg border border-sawah-500/30 bg-sawah-100/40 px-2.5 py-1.5 text-xs text-ink-700">
                    <span class="font-semibold text-sawah-600">Aset Tetap (otomatis masuk Kartu Aset):</span>
                    <label class="inline-flex items-center gap-1">
                        <span>Umur (bln)</span>
                        <input type="number" name="baris[d${i}][umur_bulan]" min="0" step="1" placeholder="opsional"
                               class="input-umur w-20 rounded border border-paper-300 bg-white px-2 py-1 text-right font-mono text-xs text-ink-900 focus:border-sawah-500 focus:outline-none">
                    </label>
                    <label class="inline-flex items-center gap-1">
                        <span>Residu (Rp)</span>
                        <input type="number" name="baris[d${i}][nilai_residu]" min="0" step="1" placeholder="0"
                               class="input-residu w-24 rounded border border-paper-300 bg-white px-2 py-1 text-right font-mono text-xs text-ink-900 focus:border-sawah-500 focus:outline-none">
                    </label>
                </div>`;
            return div;
        }

        function buatBarisKredit(i) {
            const div = document.createElement('div');
            div.className = 'baris-kredit flex items-center gap-2';
            div.dataset.index = i;
            div.innerHTML = `
                <input type="hidden" name="baris[k${i}][posisi]" value="K">
                <select name="baris[k${i}][kode_anak]"
                        class="select-kredit flex-1 rounded-lg border border-paper-300 bg-paper-50 px-2.5 py-2 text-sm text-ink-900 focus:border-padi-500 focus:bg-white focus:outline-none"
                        onchange="hitungBalance()">
                    <option value="">— Pilih akun Modal/Kewajiban —</option>
                    ${optKredit}
                </select>
                <input type="number" name="baris[k${i}][nilai]" value="0" min="0" step="1"
                       class="input-nilai w-36 rounded-lg border border-paper-300 bg-paper-50 px-2.5 py-2 text-right font-mono text-sm tabular-nums text-ink-900 focus:border-padi-500 focus:bg-white focus:outline-none"
                       oninput="hitungBalance()">
                <button type="button" onclick="hapusBaris(this,'kredit')"
                        class="rounded-md px-1.5 py-1 text-sm font-bold text-merah-500 transition hover:bg-merah-50 hover:text-merah-600" title="Hapus">✕</button>`;
            return div;
        }

        document.getElementById('btn-tambah-debet')?.addEventListener('click', () => {
            tbodyD.appendChild(buatBarisDebet(idxD++));
        });

        document.getElementById('btn-tambah-kredit')?.addEventListener('click', () => {
            tbodyK.appendChild(buatBarisKredit(idxK++));
        });

        window.hapusBaris = function (btn, sisi) {
            const container = sisi === 'debet' ? tbodyD : tbodyK;
            const selector = sisi === 'debet' ? '.baris-debet' : '.baris-kredit';
            const rows = container.querySelectorAll(selector);
            const rowEl = btn.closest(selector);
            if (rows.length <= 1) {
                rowEl.querySelector('.input-nilai').value = 0;
                const sel = rowEl.querySelector('select');
                sel.value = '';
                if (sisi === 'debet') sinkronOpsiAset(sel);
            } else {
                rowEl.remove();
            }
            hitungBalance();
        };

        if (tbodyD && tbodyK) hitungBalance();
    })();
    </script>

</x-layouts.akuntansi>
