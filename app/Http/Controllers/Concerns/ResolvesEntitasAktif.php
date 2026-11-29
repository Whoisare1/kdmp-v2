<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Tenant\Entitas;
use App\Models\Tenant\Wilayah;
use Symfony\Component\HttpKernel\Exception\HttpException;

trait ResolvesEntitasAktif
{
    protected function entitasAktifId(): ?int
    {
        $user = auth()->user();

        if ($user && $user->id_entitas !== null) {
            return (int) $user->id_entitas;
        }

        if (app()->bound('entitas_aktif') && app('entitas_aktif') !== null) {
            return (int) app('entitas_aktif');
        }

        $pilihan = request()->session()->get('entitas_aktif_pilihan');

        if ($pilihan !== null && $pilihan !== '') {
            return (int) $pilihan;
        }

        return (int) (Entitas::where('status', 'APPROVED')->value('id_entitas')
            ?? Entitas::value('id_entitas'));
    }

    protected function requireEntitasAktifId(): int
    {
        $id = $this->entitasAktifId();

        if (! $id) {
            throw new HttpException(403, 'Silakan pilih Entitas terlebih dahulu pada dropdown di bagian atas halaman.');
        }

        return $id;
    }

    protected function entitasAktif(): ?Entitas
    {
        $id = $this->entitasAktifId();

        return $id ? Entitas::with('wilayah.parent.parent')->find($id) : null;
    }

    protected function desaAktif(): ?Wilayah
    {
        $entitas = $this->entitasAktif();

        if ($entitas && $entitas->wilayah) {
            return $entitas->wilayah;
        }

        return Wilayah::where('tingkat', 'desa')->with('parent.parent')->first();
    }
}
