<?php

namespace App\Http\Controllers;

use App\Services\DemoPeranService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DemoPeranController extends Controller
{
    /**
     * Beralih peran demo sekaligus login ke akun staf sesuai peran & entitas yang dipilih.
     */
    public function switchPeran(Request $request): RedirectResponse
    {
        if (! DemoPeranService::isDemoModeEnabled()) {
            abort(403, 'Fitur simulator peran demo dinonaktifkan pada lingkungan ini.');
        }

        $katalog = DemoPeranService::katalogPeran();
        $validated = $request->validate([
            'peran' => ['required', 'string', 'in:' . implode(',', array_keys($katalog))],
            'id_entitas' => ['nullable', 'integer', 'exists:entitas,id_entitas'],
            'mode' => ['nullable', 'string', 'in:login,kartu'],
            'redirect_to' => ['nullable', 'string', 'max:500'],
        ]);

        $kodePeran = $validated['peran'];
        $infoPeran = $katalog[$kodePeran];
        $mode = $validated['mode'] ?? 'login';

        $currentUser = $request->user();
        $idEntitas = $validated['id_entitas']
            ?? ($currentUser?->id_entitas ?? $request->session()->get('entitas_aktif_pilihan'));

        if ($mode === 'kartu' && $currentUser) {
            $request->session()->put('demo_peran_aktif', $kodePeran);
            if ($idEntitas && $currentUser->isSuperAdmin()) {
                $request->session()->put('entitas_aktif_pilihan', (int) $idEntitas);
            }

            return redirect()
                ->route('dashboard', ['peran' => $kodePeran])
                ->with('info', "Tampilan dasbor & sidebar disinkronkan ke alur peran: {$infoPeran['nama']}.");
        }

        $targetUser = DemoPeranService::resolveOrCreateDemoUser(
            $kodePeran,
            $idEntitas ? (int) $idEntitas : null
        );

        Auth::guard('web')->login($targetUser);
        $request->session()->regenerate();
        $request->session()->put('demo_peran_aktif', $kodePeran);

        if ($kodePeran === 'super_admin') {
            if (! empty($validated['id_entitas'])) {
                $request->session()->put('entitas_aktif_pilihan', (int) $validated['id_entitas']);
            }
        } else {
            $request->session()->forget('entitas_aktif_pilihan');
        }

        $namaEntitas = $targetUser->entitas?->nama_entitas ?? 'Pusat / Lintas Desa';
        $fallbackUrl = route('dashboard', ['peran' => $kodePeran]);
        $safeRedirect = $this->sanitizeRedirectUrl($validated['redirect_to'] ?? null, $request, $fallbackUrl);

        return redirect()
            ->to($safeRedirect)
            ->with('status', "Mode Demo Aktif: Login sebagai {$targetUser->nama} ({$infoPeran['nama']} — {$namaEntitas}). Alur dasbor & menu sidebar telah disinkronkan.");
    }

    /**
     * Cegah Open Redirect: hanya izinkan path internal atau URL pada host aplikasi sendiri.
     */
    protected function sanitizeRedirectUrl(?string $redirectTo, Request $request, string $fallback): string
    {
        $target = trim((string) $redirectTo);
        if ($target === '' || str_contains($target, '\\') || preg_match('/[\r\n]/', $target)) {
            return $fallback;
        }

        // Izinkan path relatif yang diawali satu "/" saja (tolak "//evil.com")
        if (str_starts_with($target, '/') && ! str_starts_with($target, '//')) {
            return $target;
        }

        $parsed = parse_url($target);
        if (! is_array($parsed) || empty($parsed['host'])) {
            return $fallback;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return $fallback;
        }

        $allowedHosts = array_filter([
            strtolower((string) $request->getHost()),
            strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
        ]);

        if (! in_array(strtolower((string) $parsed['host']), $allowedHosts, true)) {
            return $fallback;
        }

        return $target;
    }
}

