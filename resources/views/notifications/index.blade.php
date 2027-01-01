<x-layouts.app title="Notifikasi" eyebrow="Pemberitahuan">
    <div class="mx-auto max-w-4xl space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="font-display text-2xl font-semibold text-ink-900">Notifikasi</h1>
                <p class="mt-1 text-sm text-ink-600">Semua peran dalam entitas ini dapat melihat notifikasi. Tombol Buka hanya tersedia untuk peran yang memiliki akses ke halaman tujuan.</p>
            </div>
            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="rounded-sm border border-paper-300 bg-paper-50 px-3 py-1.5 text-xs font-semibold text-ink-800 hover:border-merah-400">
                        Tandai semua sudah dibaca ({{ $unreadCount }})
                    </button>
                </form>
            @endif
        </div>

        @if (session('status'))
            <div class="rounded-sm border border-sawah-500/40 bg-sawah-50 px-4 py-2.5 text-sm text-sawah-700">{{ session('status') }}</div>
        @endif

        <div class="flex items-center gap-2 border-b border-paper-300 pb-3 text-xs font-medium">
            <a href="{{ route('notifications.index') }}" class="rounded-sm px-3 py-1.5 {{ $filterStatus === 'semua' ? 'bg-merah-500 text-paper-50' : 'border border-paper-300 bg-paper-50 text-ink-700 hover:border-merah-400' }}">
                Semua
            </a>
            <a href="{{ route('notifications.index', ['status' => 'belum_dibaca']) }}" class="rounded-sm px-3 py-1.5 {{ $filterStatus === 'belum_dibaca' ? 'bg-merah-500 text-paper-50' : 'border border-paper-300 bg-paper-50 text-ink-700 hover:border-merah-400' }}">
                Belum dibaca ({{ $unreadCount }})
            </a>
        </div>

        @forelse ($notifications as $notification)
            @php
                $isOwn = (bool) ($notification->is_own ?? true);
                $canOpen = (bool) ($notification->can_open ?? true);
            @endphp
            <article class="rounded-sm border border-paper-300 {{ ($isOwn && ! $notification->read_at) ? 'bg-amber-50' : 'bg-paper-50' }} p-4">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="font-semibold text-ink-900">{{ $notification->data['title'] ?? 'Pemberitahuan' }}</h2>
                    @if ($isOwn && ! $notification->read_at)
                        <span class="shrink-0 rounded-full bg-merah-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-merah-700">Baru</span>
                    @elseif (! $isOwn)
                        <span class="shrink-0 rounded-full bg-paper-200 px-2 py-0.5 text-[10px] font-semibold uppercase text-ink-600">Hanya lihat</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-ink-700">{{ $notification->data['message'] ?? '' }}</p>
                <div class="mt-3 flex flex-wrap items-center gap-3 text-xs">
                    <span class="text-ink-600">{{ $notification->created_at?->format('d M Y H:i') }}</span>
                    @if (! empty($notification->data['url']))
                        @if ($canOpen)
                            <a href="{{ $notification->data['url'] }}" class="font-semibold text-sawah-800 underline">Buka</a>
                        @else
                            <span class="rounded-sm bg-paper-200 px-2 py-0.5 text-ink-600">Hanya lihat — akses halaman tujuan dibatasi untuk peran lain</span>
                        @endif
                    @endif
                    @if ($isOwn && ! $notification->read_at)
                        <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="font-semibold text-ink-700 underline">Tandai sudah dibaca</button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <div class="rounded-sm border border-dashed border-paper-300 bg-paper-50 px-5 py-10 text-center text-sm text-ink-600">
                {{ $filterStatus === 'belum_dibaca' ? 'Tidak ada notifikasi yang belum dibaca.' : 'Belum ada notifikasi.' }}
            </div>
        @endforelse
        {{ $notifications->links() }}
    </div>
</x-layouts.app>
