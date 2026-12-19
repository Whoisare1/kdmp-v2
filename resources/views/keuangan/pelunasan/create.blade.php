<x-layouts.akuntansi :title="request('jenis') === 'bayar_hutang' ? 'Pelunasan Hutang' : (request('jenis') === 'terima_piutang' ? 'Pelunasan Piutang' : 'Catat Pelunasan')" :showQuickNav="false">
    @php($isPelunasanHutang = request('jenis') === 'bayar_hutang')

    <div class="mx-auto max-w-5xl">

        {{-- ===== Header Banner Gelap ===== --}}
        <x-ui.page-banner
            :title="request('jenis') === 'bayar_hutang' ? 'Pelunasan Hutang' : (request('jenis') === 'terima_piutang' ? 'Pelunasan Piutang' : 'Catat Pelunasan')"
            :eyebrow="request('jenis') === 'bayar_hutang' ? 'Pembelian · Pelunasan Hutang' : (request('jenis') === 'terima_piutang' ? 'Penjualan · Pelunasan Piutang' : 'Buku Keuangan · Form Pelunasan')"
            :subtitle="request('jenis') === 'bayar_hutang' ? 'Catat pembayaran hutang kepada pemasok.' : (request('jenis') === 'terima_piutang' ? 'Catat penerimaan pembayaran piutang dari pembeli atau anggota.' : 'Penerimaan pembayaran piutang dari pembeli/anggota atau pembayaran hutang ke supplier dengan alokasi tagihan otomatis.')"
        >
            <x-slot:actions>
                @if(Route::has('penjualan.pos'))
                    <a href="{{ route('penjualan.pos') }}"
                       class="inline-flex items-center gap-1.5 rounded-lg border border-ink-700 bg-ink-800 px-3 py-2 text-sm font-medium text-paper-100 transition-colors hover:bg-ink-700 hover:text-white">
                        &larr; Kasir (POS)
                    </a>
                @endif
                <a href="{{ route('keuangan.pelunasan.index', request()->only('jenis')) }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-ink-700 bg-ink-800 px-3 py-2 text-sm font-medium text-paper-100 transition-colors hover:bg-ink-700 hover:text-white">
                    Riwayat Pelunasan
                </a>
            </x-slot:actions>
        </x-ui.page-banner>

        @if ($errors->any())
            <div class="mb-5 rounded-xl border border-l-4 p-4 text-sm {{ $isPelunasanHutang ? 'border-emerald-300 border-l-emerald-600 bg-emerald-50 text-emerald-700' : 'border-merah-400 border-l-merah-500 bg-merah-50 text-merah-600' }}">
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('keuangan.pelunasan.store') }}" id="form-pelunasan">
            @csrf
            @idempotency

            {{-- BAGIAN 1: Header Transaksi --}}
            <div class="mb-5 rounded-xl border border-paper-300 bg-white p-5 shadow-xs sm:p-6">
                <x-ui.section-header
                    title="Informasi Transaksi"
                    :subtitle="request('jenis') === 'bayar_hutang' ? 'Isi pembayaran hutang kepada pemasok dan rekening kas/bank.' : (request('jenis') === 'terima_piutang' ? 'Isi penerimaan pelunasan piutang dan rekening kas/bank.' : 'Pilih jenis pelunasan, pihak terkait, dan rekening kas/bank.')"
                />

                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">

                    {{-- Jenis hanya dipilih dari halaman umum Akuntansi. Di Pembelian/Penjualan jenis sudah ditentukan. --}}
                    <div>
                        <label for="jenis" class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">
                            {{ request('jenis') === 'bayar_hutang' ? 'Jenis Pelunasan' : (request('jenis') === 'terima_piutang' ? 'Jenis Pelunasan' : 'Jenis Transaksi') }} <span class="{{ $isPelunasanHutang ? 'text-emerald-600' : 'text-merah-500' }}">*</span>
                        </label>
                        @if (in_array(request('jenis'), ['bayar_hutang', 'terima_piutang'], true))
                            <input type="hidden" id="jenis" name="jenis" value="{{ request('jenis') }}">
                            <div class="rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900">
                                {{ request('jenis') === 'bayar_hutang' ? 'Pelunasan Hutang' : 'Pelunasan Piutang' }}
                            </div>
                        @else
                        <select
                            id="jenis"
                            name="jenis"
                            required
                            class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 {{ $isPelunasanHutang ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:bg-white focus:outline-none @error('jenis') {{ $isPelunasanHutang ? 'border-emerald-600' : 'border-merah-500' }} @enderror"
                        >
                            <option value="">— Pilih jenis —</option>
                            @if (request('jenis') !== 'bayar_hutang')
                                <option value="terima_piutang" @selected(old('jenis', request('jenis')) === 'terima_piutang')>
                                    Terima Pelunasan Piutang (dari Anggota/Pembeli)
                                </option>
                            @endif
                            @if (request('jenis') !== 'terima_piutang')
                                <option value="bayar_hutang" @selected(old('jenis', request('jenis')) === 'bayar_hutang')>
                                    Bayar Hutang ke Supplier
                                </option>
                            @endif
                        </select>
                        @endif
                    </div>

                    {{-- Tanggal --}}
                    <div>
                        <label for="tanggal" class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">
                            Tanggal <span class="{{ $isPelunasanHutang ? 'text-emerald-600' : 'text-merah-500' }}">*</span>
                        </label>
                        <input
                            type="date"
                            id="tanggal"
                            name="tanggal"
                            value="{{ old('tanggal', date('Y-m-d')) }}"
                            required
                            class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm tabular-nums text-ink-900 {{ $isPelunasanHutang ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:bg-white focus:outline-none @error('tanggal') {{ $isPelunasanHutang ? 'border-emerald-600' : 'border-merah-500' }} @enderror"
                        >
                    </div>

                    {{-- Pihak --}}
                    <div>
                        <label for="id_pihak" class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">
                            Pihak <span class="{{ $isPelunasanHutang ? 'text-emerald-600' : 'text-merah-500' }}">*</span>
                        </label>
                        <select
                            id="id_pihak"
                            name="id_pihak"
                            required
                            class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 {{ $isPelunasanHutang ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:bg-white focus:outline-none @error('id_pihak') {{ $isPelunasanHutang ? 'border-emerald-600' : 'border-merah-500' }} @enderror"
                        >
                            <option value="">— Pilih pihak —</option>
                            @foreach ($pihaks as $pihak)
                                <option value="{{ $pihak->id_pihak }}" @selected(old('id_pihak', request('id_pihak')) == $pihak->id_pihak)>
                                    {{ $pihak->nama }}
                                    @if($pihak->jenis_pihak) ({{ $pihak->jenis_pihak }}) @endif
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-sm text-ink-700">
                            @if (request('jenis') === 'bayar_hutang')
                                Pilih pemasok yang memiliki hutang terbuka untuk dibayar.
                            @elseif (request('jenis') === 'terima_piutang')
                                Pilih pembeli atau anggota yang memiliki piutang terbuka untuk dilunasi.
                            @else
                                Pilih jenis dan pihak terkait untuk menampilkan tagihan terbuka.
                            @endif
                        </p>
                    </div>

                    {{-- Kas/Bank --}}
                    <div>
                        <label for="id_kas_bank" class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">
                            {{ request('jenis') === 'terima_piutang' ? 'Rekening Penerima (Kas / Bank)' : 'Kas / Bank Pembayaran' }}
                            <span class="{{ $isPelunasanHutang ? 'text-emerald-600' : 'text-merah-500' }}">*</span>
                        </label>
                        <select
                            id="id_kas_bank"
                            name="id_kas_bank"
                            required
                            class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 {{ $isPelunasanHutang ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:bg-white focus:outline-none @error('id_kas_bank') {{ $isPelunasanHutang ? 'border-emerald-600' : 'border-merah-500' }} @enderror"
                        >
                            <option value="">— Pilih kas/bank —</option>
                            @foreach ($kasBanks as $kas)
                                <option value="{{ $kas->id_kas_bank }}" data-jenis="{{ $kas->jenis }}" @selected(old('id_kas_bank') == $kas->id_kas_bank)>
                                    {{ $kas->nama }}{{ $kas->jenis === 'bank' && $kas->no_rekening ? ' · '.$kas->no_rekening : '' }}
                                </option>
                            @endforeach
                        </select>
                        @if (request('jenis') === 'terima_piutang')
                            <p class="mt-1 text-xs text-ink-600">Pilih rekening koperasi yang menerima pembayaran. Detail rekening pengirim diisi terpisah di bawah jika pembayaran melalui bank.</p>
                        @endif
                    </div>

                    {{-- Rincian Transfer Bank --}}
                    <div id="rincian-transfer" class="hidden space-y-3 rounded-xl border border-paper-300 border-l-4 border-l-ink-700 bg-paper-100 p-4 sm:col-span-2">
                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-ink-900">Rincian Transfer Pelunasan</h3>
                            <p class="mt-1 text-sm text-ink-700">Catat rekening pengirim dan referensi pembayaran. Rekening penerima mengikuti bank yang dipilih di atas.</p>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="block text-xs">
                                <span class="mb-1 block font-semibold text-ink-900">Nama pengirim *</span>
                                <input name="transfer_pengirim_nama" value="{{ old('transfer_pengirim_nama') }}" maxlength="150" class="rincian-transfer-input w-full rounded-lg border border-paper-300 bg-white px-3 py-2 text-sm text-ink-900 {{ $isPelunasanHutang ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:outline-none">
                            </label>
                            <label class="block text-xs">
                                <span class="mb-1 block font-semibold text-ink-900">Bank pengirim *</span>
                                <input name="transfer_pengirim_bank" value="{{ old('transfer_pengirim_bank') }}" maxlength="100" class="rincian-transfer-input w-full rounded-lg border border-paper-300 bg-white px-3 py-2 text-sm text-ink-900 {{ $isPelunasanHutang ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:outline-none">
                            </label>
                            <label class="block text-xs">
                                <span class="mb-1 block font-semibold text-ink-900">Nomor rekening pengirim *</span>
                                <input name="transfer_pengirim_rekening" value="{{ old('transfer_pengirim_rekening') }}" maxlength="50" class="rincian-transfer-input w-full rounded-lg border border-paper-300 bg-white px-3 py-2 font-mono text-sm text-ink-900 {{ $isPelunasanHutang ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:outline-none">
                            </label>
                            <label class="block text-xs">
                                <span class="mb-1 block font-semibold text-ink-900">Nomor referensi transfer *</span>
                                <input name="transfer_no_referensi" value="{{ old('transfer_no_referensi') }}" maxlength="100" class="rincian-transfer-input w-full rounded-lg border border-paper-300 bg-white px-3 py-2 font-mono text-sm text-ink-900 {{ $isPelunasanHutang ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:outline-none">
                            </label>
                        </div>
                        <label class="flex items-start gap-2 text-sm font-medium text-ink-900">
                            <input id="transfer-dikonfirmasi" type="checkbox" name="transfer_dikonfirmasi" value="1" @checked(old('transfer_dikonfirmasi')) class="mt-0.5 rounded border-paper-300 {{ $isPelunasanHutang ? 'text-emerald-600 focus:ring-emerald-500' : 'text-merah-600 focus:ring-merah-500' }}">
                            <span>Saya telah memastikan dana masuk ke rekening penerima yang dipilih.</span>
                        </label>
                    </div>

                    {{-- Catatan --}}
                    <div class="sm:col-span-2">
                        <label for="catatan" class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">
                            Catatan (opsional)
                        </label>
                        <textarea
                            id="catatan"
                            name="catatan"
                            rows="2"
                            placeholder="Keterangan tambahan..."
                            class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 {{ $isPelunasanHutang ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:bg-white focus:outline-none"
                        >{{ old('catatan') }}</textarea>
                    </div>
                </div>
            </div>

            {{-- BAGIAN 2: Tagihan terbuka sesuai jenis pelunasan --}}
            <div class="mb-5 overflow-hidden rounded-xl border border-paper-300 bg-white shadow-xs">
                <div class="flex items-center justify-between border-b border-paper-300 px-5 py-3.5">
                    <h2 class="border-l-[3px] {{ request('jenis') === 'bayar_hutang' ? 'border-emerald-600' : 'border-merah-500' }} pl-2.5 text-sm font-bold text-ink-900" id="tabel-label">
                        {{ request('jenis') === 'bayar_hutang' ? 'Pilih Hutang yang Akan Dibayar' : (request('jenis') === 'terima_piutang' ? 'Pilih Piutang yang Akan Dilunasi' : 'Pilih Piutang atau Hutang yang Akan Dilunasi') }}
                    </h2>
                    <span id="loading-indicator" class="hidden font-mono text-sm {{ request('jenis') === 'bayar_hutang' ? 'text-emerald-700' : 'text-merah-600' }}">Memuat data…</span>
                </div>

                <div id="tabel-placeholder" class="px-6 py-10 text-center text-sm text-ink-600">
                    @if (request('jenis') === 'bayar_hutang')
                        Pilih <strong>pemasok</strong> di atas untuk menampilkan daftar hutang terbuka.
                    @elseif (request('jenis') === 'terima_piutang')
                        Pilih <strong>pembeli atau anggota</strong> di atas untuk menampilkan daftar piutang terbuka.
                    @else
                        Pilih <strong>jenis pelunasan</strong> dan <strong>pihak</strong> di atas untuk menampilkan tagihan terbuka.
                    @endif
                </div>

                <div id="tabel-wrapper" class="hidden custom-scrollbar overflow-x-auto">
                    <table class="min-w-full border-collapse text-left text-sm">
                        <thead class="border-b border-paper-300 bg-paper-50 text-xs font-bold uppercase tracking-wider text-ink-700">
                            <tr>
                                <th class="w-8 px-4 py-3">
                                    <input type="checkbox" id="check-all" class="rounded" title="Pilih semua">
                                </th>
                                <th class="px-4 py-3">Sumber</th>
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">Jatuh Tempo</th>
                                <th class="px-4 py-3 text-right">Nilai Awal (Rp)</th>
                                <th class="px-4 py-3 text-right">Sudah Dibayar (Rp)</th>
                                <th class="px-4 py-3 text-right">Sisa (Rp)</th>
                                <th class="px-4 py-3 text-right">Bayar Sekarang (Rp)</th>
                            </tr>
                        </thead>
                        <tbody id="tabel-body" class="divide-y divide-paper-200">
                            {{-- Diisi oleh JS --}}
                        </tbody>
                    </table>

                    <div id="tabel-kosong" class="hidden px-6 py-10 text-center text-sm text-ink-600">
                        {{ request('jenis') === 'bayar_hutang' ? 'Pemasok ini tidak memiliki hutang yang belum lunas.' : (request('jenis') === 'terima_piutang' ? 'Pihak ini tidak memiliki piutang yang belum lunas.' : 'Pihak ini tidak memiliki piutang atau hutang yang belum lunas.') }}
                    </div>
                </div>
            </div>

            {{-- BAGIAN 3: Sticky Footer Ringkasan & Submit --}}
            <div class="sticky bottom-0 z-20 flex flex-col gap-3 rounded-xl border border-paper-300 bg-paper-50/95 px-5 py-4 shadow-sm backdrop-blur-xs sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-ink-600">Total Pembayaran</p>
                    <p class="mt-0.5 font-mono text-xl font-bold tabular-nums {{ request('jenis') === 'bayar_hutang' ? 'text-emerald-700' : 'text-merah-600' }}" id="summary-total">Rp 0</p>
                </div>
                <div class="flex items-center justify-end gap-2">
                    <a href="{{ route('keuangan.pelunasan.index', request()->only('jenis')) }}"
                       class="rounded-lg border border-paper-300 bg-white px-4 py-2 text-sm font-semibold text-ink-700 hover:bg-paper-50">
                        Batal
                    </a>
                    <button
                        type="submit"
                        id="btn-submit"
                        disabled
                        class="rounded-lg px-5 py-2 text-sm font-semibold text-white shadow-xs transition-colors disabled:cursor-not-allowed disabled:opacity-40 {{ request('jenis') === 'bayar_hutang' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-merah-500 hover:bg-merah-600' }}"
                    >
                        Simpan &amp; Posting Jurnal
                    </button>
                </div>
            </div>

        </form>
    </div>

    <script>
    (function () {
        const elJenis    = document.getElementById('jenis');
        const elPihak    = document.getElementById('id_pihak');
        const elPlaceholder = document.getElementById('tabel-placeholder');
        const elWrapper  = document.getElementById('tabel-wrapper');
        const elBody     = document.getElementById('tabel-body');
        const elKosong   = document.getElementById('tabel-kosong');
        const elLoading  = document.getElementById('loading-indicator');
        const elTotal    = document.getElementById('summary-total');
        const elSubmit   = document.getElementById('btn-submit');
        const elCheckAll = document.getElementById('check-all');
        const elKasBank = document.getElementById('id_kas_bank');
        const elRincianTransfer = document.getElementById('rincian-transfer');
        const elRincianTransferInputs = document.querySelectorAll('.rincian-transfer-input');
        const elTransferDikonfirmasi = document.getElementById('transfer-dikonfirmasi');
        const elTabelLabel = document.getElementById('tabel-label');

        function syncRincianTransfer() {
            const selectedAccount = elKasBank.options[elKasBank.selectedIndex];
            const isBankReceipt = elJenis.value === 'terima_piutang'
                && selectedAccount?.dataset.jenis === 'bank';

            elRincianTransfer.classList.toggle('hidden', !isBankReceipt);
            elRincianTransferInputs.forEach(function (input) {
                input.required = isBankReceipt;
            });
            elTransferDikonfirmasi.required = isBankReceipt;
        }

        let rowData = [];

        function formatRp(num) {
            return 'Rp ' + num.toLocaleString('id-ID', { minimumFractionDigits: 2 });
        }

        function hitungTotal() {
            let total = 0;
            document.querySelectorAll('.input-nilai-bayar').forEach(function (inp) {
                const cb = inp.closest('tr').querySelector('.cb-baris');
                if (cb && cb.checked) {
                    total += parseFloat(inp.value) || 0;
                }
            });
            elTotal.textContent = formatRp(total);
            const adaCentang = document.querySelectorAll('.cb-baris:checked').length > 0;
            elSubmit.disabled = !adaCentang || total <= 0;
        }

        function renderTabel(data) {
            rowData = data;
            elBody.innerHTML = '';

            if (data.length === 0) {
                elWrapper.classList.remove('hidden');
                elKosong.classList.remove('hidden');
                elPlaceholder.classList.add('hidden');
                hitungTotal();
                return;
            }

            elKosong.classList.add('hidden');
            elWrapper.classList.remove('hidden');
            elPlaceholder.classList.add('hidden');

            data.forEach(function (row, idx) {
                const tr = document.createElement('tr');
                tr.className = 'hover:bg-paper-50';

                const inputName = row.type === 'piutang'
                    ? `detail[${idx}][id_piutang]`
                    : `detail[${idx}][id_hutang]`;

                const badgeWarna = row.status === 'belum_lunas'
                    ? @json(request('jenis') === 'bayar_hutang' ? 'bg-emerald-100 text-emerald-700' : 'bg-merah-100 text-merah-600')
                    : 'bg-padi-100 text-padi-600';

                tr.innerHTML = `
                    <td class="px-4 py-3">
                        <input type="checkbox" class="cb-baris rounded" data-idx="${idx}" data-sisa="${row.sisa}">
                        <input type="hidden" name="${inputName}" value="${row.id}" disabled>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <span class="rounded-full px-2 py-0.5 text-sm font-semibold ${badgeWarna}">${row.sumber_tipe}</span>
                        <span class="ml-1 font-mono text-sm text-ink-600">${row.kode_akun}</span>
                    </td>
                    <td class="px-4 py-3 font-mono text-sm text-ink-700">${row.tanggal}</td>
                    <td class="px-4 py-3 font-mono text-sm text-ink-700">${row.jatuh_tempo}</td>
                    <td class="px-4 py-3 text-right font-mono text-sm tabular-nums">${formatRp(row.nilai_awal)}</td>
                    <td class="px-4 py-3 text-right font-mono text-sm tabular-nums text-ink-700">${formatRp(row.nilai_terbayar)}</td>
                    <td class="px-4 py-3 text-right font-mono text-sm font-semibold tabular-nums">${formatRp(row.sisa)}</td>
                    <td class="px-4 py-3 text-right">
                        <input
                            type="number"
                            name="detail[${idx}][nilai_bayar]"
                            class="input-nilai-bayar w-36 rounded-lg border border-paper-300 bg-white px-2.5 py-1 text-right font-mono text-sm tabular-nums text-ink-900 {{ $isPelunasanHutang ? 'focus:border-emerald-600' : 'focus:border-merah-500' }} focus:outline-none disabled:bg-paper-50 disabled:text-ink-600"
                            min="0.01"
                            max="${row.sisa}"
                            step="0.01"
                            value="${row.sisa}"
                            disabled
                        >
                    </td>
                `;
                elBody.appendChild(tr);
            });

            document.querySelectorAll('.cb-baris').forEach(function (cb) {
                cb.addEventListener('change', function () {
                    const idx  = this.dataset.idx;
                    const sisa = parseFloat(this.dataset.sisa);
                    const inp  = document.querySelector(`input[name="detail[${idx}][nilai_bayar]"]`);
                    const idInput = this.closest('tr').querySelector('input[type="hidden"][name^="detail["]');
                    inp.disabled = !this.checked;
                    idInput.disabled = !this.checked;
                    if (this.checked && (!inp.value || parseFloat(inp.value) <= 0)) {
                        inp.value = sisa.toFixed(2);
                    }
                    hitungTotal();
                });
            });

            document.querySelectorAll('.input-nilai-bayar').forEach(function (inp) {
                inp.addEventListener('input', hitungTotal);
            });

            hitungTotal();
        }

        elCheckAll.addEventListener('change', function () {
            document.querySelectorAll('.cb-baris').forEach(function (cb) {
                if (cb.checked !== elCheckAll.checked) {
                    cb.checked = elCheckAll.checked;
                    cb.dispatchEvent(new Event('change'));
                }
            });
        });

        function loadTerbuka() {
            const jenis    = elJenis.value;
            const idPihak  = elPihak.value;

            if (!jenis || !idPihak) {
                elWrapper.classList.add('hidden');
                elPlaceholder.classList.remove('hidden');
                elPlaceholder.textContent = jenis === 'bayar_hutang'
                    ? 'Pilih pemasok di atas untuk menampilkan daftar hutang terbuka.'
                    : (jenis === 'terima_piutang'
                        ? 'Pilih pembeli atau anggota di atas untuk menampilkan daftar piutang terbuka.'
                        : 'Pilih jenis pelunasan dan pihak di atas untuk menampilkan tagihan terbuka.');
                hitungTotal();
                return;
            }

            elLoading.classList.remove('hidden');
            elWrapper.classList.add('hidden');
            elPlaceholder.classList.add('hidden');

            const url = `{{ route('keuangan.pelunasan.terbuka', ':pihak') }}`
                .replace(':pihak', idPihak) + `?jenis=${jenis}`;

            fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function (res) {
                if (!res.ok) throw new Error('Gagal memuat data.');
                return res.json();
            })
            .then(function (data) {
                elLoading.classList.add('hidden');
                renderTabel(data);
            })
            .catch(function (err) {
                elLoading.classList.add('hidden');
                elPlaceholder.classList.remove('hidden');
                elPlaceholder.textContent = 'Gagal memuat data: ' + err.message;
            });
        }

        elJenis.addEventListener('change', function () {
            elTabelLabel.textContent = elJenis.value === 'bayar_hutang'
                ? 'Pilih Hutang yang Akan Dibayar'
                : (elJenis.value === 'terima_piutang' ? 'Pilih Piutang yang Akan Dilunasi' : 'Pilih Piutang atau Hutang yang Akan Dilunasi');
            syncRincianTransfer();
            loadTerbuka();
        });
        elPihak.addEventListener('change', loadTerbuka);
        elKasBank.addEventListener('change', syncRincianTransfer);
        syncRincianTransfer();
        if (elJenis.value && elPihak.value) {
            loadTerbuka();
        }
    })();
    </script>

</x-layouts.akuntansi>
