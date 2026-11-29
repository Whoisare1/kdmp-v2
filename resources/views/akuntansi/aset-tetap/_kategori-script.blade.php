<script>
    (function () {
        const kat = document.getElementById('kategori_aset');
        const umur = document.getElementById('umur_bulan');
        const hint = document.getElementById('tanah_hint');
        const wrapAkum = document.getElementById('wrap_akun_akum');
        const wrapBiaya = document.getElementById('wrap_akun_biaya');
        const asetSelect = document.querySelector('select[name="kode_akun_aset"]');
        const akum = document.getElementById('kode_akun_akum');
        const biaya = document.getElementById('kode_akun_biaya');

        // Pemetaan default COA V2 per kategori aset (hanya diterapkan jika opsi tersedia)
        const defaultCoaV2 = {
            gedung:    { aset: '1211', akum: '1212', biaya: '551' },
            tanah:     { aset: '1213', akum: '',     biaya: '' },
            peralatan: { aset: '1214', akum: '1215', biaya: '552' },
            kendaraan: { aset: '1216', akum: '1217', biaya: '553' },
        };

        function pilihJikaAda(selectEl, value) {
            if (!selectEl) return;
            if (value === '') {
                selectEl.value = '';
                return;
            }
            const ada = Array.from(selectEl.options).some((opt) => opt.value === value);
            if (ada) selectEl.value = value;
        }

        function syncTanah(terapkanDefault) {
            const val = kat ? kat.value : '';
            const isTanah = val === 'tanah';
            if (umur) {
                umur.readOnly = isTanah;
                umur.required = !isTanah;
                umur.min = isTanah ? '0' : '1';
                if (isTanah) {
                    umur.value = 0;
                } else if (Number(umur.value) <= 0) {
                    umur.value = '';
                    umur.placeholder = 'Isi umur ekonomis (bln)';
                }
            }
            if (hint) hint.classList.toggle('hidden', !isTanah);
            if (wrapAkum) wrapAkum.classList.toggle('opacity-50', isTanah);
            if (wrapBiaya) wrapBiaya.classList.toggle('opacity-50', isTanah);
            if (akum) {
                akum.required = !isTanah;
                if (isTanah) akum.value = '';
            }
            if (biaya) {
                biaya.required = !isTanah;
                if (isTanah) biaya.value = '';
            }

            const preset = defaultCoaV2[val];
            if (preset && terapkanDefault) {
                pilihJikaAda(asetSelect, preset.aset);
                pilihJikaAda(akum, preset.akum);
                pilihJikaAda(biaya, preset.biaya);
            }
        }

        if (kat) {
            kat.addEventListener('change', () => syncTanah(true));
            const semuaKosong = (!asetSelect || !asetSelect.value) && (!akum || !akum.value) && (!biaya || !biaya.value);
            syncTanah(semuaKosong);
        }
    })();
</script>

