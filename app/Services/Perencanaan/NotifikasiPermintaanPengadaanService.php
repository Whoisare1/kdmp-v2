<?php

namespace App\Services\Perencanaan;

use App\Models\Perencanaan\PermintaanPengadaan;
use App\Models\Pengguna;
use App\Notifications\AppNotification;
use Illuminate\Validation\ValidationException;

class NotifikasiPermintaanPengadaanService
{
    public function kirimKeGudang(PermintaanPengadaan $permintaan): void
    {
        $penerima = Pengguna::query()
            ->where('id_entitas', $permintaan->id_entitas)
            ->where('is_active', true)
            ->whereHas('peran', fn ($query) => $query->whereIn('kode', ['admin_gudang', 'manajer']))
            ->get();

        if ($penerima->isEmpty()) {
            throw ValidationException::withMessages([
                'status' => 'Tidak ada petugas Gudang aktif pada entitas ini untuk menerima pengajuan PR.',
            ]);
        }

        $notifikasi = new AppNotification(
            title: "PR {$permintaan->kode_permintaan} masuk ke Penerimaan Pengadaan",
            message: 'Perencanaan mengajukan permintaan pengadaan. Buka fitur Penerimaan Pengadaan untuk meninjau PR ini.',
            url: route('gudang.pencocokan-surplus-defisit.index').'#permintaan-pengadaan',
            data: [
                'type' => 'permintaan_pengadaan_diajukan',
                'id_entitas' => (int) $permintaan->id_entitas,
                'id_permintaan' => (int) $permintaan->id_permintaan,
            ],
        );

        $penerima->each(fn (Pengguna $pengguna) => $pengguna->notify($notifikasi));
    }
}
