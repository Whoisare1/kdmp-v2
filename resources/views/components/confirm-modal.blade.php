<div
    id="ngobar-confirm-modal"
    hidden
    style="display: none;"
    class="fixed inset-0 z-[100] items-center justify-center p-4 print:hidden"
    role="dialog"
    aria-modal="true"
    aria-labelledby="ngobar-confirm-title"
>
    {{-- Backdrop --}}
    <div
        id="ngobar-confirm-backdrop"
        class="fixed inset-0 bg-ink-950/50 backdrop-blur-[2px] opacity-0 transition-opacity duration-150"
    ></div>

    {{-- Dialog Panel --}}
    <div
        id="ngobar-confirm-panel"
        class="relative z-10 w-full max-w-md overflow-hidden rounded-2xl border border-paper-200 bg-white shadow-2xl opacity-0 translate-y-2 scale-95 transition-all duration-150"
    >
        <div class="p-5 sm:p-6">
            <div class="flex items-start gap-4">
                {{-- Icon Badge --}}
                <div
                    id="ngobar-confirm-icon-wrap"
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-red-50 text-red-600 ring-1 ring-red-200/70"
                >
                    <svg id="ngobar-confirm-icon-danger" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                    <svg id="ngobar-confirm-icon-info" class="hidden h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>

                {{-- Text Content --}}
                <div class="min-w-0 flex-1">
                    <h3 id="ngobar-confirm-title" class="font-sans text-sm sm:text-base font-semibold text-ink-900 leading-snug">Konfirmasi Hapus</h3>
                    <p id="ngobar-confirm-message" class="mt-1.5 text-xs sm:text-sm text-paper-600 leading-relaxed break-words"></p>
                </div>

                {{-- Close X Button --}}
                <button
                    type="button"
                    id="ngobar-confirm-close"
                    class="-mr-1 -mt-1 rounded-lg p-1.5 text-paper-400 hover:bg-paper-100 hover:text-ink-900 transition cursor-pointer"
                    aria-label="Tutup dialog"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        {{-- Action Footer --}}
        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 border-t border-paper-100 bg-paper-50/80 px-5 py-3.5 sm:px-6">
            <button
                type="button"
                id="ngobar-confirm-cancel"
                class="w-full sm:w-auto rounded-lg border border-paper-300 bg-white px-4 py-2 text-xs font-medium text-ink-700 hover:bg-paper-100 hover:text-ink-900 focus:outline-none focus:ring-2 focus:ring-ink-900/15 transition cursor-pointer"
            >
                Batal
            </button>

            <button
                type="button"
                id="ngobar-confirm-ok"
                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-lg bg-red-600 hover:bg-red-700 px-4 py-2 text-xs font-medium text-white shadow-xs focus:outline-none focus:ring-2 focus:ring-red-500/30 transition cursor-pointer"
            >
                Ya, Hapus
            </button>
        </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('ngobar-confirm-modal');
    if (!modal || modal.dataset.initialized === '1') return;
    modal.dataset.initialized = '1';

    const backdrop = document.getElementById('ngobar-confirm-backdrop');
    const panel = document.getElementById('ngobar-confirm-panel');
    const iconWrap = document.getElementById('ngobar-confirm-icon-wrap');
    const iconDanger = document.getElementById('ngobar-confirm-icon-danger');
    const iconInfo = document.getElementById('ngobar-confirm-icon-info');
    const titleEl = document.getElementById('ngobar-confirm-title');
    const messageEl = document.getElementById('ngobar-confirm-message');
    const closeBtn = document.getElementById('ngobar-confirm-close');
    const cancelBtn = document.getElementById('ngobar-confirm-cancel');
    const okBtn = document.getElementById('ngobar-confirm-ok');

    let isOpen = false;
    let isSubmitting = false;
    let activeCallback = null;
    let closeTimer = null;

    function hideImmediate() {
        clearTimeout(closeTimer);
        isOpen = false;
        isSubmitting = false;
        activeCallback = null;
        backdrop.classList.remove('opacity-100');
        backdrop.classList.add('opacity-0');
        panel.classList.remove('opacity-100', 'translate-y-0', 'scale-100');
        panel.classList.add('opacity-0', 'translate-y-2', 'scale-95');
        modal.style.display = 'none';
        modal.setAttribute('hidden', '');
    }

    function closeModal() {
        if (!isOpen || isSubmitting) return;
        isOpen = false;
        activeCallback = null;
        backdrop.classList.remove('opacity-100');
        backdrop.classList.add('opacity-0');
        panel.classList.remove('opacity-100', 'translate-y-0', 'scale-100');
        panel.classList.add('opacity-0', 'translate-y-2', 'scale-95');
        clearTimeout(closeTimer);
        closeTimer = setTimeout(function () {
            if (!isOpen) {
                modal.style.display = 'none';
                modal.setAttribute('hidden', '');
            }
        }, 150);
    }

    function openModal(options) {
        options = options || {};
        clearTimeout(closeTimer);

        const variant = options.variant || 'danger';
        const showCancel = options.showCancel !== undefined ? Boolean(options.showCancel) : true;

        titleEl.textContent = options.title || 'Konfirmasi Hapus';
        messageEl.textContent = options.message || 'Apakah Anda yakin ingin melanjutkan tindakan ini?';
        cancelBtn.textContent = options.cancelText || 'Batal';
        okBtn.textContent = options.confirmText || 'Ya, Hapus';

        cancelBtn.style.display = showCancel ? '' : 'none';

        if (variant === 'danger') {
            iconWrap.className = 'flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-red-50 text-red-600 ring-1 ring-red-200/70';
            iconDanger.classList.remove('hidden');
            iconInfo.classList.add('hidden');
            okBtn.className = 'w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-lg bg-red-600 hover:bg-red-700 px-4 py-2 text-xs font-medium text-white shadow-xs focus:outline-none focus:ring-2 focus:ring-red-500/30 transition cursor-pointer';
        } else {
            iconWrap.className = 'flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-paper-100 text-ink-800 ring-1 ring-paper-300/70';
            iconDanger.classList.add('hidden');
            iconInfo.classList.remove('hidden');
            okBtn.className = 'w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-lg bg-ink-900 hover:bg-ink-800 px-4 py-2 text-xs font-medium text-white shadow-xs focus:outline-none focus:ring-2 focus:ring-ink-900/30 transition cursor-pointer';
        }

        activeCallback = typeof options.onConfirm === 'function' ? options.onConfirm : null;
        isSubmitting = false;
        isOpen = true;

        modal.removeAttribute('hidden');
        modal.style.display = 'flex';

        requestAnimationFrame(function () {
            backdrop.classList.remove('opacity-0');
            backdrop.classList.add('opacity-100');
            panel.classList.remove('opacity-0', 'translate-y-2', 'scale-95');
            panel.classList.add('opacity-100', 'translate-y-0', 'scale-100');
        });

        if (showCancel) {
            cancelBtn.focus();
        } else {
            okBtn.focus();
        }
    }

    window.openConfirmModal = openModal;
    window.openAlertModal = function (message, title) {
        openModal({
            title: title || 'Informasi',
            message: message,
            confirmText: 'Mengerti',
            showCancel: false,
            variant: 'info',
            onConfirm: function () {
                closeModal();
            }
        });
    };

    backdrop.addEventListener('click', closeModal);
    closeBtn.addEventListener('click', closeModal);
    cancelBtn.addEventListener('click', closeModal);

    okBtn.addEventListener('click', function () {
        if (!isOpen || isSubmitting) return;
        const cb = activeCallback;
        // Tutup modal segera sebelum submit/navigasi agar tidak pernah tertinggal di bfcache browser
        hideImmediate();
        if (cb) {
            cb();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && isOpen) {
            closeModal();
        }
    });

    // Pastikan modal selalu tertutup saat halaman dipulihkan dari bfcache atau saat meninggalkan halaman
    window.addEventListener('pageshow', function () {
        hideImmediate();
        document.querySelectorAll('form[data-confirm-bypass="1"]').forEach(function (f) {
            delete f.dataset.confirmBypass;
        });
    });
    window.addEventListener('pagehide', hideImmediate);

    if (!window.__ngobarConfirmBound) {
        window.__ngobarConfirmBound = true;

        document.addEventListener('submit', function (e) {
            if (!e.isTrusted) return;
            const form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            if (!form.hasAttribute('data-confirm') || form.dataset.confirmBypass === '1') return;

            e.preventDefault();
            e.stopImmediatePropagation();

            openModal({
                title: form.getAttribute('data-confirm-title') || 'Konfirmasi Hapus',
                message: form.getAttribute('data-confirm') || 'Apakah Anda yakin ingin menghapus data ini?',
                confirmText: form.getAttribute('data-confirm-button') || 'Ya, Hapus',
                cancelText: form.getAttribute('data-confirm-cancel') || 'Batal',
                variant: form.getAttribute('data-confirm-variant') || 'danger',
                onConfirm: function () {
                    form.dataset.confirmBypass = '1';
                    form.submit();
                }
            });
        }, true);

        document.addEventListener('click', function (e) {
            if (!e.isTrusted) return;
            const trigger = e.target.closest('[data-confirm-target]');
            if (!trigger) return;

            e.preventDefault();
            e.stopImmediatePropagation();

            const targetId = trigger.getAttribute('data-confirm-target');
            const targetForm = targetId ? document.getElementById(targetId) : null;
            if (!targetForm) return;

            openModal({
                title: trigger.getAttribute('data-confirm-title') || 'Konfirmasi Hapus',
                message: trigger.getAttribute('data-confirm') || 'Apakah Anda yakin ingin menghapus data ini?',
                confirmText: trigger.getAttribute('data-confirm-button') || 'Ya, Hapus',
                cancelText: trigger.getAttribute('data-confirm-cancel') || 'Batal',
                variant: trigger.getAttribute('data-confirm-variant') || 'danger',
                onConfirm: function () {
                    targetForm.dataset.confirmBypass = '1';
                    targetForm.submit();
                }
            });
        });
    }
})();
</script>
