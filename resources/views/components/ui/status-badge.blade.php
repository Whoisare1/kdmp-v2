@props([
    'status' => null,
    'variant' => null,
    'label' => null,
    'dot' => true,
])

@php
    $normalized = strtolower(trim((string) ($status ?? '')));

    $resolvedVariant = $variant ?? match (true) {
        in_array($normalized, ['lunas', 'paid', 'selesai', 'completed', 'approved', 'disetujui', 'aktif', 'active', 'posted', 'terposting', 'surplus', 'valid', 'diterima', 'terkirim', 'balanced', 'seimbang']) => 'success',
        in_array($normalized, ['sebagian', 'partial', 'dibayar_sebagian', 'warning', 'menipis', 'perlu_review', 'revisi', 'terbuka', 'open', 'menunggu_persetujuan', 'pending', 'menunggu', 'diproses', 'proses']) => 'warning',
        in_array($normalized, ['in_progress', 'dipesan', 'ordered', 'info', 'dikirim', 'terjadwal']) => 'info',
        in_array($normalized, ['overdue', 'jatuh_tempo', 'batal', 'dibatalkan', 'void', 'cancelled', 'ditolak', 'rejected', 'defisit', 'rusak', 'expired', 'kedaluwarsa', 'unbalanced', 'belum_seimbang', 'error']) => 'danger',
        default => 'neutral',
    };

    $styles = match ($resolvedVariant) {
        'success' => [
            'pill' => 'border-sawah-500/40 bg-sawah-100 text-sawah-600',
            'dot' => 'bg-sawah-600',
        ],
        'warning' => [
            'pill' => 'border-padi-500/50 bg-padi-100 text-padi-600',
            'dot' => 'bg-padi-600',
        ],
        'info' => [
            'pill' => 'border-ink-600/30 bg-paper-200 text-ink-800',
            'dot' => 'bg-ink-700',
        ],
        'danger' => [
            'pill' => 'border-merah-400/50 bg-merah-50 text-merah-600',
            'dot' => 'bg-merah-600',
        ],
        default => [
            'pill' => 'border-paper-300 bg-paper-200 text-ink-800',
            'dot' => 'bg-ink-600',
        ],
    };

    $displayLabel = $label ?? (trim($slot) !== '' ? $slot : ucwords(str_replace(['_', '-'], ' ', (string) $status)));
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold whitespace-nowrap {$styles['pill']}"]) }}>
    @if($dot)
        <span class="h-2 w-2 shrink-0 rounded-full {{ $styles['dot'] }}"></span>
    @endif
    <span>{{ $displayLabel }}</span>
</span>
