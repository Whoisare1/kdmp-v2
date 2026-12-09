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

        return view('notifications.index', [
            'notifications' => $query->latest()->paginate(20)->withQueryString(),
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
}
