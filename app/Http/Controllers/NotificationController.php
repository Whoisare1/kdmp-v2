<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $query = $filterStatus === 'belum_dibaca'
            ? $user->unreadNotifications()
            : $user->notifications();

        $notifications = $query->latest()->paginate(20)->withQueryString();
        $notifications->getCollection()->transform(function ($notification) use ($request) {
            $data = $notification->data;
            if (! empty($data['url'])) {
                $data['url'] = $this->urlPadaAplikasiAktif($data['url'], $request);
                $notification->setAttribute('data', $data);
            }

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
