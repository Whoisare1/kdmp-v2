<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictPurchasingRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        // Super Admin dan Manajer (Admin Desa) memiliki akses penuh
        if ($user->isSuperAdmin() || $user->hasPeran('manajer')) {
            return $next($request);
        }

        $isPurchasingUser = $user->hasPeran('pembelian');
        $isSalesUser = $user->hasPeran('kasir')
            || $user->hasPeran('penjualan');

        if (! $isPurchasingUser && ! $isSalesUser) {
            return $next($request);
        }

        if ($request->routeIs('keuangan.pelunasan.*') && $isPurchasingUser !== $isSalesUser) {
            $jenisYangDiizinkan = $isPurchasingUser ? 'bayar_hutang' : 'terima_piutang';
            $jenisDiminta = match (true) {
                $request->routeIs('keuangan.pelunasan.index', 'keuangan.pelunasan.create') => $request->query('jenis'),
                $request->routeIs('keuangan.pelunasan.store') => $request->input('jenis'),
                $request->routeIs('keuangan.pelunasan.terbuka') => $request->query('jenis'),
                $request->routeIs('keuangan.pelunasan.show') => $this->jenisPelunasanRoute($request),
                default => null,
            };

            abort_unless($jenisDiminta === $jenisYangDiizinkan, 403, 'Akun ini hanya dapat mengakses jenis pelunasan sesuai modulnya.');
        }

        if ($request->routeIs(
            'logout',
            'login',
            'login.store',
            'register',
            'register.store',
            'landing',
            'demo.*',
            'publik.*',
        )) {
            return $next($request);
        }

        if ($request->routeIs('dashboard')) {
            if ($request->session()->has('demo_peran_aktif') || $request->has('peran')) {
                return $next($request);
            }

            return redirect()->route($this->homeRoute($isPurchasingUser, $isSalesUser));
        }

        $allowedRoutes = [];
        if ($isPurchasingUser) {
            $allowedRoutes[] = 'pembelian.*';
            $allowedRoutes[] = 'keuangan.hutang.*';
            $allowedRoutes[] = 'keuangan.pelunasan.*';
        }
        if ($isSalesUser) {
            $allowedRoutes[] = 'penjualan.*';
            $allowedRoutes[] = 'keuangan.piutang.*';
            $allowedRoutes[] = 'keuangan.pelunasan.*';
        }
        if ($user->hasPeran('admin_gudang')) {
            $allowedRoutes[] = 'gudang.*';
        }
        if ($user->hasPeran('surveyor')) {
            $allowedRoutes[] = 'survei.*';
            $allowedRoutes[] = 'perencanaan.*';
        }
        if ($user->hasPeran('akuntan')) {
            $allowedRoutes[] = 'akuntansi.*';
            $allowedRoutes[] = 'keuangan.*';
        }

        if ($request->routeIs(...$allowedRoutes)) {
            return $next($request);
        }

        abort(403, 'Akun ini hanya dapat mengakses modul yang sesuai dengan perannya.');
    }

    private function homeRoute(bool $isPurchasingUser, bool $isSalesUser): string
    {
        return $isPurchasingUser || ! $isSalesUser
            ? 'pembelian.pembelian.index'
            : 'penjualan.penjualan.index';
    }

    private function jenisPelunasanRoute(Request $request): ?string
    {
        $pelunasan = $request->route('pelunasan');
        $id = $pelunasan instanceof \Illuminate\Database\Eloquent\Model ? $pelunasan->getKey() : $pelunasan;

        return $id ? \App\Models\Keuangan\Pelunasan::query()->whereKey($id)->value('jenis') : null;
    }
}
