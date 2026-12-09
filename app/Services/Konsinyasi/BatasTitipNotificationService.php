<?php

namespace App\Services\Konsinyasi;

use App\Models\Konsinyasi\PengirimanKonsinyasi;
use App\Models\Pengguna;
use App\Notifications\AppNotification;
use Illuminate\Support\Facades\DB;

class BatasTitipNotificationService
{
    public const HARI_PERINGATAN = 30;

    public function kirimNotifikasiBatasTitip(): array
    {
        $hariIni = now()->startOfDay();
        $batasSegera = $hariIni->copy()->addDays(self::HARI_PERINGATAN)->toDateString();

        $kirimanMendekati = PengirimanKonsinyasi::query()
            ->with(['koperasiPemilik', 'pihakPemilik', 'koperasiPenerima'])
            ->withSum('stokKonsinyasi as qty_sisa_total', 'qty_sisa')
            ->where('status_posting', 'T')
            ->whereNotNull('tgl_batas_titip')
            ->whereDate('tgl_batas_titip', '<=', $batasSegera)
            ->whereHas('stokKonsinyasi', fn ($query) => $query->where('qty_sisa', '>', 0))
            ->orderBy('tgl_batas_titip')
            ->get();

        if ($kirimanMendekati->isEmpty()) {
            return ['lewat' => 0, 'mendekati' => 0];
        }

        $entitasIds = $kirimanMendekati->pluck('id_entitas_penerima')
            ->merge($kirimanMendekati->pluck('id_entitas_pemilik'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $penerimaPerEntitas = Pengguna::query()
            ->whereIn('id_entitas', $entitasIds)
            ->where('is_active', true)
            ->whereHas('peran', fn ($query) => $query->whereIn('kode', ['admin_gudang', 'manajer']))
            ->get()
            ->groupBy('id_entitas');

        $sudahDikirim = DB::table('notifications')
            ->whereNull('read_at')
            ->where('created_at', '>=', now()->subHours(24))
            ->whereIn(DB::raw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.type'))"), [
                'konsinyasi_lewat_batas_titip',
                'konsinyasi_mendekati_batas_titip',
            ])
            ->select([
                'notifiable_id',
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.type')) AS notif_type"),
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.id_kiriman')) AS id_kiriman"),
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.id_entitas')) AS id_entitas"),
            ])
            ->get()
            ->map(fn ($row) => "{$row->notifiable_id}_{$row->notif_type}_{$row->id_kiriman}_{$row->id_entitas}")
            ->flip();

        $jumlahLewat = 0;
        $jumlahMendekati = 0;

        foreach ($kirimanMendekati as $kiriman) {
            $batasTitip = $kiriman->tgl_batas_titip->copy()->startOfDay();
            $sudahLewat = $batasTitip->lt($hariIni);
            $type = $sudahLewat ? 'konsinyasi_lewat_batas_titip' : 'konsinyasi_mendekati_batas_titip';

            $qtySisa = rtrim(rtrim(number_format((float) ($kiriman->qty_sisa_total ?? 0), 4, ',', '.'), '0'), ',');
            $tglFormatted = $batasTitip->format('d M Y');
            $namaPemilik = $kiriman->jenis_pemilik === 'pihak'
                ? ($kiriman->pihakPemilik?->nama ?? 'Penitip')
                : ($kiriman->koperasiPemilik?->nama_entitas ?? 'Desa pemilik');
            $namaPenerima = $kiriman->koperasiPenerima?->nama_entitas ?? 'Desa penerima';

            if ($sudahLewat) {
                $title = "Melewati Batas Titip: {$kiriman->kode_kiriman}";
                $message = "Titipan {$kiriman->kode_kiriman} ({$namaPemilik} → {$namaPenerima}) melewati batas titip {$tglFormatted} dengan sisa stok {$qtySisa}.";
            } else {
                $sisaHari = (int) $hariIni->diffInDays($batasTitip);
                $keteranganHari = $sisaHari === 0 ? 'hari ini' : "dalam {$sisaHari} hari";
                $title = "Batas Titip Konsinyasi: {$kiriman->kode_kiriman}";
                $message = "Titipan {$kiriman->kode_kiriman} ({$namaPemilik} → {$namaPenerima}) mencapai batas titip {$keteranganHari} ({$tglFormatted}) dengan sisa stok {$qtySisa}.";
            }

            $targetEntitas = array_values(array_unique(array_filter([
                (int) $kiriman->id_entitas_penerima,
                $kiriman->jenis_pemilik === 'entitas' && $kiriman->id_entitas_pemilik
                    ? (int) $kiriman->id_entitas_pemilik
                    : null,
            ])));

            $url = route('konsinyasi.pengiriman.show', $kiriman->id_kiriman);

            foreach ($targetEntitas as $entitasId) {
                $penerima = $penerimaPerEntitas->get($entitasId, collect());
                if ($penerima->isEmpty()) {
                    continue;
                }

                $notifikasi = new AppNotification(
                    title: $title,
                    message: $message,
                    url: $url,
                    data: [
                        'type' => $type,
                        'sumber' => 'konsinyasi_batas_titip',
                        'id_entitas' => $entitasId,
                        'id_kiriman' => (int) $kiriman->id_kiriman,
                        'tgl_batas_titip' => $batasTitip->toDateString(),
                    ],
                );

                foreach ($penerima as $pengguna) {
                    $kunci = "{$pengguna->id}_{$type}_{$kiriman->id_kiriman}_{$entitasId}";
                    if (isset($sudahDikirim[$kunci])) {
                        continue;
                    }

                    $pengguna->notify($notifikasi);
                    $sudahDikirim[$kunci] = true;

                    if ($sudahLewat) {
                        $jumlahLewat++;
                    } else {
                        $jumlahMendekati++;
                    }
                }
            }
        }

        return [
            'lewat' => $jumlahLewat,
            'mendekati' => $jumlahMendekati,
        ];
    }
}
