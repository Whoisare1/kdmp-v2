<x-layouts.akuntansi :title="$title">

    {{-- ===== Header Banner Gelap ===== --}}
    <x-ui.page-banner
        :title="$title"
        eyebrow="Akuntansi · Bagan Akun (COA)"
        :subtitle="'Entitas Aktif: ' . ($entitas?->nama_entitas ?? 'Mode Global (Semua Entitas)') . ' — Struktur kode dan nama akun baku KDMP dengan kustomisasi akun Bank per entitas.'"
        :count="number_format($items->count(), 0, ',', '.') . ' rekening'"
    >
        <x-slot:actions>
            <a href="{{ route('master.kas-bank.index') }}"
               class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-ink-700 bg-ink-800 px-3.5 py-2 text-sm font-medium text-paper-100 transition-colors hover:bg-ink-700 hover:text-white">
                <span>Kelola Kas &amp; Bank Entitas &rarr;</span>
            </a>
        </x-slot:actions>
    </x-ui.page-banner>

    {{-- ===== Banner Informasi Template Baku ===== --}}
    <div class="mb-5 rounded-xl border border-padi-500/50 border-l-4 border-l-padi-500 bg-padi-100/80 px-4 py-3">
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.status-badge variant="warning" label="TEMPLATE BAKU KDMP" :dot="false" />
            <span class="text-sm text-ink-900">
                Khusus akun kelompok <strong>Bank (11121–11123)</strong>, setiap entitas dapat menyesuaikan <strong>Nama Bank &amp; No. Rekening</strong> masing-masing tanpa memengaruhi entitas lain.
            </span>
        </div>
    </div>

    {{-- ===== Pencarian ===== --}}
    <x-ui.filter-bar
        :action="route('master.coa.index')"
        :resetUrl="request('q') ? route('master.coa.index') : null"
        submitLabel="Cari"
        columns="grid-cols-1 sm:grid-cols-3"
    >
        <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-bold uppercase tracking-wider text-ink-700">Cari Rekening</label>
            <input
                name="q"
                value="{{ request('q') }}"
                placeholder="Cari kode atau nama rekening..."
                class="w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none"
            >
        </div>
    </x-ui.filter-bar>

    {{-- ===== Tabel COA ===== --}}
    @php
        $coaEmptyMessage = request('q')
            ? 'Tidak ada rekening yang cocok dengan pencarian "' . request('q') . '".'
            : 'Belum ada data Chart of Accounts (COA).';
    @endphp
    <x-ui.data-table
        title="Daftar Rekening (Chart of Accounts)"
        subtitle="Hierarki akun header dan akun transaksi siap pakai"
        :empty="$items->isEmpty()"
        :emptyMessage="$coaEmptyMessage"
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3 text-left">Kode Rekening</th>
                <th class="px-4 py-3 text-left">Nama Rekening</th>
                <th class="px-4 py-3 text-left">Kelompok</th>
                <th class="px-4 py-3 text-left">Tipe</th>
                <th class="px-4 py-3 text-left">Saldo Normal</th>
                <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
        </x-slot:head>

        @foreach($items as $item)
            <tr class="{{ $item->is_transaction === 'F' ? 'bg-paper-50 font-semibold' : ($item->is_bank_editable ? 'bg-sawah-100/30' : '') }}">
                <td class="px-4 py-3 font-mono text-sm {{ $item->is_transaction === 'F' ? 'font-bold text-ink-900' : 'font-semibold text-merah-600' }}">
                    {{ $item->kode_anak }}
                </td>
                <td class="px-4 py-3 text-sm {{ $item->is_transaction === 'F' ? 'font-bold text-ink-900' : 'font-medium text-ink-900' }}"
                    style="padding-left: {{ ($item->level - 1) * 1.5 + 1 }}rem;">
                    <div class="flex flex-wrap items-center gap-2">
                        <span>{{ $item->nama_tampil }}</span>

                        @if($item->is_bank_editable)
                            @if($item->nama_tampil !== $item->nama_template)
                                <span class="rounded bg-paper-50 px-1.5 py-0.5 font-mono text-sm font-normal text-ink-600">
                                    Template: {{ $item->nama_template }}
                                </span>
                            @endif
                            @if($item->no_rekening_entitas)
                                <span class="rounded bg-sawah-100 px-2 py-0.5 font-mono text-sm font-normal text-sawah-600">
                                    Rek: {{ $item->no_rekening_entitas }}
                                </span>
                            @endif
                        @endif
                    </div>
                </td>
                <td class="px-4 py-3 text-sm text-ink-700">{{ $item->kelompok }}</td>
                <td class="px-4 py-3">
                    @if($item->is_transaction === 'F')
                        <x-ui.status-badge variant="neutral" label="Header" :dot="false" />
                    @else
                        <x-ui.status-badge variant="success" label="Transaksi" :dot="false" />
                    @endif
                </td>
                <td class="px-4 py-3">
                    @if($item->posisi_normal === 'D')
                        <x-ui.status-badge variant="info" label="Debet" :dot="false" />
                    @elseif($item->posisi_normal === 'K')
                        <x-ui.status-badge variant="warning" label="Kredit" :dot="false" />
                    @endif
                </td>
                <td class="px-4 py-3 text-right">
                    <div class="inline-flex items-center justify-end gap-1.5">
                        @if($item->is_transaction === 'T')
                            <a href="{{ route('akuntansi.laporan.buku-besar', ['kode_anak' => $item->kode_anak]) }}"
                               class="inline-flex items-center rounded-md bg-merah-50 px-2.5 py-1 text-sm font-semibold text-merah-600 transition-colors hover:opacity-80">
                                Buku Besar
                            </a>
                        @endif
                        @if($item->is_bank_editable)
                            @if($idEntitas)
                                <button type="button"
                                        onclick="openEditBankModal('{{ $item->kode_anak }}', '{{ addslashes($item->nama_template) }}', '{{ addslashes($item->nama_tampil) }}', '{{ addslashes((string) $item->no_rekening_entitas) }}')"
                                        class="inline-flex items-center gap-1 rounded-md bg-padi-100 px-2.5 py-1 text-sm font-semibold text-padi-600 transition-colors hover:bg-padi-500 hover:text-ink-950">
                                    ✎ Ubah Bank
                                </button>
                            @else
                                <span class="text-sm text-ink-700">Pilih entitas untuk edit</span>
                            @endif
                        @elseif($item->is_transaction === 'F')
                            <span class="font-mono text-sm text-ink-600">Terkunci (Baku)</span>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.data-table>

    {{-- Modal Ubah Nama Bank per Entitas (BizBooks Windowed Modal Style) --}}
    @if($idEntitas)
        <div id="modal-edit-bank" class="fixed inset-0 z-50 hidden items-center justify-center bg-ink-950/70 p-4 backdrop-blur-xs">
            <div class="w-full max-w-md overflow-hidden rounded-xl border border-paper-300 bg-white shadow-2xl">
                <div class="flex items-center justify-between bg-ink-900 px-5 py-3.5 text-white">
                    <div>
                        <h3 class="text-sm font-bold">Ubah Nama Akun Bank Entitas</h3>
                        <p class="text-xs text-paper-200">Entitas: <strong>{{ $entitas?->nama_entitas }}</strong></p>
                    </div>
                    <button type="button" onclick="closeEditBankModal()" class="rounded-lg p-1 text-paper-200 hover:bg-white/10 hover:text-white">✕</button>
                </div>

                <form id="form-edit-bank" method="POST" class="space-y-4 p-5">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-ink-700">Kode Akun COA</label>
                            <input type="text" id="bank-kode-akun" readonly
                                   class="mt-1 w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm font-bold text-ink-900">
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-ink-700">Template Dasar</label>
                            <input type="text" id="bank-nama-template" readonly
                                   class="mt-1 w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-700">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-ink-700">Nama Bank untuk Entitas Ini <span class="text-merah-500">*</span></label>
                        <input type="text" name="nama_bank" id="bank-nama-input" required maxlength="100"
                               placeholder="Contoh: Bank BRI Unit Desa / Bank BJB Syariah"
                               class="mt-1 w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                        <p class="mt-1 text-sm text-ink-700">
                            Perubahan nama ini hanya berlaku untuk <strong>{{ $entitas?->nama_entitas }}</strong> dan tersinkron dengan menu Kas &amp; Bank.
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-ink-700">Nomor Rekening (Opsional)</label>
                        <input type="text" name="no_rekening" id="bank-norek-input" maxlength="50"
                               placeholder="Contoh: 4123-01-002918-53-1"
                               class="mt-1 w-full rounded-lg border border-paper-300 bg-paper-50 px-3 py-2 font-mono text-sm text-ink-900 focus:border-merah-500 focus:bg-white focus:outline-none">
                    </div>

                    <div class="flex items-center justify-end gap-2 border-t border-paper-300 pt-3.5">
                        <button type="button" onclick="closeEditBankModal()"
                                class="rounded-lg border border-paper-300 bg-white px-4 py-2 text-sm font-semibold text-ink-700 hover:bg-paper-50">
                            Batal
                        </button>
                        <button type="submit"
                                class="rounded-lg bg-merah-500 px-5 py-2 text-sm font-semibold text-white transition-colors hover:bg-merah-600">
                            Simpan Nama Bank
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openEditBankModal(kodeAkun, namaTemplate, namaTampil, noRekening) {
                const modal = document.getElementById('modal-edit-bank');
                const form = document.getElementById('form-edit-bank');
                form.action = "{{ url('master/coa') }}/" + encodeURIComponent(kodeAkun);
                document.getElementById('bank-kode-akun').value = kodeAkun;
                document.getElementById('bank-nama-template').value = namaTemplate;
                document.getElementById('bank-nama-input').value = namaTampil;
                document.getElementById('bank-norek-input').value = noRekening || '';
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }

            function closeEditBankModal() {
                const modal = document.getElementById('modal-edit-bank');
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        </script>
    @endif

</x-layouts.akuntansi>
