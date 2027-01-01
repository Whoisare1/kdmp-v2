<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RestrictPurchasingRole;
use App\Models\Pengguna;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:semua,belum_dibaca'],
        ]);

        $filterStatus = $validated['status'] ?? 'semua';
        $user = auth()->user();

        if ($filterStatus === 'belum_dibaca') {
            $notifications = $user->unreadNotifications()
                ->latest()
                ->paginate(20)
                ->withQueryString();
        } else {
            $notifications = $this->paginateNotifikasiEntitas($user, $request);
        }

        $notifications->getCollection()->transform(function (DatabaseNotification $notification) use ($request, $user) {
            $data = $notification->data;
            if (! empty($data['url'])) {
                $data['url'] = $this->urlPadaAplikasiAktif($data['url'], $request);
                $notification->setAttribute('data', $data);
            }

            $isOwn = $notification->notifiable_type === $user->getMorphClass()
                && (int) $notification->notifiable_id === (int) $user->getKey();

            $notification->setAttribute('is_own', $isOwn);
            $notification->setAttribute('can_open', $this->penggunaBolehMembukaUrl($user, $data['url'] ?? null));

            return $notification;
        });

        return view('notifications.index', [
            'notifications' => $notifications,
            'filterStatus' => $filterStatus,
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }

    public function markAsRead(string $id): RedirectResponse
    {
        $notification = auth()->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return back()->with('status', 'Notifikasi ditandai sudah dibaca.');
    }

    public function markAllAsRead(): RedirectResponse
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'Semua notifikasi ditandai sudah dibaca.');
    }

    private function paginateNotifikasiEntitas(Pengguna $user, Request $request): LengthAwarePaginator
    {
        $entitasAktif = $user->id_entitas
            ?? session('entitas_aktif_pilihan')
            ?? (app()->bound('entitas_aktif') ? app('entitas_aktif') : null);
        $entitasAktif = $entitasAktif !== null ? (int) $entitasAktif : null;

        $query = DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass());

        if ($entitasAktif !== null) {
            $query->where(function ($outer) use ($user, $entitasAktif): void {
                $outer->where('notifiable_id', $user->getKey())
                    ->orWhere(function ($sameEntity) use ($entitasAktif): void {
                        $sameEntity->whereExists(function ($sub) use ($entitasAktif): void {
                            $sub->selectRaw('1')
                                ->from('pengguna')
                                ->whereColumn('pengguna.id', 'notifications.notifiable_id')
                                ->where('pengguna.id_entitas', $entitasAktif);
                        })->where(function ($jsonFilter) use ($entitasAktif): void {
                            $jsonFilter->whereRaw("JSON_EXTRACT(notifications.data, '$.id_entitas') IS NULL")
                                ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.id_entitas')) = ?", [(string) $entitasAktif]);
                        });
                    });
            });
        }

        // Ambil batas wajar terbaru lalu deduplikasi agar 1 kejadian yang dikirim ke beberapa peran
        // di entitas yang sama tidak tampil ganda. Baris milik pengguna aktif selalu diprioritaskan.
        $kandidat = $query->latest()->limit(500)->get();

        $unik = [];
        foreach ($kandidat as $notification) {
            $data = is_array($notification->data) ? $notification->data : [];
            $isOwn = (int) $notification->notifiable_id === (int) $user->getKey();
            $tanggal = $notification->created_at?->toDateString() ?? '';
            $kunci = implode('|', [
                (string) ($data['id_entitas'] ?? ''),
                (string) ($data['type'] ?? ''),
                (string) ($data['title'] ?? ''),
                (string) ($data['message'] ?? ''),
                $tanggal,
            ]);

            if (! isset($unik[$kunci])) {
                $unik[$kunci] = $notification;
                continue;
            }

            $existingIsOwn = (int) $unik[$kunci]->notifiable_id === (int) $user->getKey();
            if ($isOwn && ! $existingIsOwn) {
                $unik[$kunci] = $notification;
            }
        }

        $items = collect(array_values($unik));
        $perPage = 20;
        $page = max(1, (int) $request->query('page', 1));

        return new LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ],
        );
    }

    private function penggunaBolehMembukaUrl(Pengguna $user, ?string $url): bool
    {
        if (empty($url)) {
            return false;
        }

        $parsed = parse_url($url);
        if ($parsed === false) {
            return false;
        }

        // Tautan eksternal yang masih punya host (setelah urlPadaAplikasiAktif)
        if (! empty($parsed['host'])) {
            return in_array(strtolower($parsed['scheme'] ?? ''), ['http', 'https'], true);
        }

        $path = $parsed['path'] ?? '/';
        if (! str_starts_with($path, '/')) {
            $path = '/'.$path;
        }

        try {
            $matchedRoute = Route::getRoutes()->match(Request::create($path, 'GET'));
        } catch (\Throwable) {
            return false;
        }

        $routeName = $matchedRoute->getName();

        if ($user->isSuperAdmin()) {
            return true;
        }

        $middlewares = $matchedRoute->gatherMiddleware();

        foreach ($middlewares as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if ($middleware === 'super_admin' || str_ends_with($middleware, 'SuperAdminMiddleware')) {
                return false;
            }

            if (str_starts_with($middleware, 'peran:')) {
                $roles = array_filter(array_map('trim', explode(',', substr($middleware, 6))));
                if (! empty($roles) && ! $user->hasAnyPeran($roles)) {
                    return false;
                }
            }
        }

        // Sinkron dengan pembatasan di StokMinimumBarangController (tidak memakai middleware peran di route)
        if ($routeName && Str::is('master.barang.stok-minimum.*', $routeName)) {
            if (! $user->hasPeran('admin_gudang') && ! $user->hasPeran('manajer')) {
                return false;
            }
        }

        $allowedPatterns = RestrictPurchasingRole::allowedRoutePatternsFor($user);
        if ($allowedPatterns !== null) {
            if (! $routeName || ! Str::is($allowedPatterns, $routeName)) {
                return false;
            }
        }

        return true;
    }

    private function urlPadaAplikasiAktif(string $url, Request $request): string
    {
        $parsed = parse_url($url);
        if ($parsed === false || empty($parsed['host'])) {
            return $url;
        }

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $hostYangDianggapInternal = array_filter([
            strtolower($request->getHost()),
            is_string($appHost) ? strtolower($appHost) : null,
            'localhost',
            '127.0.0.1',
            '::1',
        ]);

        if (! in_array(strtolower($parsed['host']), $hostYangDianggapInternal, true)) {
            return $url;
        }

        $urlRelatif = $parsed['path'] ?? '/';
        if (isset($parsed['query'])) {
            $urlRelatif .= '?'.$parsed['query'];
        }
        if (isset($parsed['fragment'])) {
            $urlRelatif .= '#'.$parsed['fragment'];
        }

        return $urlRelatif;
    }
}
