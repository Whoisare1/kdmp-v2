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

        if ($request->routeIs(
            'logout',
            'login',
            'login.store',
            'register',
            'register.store',
            'landing',
            'demo.*',
            'publik.*',
            'notifications.*',
        )) {
            return $next($request);
        }

        if ($request->routeIs('dashboard')) {
            if ($request->session()->has('demo_peran_aktif') || $request->has('peran')) {
                return $next($request);
            }

            return redirect()->route($this->homeRoute($isPurchasingUser, $isSalesUser));
        }

        $allowedRoutes = self::allowedRoutePatternsFor($user);

        if ($request->routeIs(...$allowedRoutes)) {
            return $next($request);
        }

        abort(403, 'Akun ini hanya dapat mengakses modul yang sesuai dengan perannya.');
    }

    /**
     * Pola nama route yang diizinkan untuk peran pembelian/kasir/penjualan.
     * Mengembalikan null bila pengguna tidak dibatasi oleh middleware ini.
     *
     * @return list<string>|null
     */
    public static function allowedRoutePatternsFor(\App\Models\Pengguna $user): ?array
    {
        if ($user->isSuperAdmin() || $user->hasPeran('manajer')) {
            return null;
        }

        $isPurchasingUser = $user->hasPeran('pembelian');
        $isSalesUser = $user->hasPeran('kasir') || $user->hasPeran('penjualan');

        if (! $isPurchasingUser && ! $isSalesUser) {
            return null;
        }

        $allowedRoutes = [
            'logout',
            'login',
            'login.store',
            'register',
            'register.store',
            'landing',
            'demo.*',
            'publik.*',
            'notifications.*',
        ];

        if ($isPurchasingUser) {
            $allowedRoutes[] = 'pembelian.*';
        }
        if ($isSalesUser) {
            $allowedRoutes[] = 'penjualan.*';
        }
        if ($user->hasPeran('admin_gudang')) {
            $allowedRoutes[] = 'gudang.*';
            $allowedRoutes[] = 'konsinyasi.*';
        }
        if ($user->hasPeran('surveyor')) {
            $allowedRoutes[] = 'survei.*';
            $allowedRoutes[] = 'perencanaan.*';
        }
        if ($user->hasPeran('akuntan')) {
            $allowedRoutes[] = 'akuntansi.*';
            $allowedRoutes[] = 'keuangan.*';
        }

        return $allowedRoutes;
    }

    private function homeRoute(bool $isPurchasingUser, bool $isSalesUser): string
    {
        return $isPurchasingUser || ! $isSalesUser
            ? 'pembelian.pembelian.index'
            : 'penjualan.penjualan.index';
    }
}
