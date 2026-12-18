<?php

namespace App\Services\Gudang;

use App\Models\Pengguna;
use App\Notifications\AppNotification;
use Illuminate\Support\Facades\DB;

class StokMinimumNotificationService
{
    public function kirimKePerencanaan(
        int $entitasId,
        int $barangId,
        string $namaBarang,
        string $kodeSatuan,
        string $qtyTersedia,
        string $stokMinimum,
        ?string $stokMaksimum,
    ): int {
        $qtySaran = null;
        if ($stokMaksimum !== null && bccomp($stokMaksimum, '0', 4) > 0) {
            $qtySaran = bccomp($stokMaksimum, $qtyTersedia, 4) > 0
                ? bcsub($stokMaksimum, $qtyTersedia, 4)
                : '0.0000';
        }

        $pesanSaran = match (true) {
            $stokMaksimum === null || bccomp($stokMaksimum, '0', 4) <= 0 =>
                'Stok maksimum belum diatur; Perencanaan perlu menentukan jumlah pemenuhan.',
            bccomp($stokMaksimum, $qtyTersedia, 4) <= 0 =>
                'Stok maksimum tidak lebih tinggi dari stok tersedia; Perencanaan perlu meninjau jumlah kebutuhan.',
            default => 'Saran pemenuhan sampai stok maksimum: '.$this->formatQty($qtySaran ?? '0.0000').' '.$kodeSatuan.'.',
        };

        $notifikasi = new AppNotification(
            title: "Perlu tinjauan pengadaan: {$namaBarang}",
            message: "Stok tersedia {$this->formatQty($qtyTersedia)} {$kodeSatuan}, batas minimum {$this->formatQty($stokMinimum)} {$kodeSatuan}. {$pesanSaran}",
            url: route('perencanaan.rekomendasi-pengadaan.index', [], false),
            data: [
                'type' => 'pengadaan_stok_minimum',
                'sumber' => 'gudang_stok_minimum',
                'id_entitas' => $entitasId,
                'id_barang' => $barangId,
                'qty_tersedia' => $qtyTersedia,
                'stok_minimum' => $stokMinimum,
                'stok_maksimum' => $stokMaksimum,
                'qty_saran_pengadaan' => $qtySaran,
                'kode_satuan' => $kodeSatuan,
            ],
        );

        $jumlahTerkirim = 0;
        // Pada katalog hak akses saat ini, "manajer" adalah perencana/pimpinan
        // koperasi. Admin Gudang tetap menerima notifikasi stok pada command
        // gudang:cek-stok-minimum, sedangkan rekomendasi pengadaan masuk ke sini.
        $penerima = Pengguna::query()
            ->where('id_entitas', $entitasId)
            ->where('is_active', true)
            ->whereHas('peran', fn ($query) => $query->whereIn('kode', ['manajer', 'perencana_koperasi']))
            ->get();

        foreach ($penerima as $manajer) {
            $sudahAda = DB::table('notifications')
                ->where('notifiable_type', $manajer->getMorphClass())
                ->where('notifiable_id', $manajer->getKey())
                ->whereNull('read_at')
                ->where('created_at', '>=', now()->subHours(24))
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.type')) = ?", ['pengadaan_stok_minimum'])
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.id_entitas')) = ?", [(string) $entitasId])
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.id_barang')) = ?", [(string) $barangId])
                ->exists();

            if ($sudahAda) {
                continue;
            }

            $manajer->notify($notifikasi);
            $jumlahTerkirim++;
        }

        return $jumlahTerkirim;
    }

    private function formatQty(string $qty): string
    {
        return rtrim(rtrim(number_format((float) $qty, 4, ',', '.'), '0'), ',');
    }
}
