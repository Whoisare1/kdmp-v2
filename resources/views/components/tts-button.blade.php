@props([
    'text' => '',
    'expr' => '',
    'label' => 'Dengarkan',
    'guided' => false,
])

@php
    $uid = 'tts_' . \Illuminate\Support\Str::random(8);
@endphp

<button type="button"
        x-data="{
            id: '{{ $uid }}',
            guided: {{ $guided ? 'true' : 'false' }},
            speaking: false,
            init() {
                window.addEventListener('kdmp-tts-state', (e) => {
                    this.speaking = Boolean(e.detail && e.detail.activeId === this.id && e.detail.speaking);
                });
            },
            toggleSpeak() {
                const textToRead = {{ $expr !== '' ? $expr : Js::from($text) }};
                if (this.guided && window.__kdmpTts && typeof window.__kdmpTts.toggleGuided === 'function') {
                    const sectionEl = this.$el.closest('[data-tts-section]');
                    if (sectionEl) {
                        window.__kdmpTts.toggleGuided(sectionEl, this.id, textToRead);
                        return;
                    }
                }
                window.__kdmpTts.toggle(textToRead, this.id);
            }
        }"
        @click="toggleSpeak()"
        :class="speaking ? 'border-ink-900 bg-ink-900 text-white' : 'border-paper-300 bg-white text-ink-800 hover:bg-paper-100'"
        {{ $attributes->merge(['class' => 'inline-flex items-center justify-center gap-1.5 min-h-[34px] px-2.5 sm:px-3 py-1.5 rounded-lg border text-[11px] font-semibold leading-none transition cursor-pointer shrink-0 shadow-2xs whitespace-nowrap touch-manipulation']) }}
        title="Bacakan pertanyaan / panduan bertahap dengan suara (Text-to-Voice)">
    <svg class="w-3.5 h-3.5 shrink-0" :class="speaking ? 'animate-pulse' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.536 8.464a5 5 0 010 7.072m2.828-9.9a9 9 0 010 12.728M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z"/>
    </svg>
    <span x-text="speaking ? 'Hentikan Suara' : {{ Js::from($label) }}"></span>
</button>

@push('scripts')
@once
<script>
(function () {
    window.__kdmpTts = window.__kdmpTts || {
        activeId: null,
        guide: {
            active: false,
            id: null,
            sectionEl: null,
            visited: new Set(),
            currentStepEl: null,
            dirty: false,
            advancing: false,
            advanceTimer: null,
            speakToken: 0,
            cleanups: [],
            stepCleanup: null,
            currentPrompt: '',
            mode: 'text',
        },

        notify(speaking) {
            window.dispatchEvent(new CustomEvent('kdmp-tts-state', {
                detail: { activeId: this.activeId, speaking: Boolean(speaking) }
            }));
        },

        cancelSpeechOnly() {
            this.guide.speakToken++;
            if ('speechSynthesis' in window) {
                window.speechSynthesis.cancel();
            }
        },

        onVoiceListeningStart() {
            clearTimeout(this.guide.advanceTimer);
            if (this.guide.active) {
                this.cancelSpeechOnly();
                return;
            }
            if ('speechSynthesis' in window) {
                window.speechSynthesis.cancel();
            }
            this.activeId = null;
            this.notify(false);
        },

        stop() {
            this.stopGuide(false);
            if ('speechSynthesis' in window) {
                window.speechSynthesis.cancel();
            }
            this.activeId = null;
            this.notify(false);
        },

        speakUtterance(text, opts = {}) {
            if (!('speechSynthesis' in window)) {
                const msg = 'Browser Anda belum mendukung Text-to-Voice (Speech Synthesis). Gunakan Google Chrome atau Microsoft Edge terbaru.';
                if (window.openAlertModal) { window.openAlertModal(msg, 'Text-to-Voice Tidak Didukung'); } else { alert(msg); }
                return null;
            }

            const cleanText = String(text || '').trim();
            if (!cleanText) return null;

            window.speechSynthesis.cancel();

            const utter = new SpeechSynthesisUtterance(cleanText);
            utter.lang = 'id-ID';
            utter.rate = 0.98;

            const voices = window.speechSynthesis.getVoices() || [];
            const idVoice = voices.find(v => (v.lang || '').toLowerCase().startsWith('id'));
            if (idVoice) {
                utter.voice = idVoice;
            }

            utter.onend = () => {
                if (typeof opts.onEnd === 'function') opts.onEnd();
            };
            utter.onerror = () => {
                if (typeof opts.onEnd === 'function') opts.onEnd();
            };

            window.speechSynthesis.speak(utter);
            return utter;
        },

        toggle(text, id) {
            if (this.guide.active) {
                this.stopGuide(false);
            }

            if (this.activeId === id && 'speechSynthesis' in window && window.speechSynthesis.speaking) {
                this.stop();
                return;
            }

            const cleanText = String(text || '').trim();
            if (!cleanText) return;

            this.activeId = id;
            this.notify(true);

            const started = this.speakUtterance(cleanText, {
                onEnd: () => {
                    if (this.activeId === id && !this.guide.active) {
                        this.activeId = null;
                        this.notify(false);
                    }
                }
            });

            if (!started) {
                this.activeId = null;
                this.notify(false);
            }
        },

        isStepVisible(el) {
            if (!el || !el.isConnected) return false;
            return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
        },

        getVisibleSteps(sectionEl) {
            if (!sectionEl) return [];
            return Array.from(sectionEl.querySelectorAll('[data-tts-step]')).filter((el) => this.isStepVisible(el));
        },

        inferStepMode(stepEl) {
            const explicit = (stepEl.getAttribute('data-tts-mode') || '').trim().toLowerCase();
            if (explicit) return explicit;
            if (stepEl.querySelector('input[type="radio"]')) return 'radio';
            if (stepEl.querySelector('input[type="checkbox"]')) return 'multi';
            if (stepEl.querySelector('select')) return 'select';
            return 'text';
        },

        findPrimaryControl(stepEl) {
            if (!stepEl) return null;
            return stepEl.querySelector(
                'input:not([type="hidden"]):not([disabled]):not(.sr-only), textarea:not([disabled]), select:not([disabled]), input[type="radio"]:not([disabled]), input[type="checkbox"]:not([disabled]), button'
            );
        },

        isStepListening(stepEl) {
            if (!stepEl) return false;
            const mgr = window.__kdmpSpeechManager;
            if (!mgr || !mgr.activeComponent || !mgr.activeComponent.isListening) return false;
            const activeField = mgr.activeComponent.$refs && mgr.activeComponent.$refs.inputField;
            return Boolean(activeField && stepEl.contains(activeField));
        },

        hasNonEmptyControl(stepEl) {
            if (!stepEl) return false;
            if (stepEl.querySelector('input[type="radio"], input[type="checkbox"]')) {
                return Boolean(stepEl.querySelector('input[type="radio"]:checked, input[type="checkbox"]:checked'));
            }
            const ctrl = this.findPrimaryControl(stepEl);
            return Boolean(ctrl && String(ctrl.value || '').trim() !== '');
        },

        highlightStep(stepEl, active) {
            if (!stepEl || !stepEl.style) return;

            const mode = this.inferStepMode(stepEl);
            const singleCtrl = mode !== 'radio' && mode !== 'multi'
                ? stepEl.querySelector('input:not([type="hidden"]):not([type="radio"]):not([type="checkbox"]):not([disabled]):not(.sr-only), textarea:not([disabled]), select:not([disabled])')
                : null;
            const labelEl = stepEl.querySelector('label');
            const isBareOptionGrid = mode === 'radio' && (!stepEl.classList || !stepEl.classList.contains('border'));

            if (active) {
                if (singleCtrl && singleCtrl.style) {
                    singleCtrl.dataset.ttsPrevBorder = singleCtrl.style.borderColor || '';
                    singleCtrl.dataset.ttsPrevShadow = singleCtrl.style.boxShadow || '';
                    singleCtrl.dataset.ttsPrevTransition = singleCtrl.style.transition || '';
                    singleCtrl.style.transition = 'border-color 0.2s ease, box-shadow 0.2s ease';
                    singleCtrl.style.borderColor = '#059669';
                    singleCtrl.style.boxShadow = '0 0 0 4px rgba(16, 185, 129, 0.15)';
                    if (labelEl && labelEl.style) {
                        labelEl.dataset.ttsPrevColor = labelEl.style.color || '';
                        labelEl.style.color = '#065f46';
                    }
                    return;
                }

                if (isBareOptionGrid) {
                    const optionCards = stepEl.querySelectorAll('label');
                    optionCards.forEach((opt) => {
                        if (!opt.style) return;
                        opt.dataset.ttsPrevBorder = opt.style.borderColor || '';
                        opt.dataset.ttsPrevShadow = opt.style.boxShadow || '';
                        opt.dataset.ttsPrevTransition = opt.style.transition || '';
                        opt.style.transition = 'border-color 0.2s ease, box-shadow 0.2s ease';
                        opt.style.borderColor = '#059669';
                        opt.style.boxShadow = '0 0 0 3px rgba(16, 185, 129, 0.14)';
                    });
                    return;
                }

                // Untuk kartu berbingkai (Bulan Panen, Pertanyaan Custom): sorot tepi kartu dengan ring hijau lembut
                stepEl.dataset.ttsPrevBorder = stepEl.style.borderColor || '';
                stepEl.dataset.ttsPrevShadow = stepEl.style.boxShadow || '';
                stepEl.dataset.ttsPrevBg = stepEl.style.backgroundColor || '';
                stepEl.dataset.ttsPrevTransition = stepEl.style.transition || '';
                stepEl.style.transition = 'border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease';
                stepEl.style.borderRadius = stepEl.style.borderRadius || '0.75rem';
                stepEl.style.borderColor = '#059669';
                stepEl.style.boxShadow = '0 0 0 4px rgba(16, 185, 129, 0.14)';
                return;
            }

            if (singleCtrl && singleCtrl.style && ('ttsPrevShadow' in singleCtrl.dataset)) {
                singleCtrl.style.borderColor = singleCtrl.dataset.ttsPrevBorder || '';
                singleCtrl.style.boxShadow = singleCtrl.dataset.ttsPrevShadow || '';
                singleCtrl.style.transition = singleCtrl.dataset.ttsPrevTransition || '';
                delete singleCtrl.dataset.ttsPrevBorder;
                delete singleCtrl.dataset.ttsPrevShadow;
                delete singleCtrl.dataset.ttsPrevTransition;
            }
            if (labelEl && labelEl.style && ('ttsPrevColor' in labelEl.dataset)) {
                labelEl.style.color = labelEl.dataset.ttsPrevColor || '';
                delete labelEl.dataset.ttsPrevColor;
            }
            stepEl.querySelectorAll('label').forEach((opt) => {
                if (opt.style && ('ttsPrevShadow' in opt.dataset)) {
                    opt.style.borderColor = opt.dataset.ttsPrevBorder || '';
                    opt.style.boxShadow = opt.dataset.ttsPrevShadow || '';
                    opt.style.transition = opt.dataset.ttsPrevTransition || '';
                    delete opt.dataset.ttsPrevBorder;
                    delete opt.dataset.ttsPrevShadow;
                    delete opt.dataset.ttsPrevTransition;
                }
            });
            if ('ttsPrevShadow' in stepEl.dataset) {
                stepEl.style.borderColor = stepEl.dataset.ttsPrevBorder || '';
                stepEl.style.boxShadow = stepEl.dataset.ttsPrevShadow || '';
                stepEl.style.backgroundColor = stepEl.dataset.ttsPrevBg || '';
                stepEl.style.transition = stepEl.dataset.ttsPrevTransition || '';
                delete stepEl.dataset.ttsPrevBorder;
                delete stepEl.dataset.ttsPrevShadow;
                delete stepEl.dataset.ttsPrevBg;
                delete stepEl.dataset.ttsPrevTransition;
            }
        },

        toggleGuided(sectionEl, id, fallbackText = '') {
            if (!('speechSynthesis' in window)) {
                const msg = 'Browser Anda belum mendukung Text-to-Voice (Speech Synthesis). Gunakan Google Chrome atau Microsoft Edge terbaru.';
                if (window.openAlertModal) { window.openAlertModal(msg, 'Text-to-Voice Tidak Didukung'); } else { alert(msg); }
                return;
            }

            if (this.guide.active && this.guide.id === id) {
                this.stop();
                return;
            }

            const visibleSteps = this.getVisibleSteps(sectionEl);
            if (visibleSteps.length === 0) {
                this.toggle(fallbackText, id);
                return;
            }

            this.stop();

            this.guide.active = true;
            this.guide.id = id;
            this.guide.sectionEl = sectionEl;
            this.guide.visited = new Set();
            this.activeId = id;
            this.notify(true);

            this.bindGlobalGuideListeners();
            this.activateNextStep();
        },

        bindGlobalGuideListeners() {
            const onEsc = (e) => {
                if (e.key === 'Escape' && this.guide.active) {
                    this.stop();
                }
            };
            const onSpeechEnd = (e) => {
                if (!this.guide.active || !this.guide.currentStepEl) return;
                const d = e.detail || {};
                const targetEl = d.element;
                if (targetEl && this.guide.currentStepEl.contains(targetEl) && (d.gotTranscript || d.changed)) {
                    this.guide.dirty = true;
                    this.scheduleAdvance(550);
                }
            };
            const onSectionFocusIn = (e) => {
                if (!this.guide.active || !this.guide.sectionEl || this.guide.advancing) return;
                if (!e.target || typeof e.target.closest !== 'function') return;
                const targetStep = e.target.closest('[data-tts-step]');
                if (!targetStep || !this.guide.sectionEl.contains(targetStep) || targetStep === this.guide.currentStepEl) {
                    return;
                }
                if (this.isStepListening(this.guide.currentStepEl)) return;

                // Bila pengguna langsung klik atau Tab ke kolom berikutnya, pindah aktif ke kolom tersebut
                const steps = this.getVisibleSteps(this.guide.sectionEl);
                const idx = steps.indexOf(targetStep);
                if (idx >= 0) {
                    this.cancelSpeechOnly();
                    this.clearStepListeners();
                    for (let i = 0; i < idx; i++) {
                        this.guide.visited.add(steps[i]);
                    }
                    this.guide.visited.delete(targetStep);
                    this.activateStep(targetStep);
                }
            };

            document.addEventListener('keydown', onEsc);
            window.addEventListener('kdmp-speech-ended', onSpeechEnd);
            if (this.guide.sectionEl) {
                this.guide.sectionEl.addEventListener('focusin', onSectionFocusIn);
            }
            this.guide.cleanups.push(() => {
                document.removeEventListener('keydown', onEsc);
                window.removeEventListener('kdmp-speech-ended', onSpeechEnd);
                if (this.guide.sectionEl) {
                    this.guide.sectionEl.removeEventListener('focusin', onSectionFocusIn);
                }
            });
        },

        clearStepListeners() {
            clearTimeout(this.guide.advanceTimer);
            if (this.guide.currentStepEl) {
                this.highlightStep(this.guide.currentStepEl, false);
            }
            if (typeof this.guide.stepCleanup === 'function') {
                this.guide.stepCleanup();
                this.guide.stepCleanup = null;
            }
            this.guide.currentStepEl = null;
            this.guide.dirty = false;
        },

        scheduleAdvance(delayMs = 1800) {
            if (!this.guide.active) return;
            clearTimeout(this.guide.advanceTimer);
            const expectedStep = this.guide.currentStepEl;
            this.guide.advanceTimer = setTimeout(() => {
                if (!this.guide.active || this.guide.currentStepEl !== expectedStep) return;
                if (this.isStepListening(expectedStep)) return;
                this.advanceStep(0);
            }, delayMs);
        },

        advanceStep(delayMs = 0) {
            if (!this.guide.active || this.guide.advancing) return;
            clearTimeout(this.guide.advanceTimer);
            if (delayMs > 0) {
                this.scheduleAdvance(delayMs);
                return;
            }

            this.guide.advancing = true;
            if (this.guide.currentStepEl) {
                this.guide.visited.add(this.guide.currentStepEl);
            }
            this.clearStepListeners();

            // Jeda singkat agar DOM/Alpine (x-show) selesai update setelah pilihan radio/combobox
            setTimeout(() => {
                this.guide.advancing = false;
                if (this.guide.active) {
                    this.activateNextStep();
                }
            }, 220);
        },

        activateNextStep() {
            if (!this.guide.active) return;

            const nextStep = this.getVisibleSteps(this.guide.sectionEl).find((el) => !this.guide.visited.has(el));
            if (!nextStep) {
                this.finishSection();
                return;
            }

            this.activateStep(nextStep);
        },

        activateStep(stepEl) {
            if (!this.guide.active || !stepEl) return;

            this.guide.currentStepEl = stepEl;
            this.guide.mode = this.inferStepMode(stepEl);
            this.guide.dirty = false;
            this.guide.currentPrompt = (stepEl.getAttribute('data-tts-prompt') || '').trim();
            this.highlightStep(stepEl, true);

            try {
                stepEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            } catch (e) {}

            const focusEl = this.findPrimaryControl(stepEl);
            if (focusEl && typeof focusEl.focus === 'function' && document.activeElement !== focusEl) {
                setTimeout(() => {
                    if (!this.guide.active || this.guide.currentStepEl !== stepEl) return;
                    try {
                        focusEl.focus({ preventScroll: true });
                        if (focusEl.tagName === 'INPUT' && (focusEl.type === 'number' || focusEl.type === 'text') && typeof focusEl.select === 'function' && focusEl.value === '0') {
                            focusEl.select();
                        }
                    } catch (e) {}
                }, 120);
            }

            this.attachStepListeners(stepEl, this.guide.mode);
            this.repeatCurrentPrompt();
        },

        repeatCurrentPrompt() {
            if (!this.guide.active || !this.guide.currentPrompt) return;
            const myToken = ++this.guide.speakToken;
            this.speakUtterance(this.guide.currentPrompt, {
                onEnd: () => {
                    if (this.guide.speakToken !== myToken) return;
                }
            });
        },

        attachStepListeners(stepEl, mode) {
            const disposers = [];

            const onKeyDown = (e) => {
                if (!this.guide.active || this.guide.currentStepEl !== stepEl) return;

                if (e.key === 'Enter' && (!e.target || e.target.tagName !== 'TEXTAREA')) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (mode !== 'combobox' || !this.isStepVisible(stepEl)) {
                        this.cancelSpeechOnly();
                        this.advanceStep(0);
                    }
                    return;
                }

                if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA')) {
                    this.cancelSpeechOnly();
                }
            };

            const onInput = (e) => {
                if (!this.guide.active || this.guide.currentStepEl !== stepEl) return;
                this.cancelSpeechOnly();
                if (this.isStepListening(stepEl)) {
                    clearTimeout(this.guide.advanceTimer);
                    return;
                }

                this.guide.dirty = true;
                if (mode === 'text' && e.target && String(e.target.value || '').trim() !== '') {
                    this.scheduleAdvance(2100);
                } else if (mode === 'multi' && this.hasNonEmptyControl(stepEl)) {
                    this.scheduleAdvance(2600);
                }
            };

            const onChange = (e) => {
                if (!this.guide.active || this.guide.currentStepEl !== stepEl) return;
                if (this.isStepListening(stepEl)) return;

                if (mode === 'radio') {
                    this.cancelSpeechOnly();
                    this.advanceStep(280);
                    return;
                }
                if (mode === 'select' && e.target && String(e.target.value || '').trim() !== '') {
                    this.cancelSpeechOnly();
                    this.advanceStep(280);
                    return;
                }
                if (mode === 'multi' && this.hasNonEmptyControl(stepEl)) {
                    this.cancelSpeechOnly();
                    this.scheduleAdvance(2600);
                }
            };

            const onClick = (e) => {
                if (!this.guide.active || this.guide.currentStepEl !== stepEl) return;
                if (e.target && e.target.closest && e.target.closest('button[title*="suara" i], button[title*="dikte" i], button[title*="mikrofon" i]')) {
                    clearTimeout(this.guide.advanceTimer);
                    this.cancelSpeechOnly();
                    return;
                }
                if (mode === 'multi') {
                    setTimeout(() => {
                        if (!this.guide.active || this.guide.currentStepEl !== stepEl) return;
                        if (this.hasNonEmptyControl(stepEl)) {
                            this.scheduleAdvance(2600);
                        }
                    }, 60);
                }
            };

            const onFocusOut = () => {
                if (!this.guide.active || this.guide.currentStepEl !== stepEl) return;
                if (mode === 'combobox' || mode === 'multi' || mode === 'radio') return;
                setTimeout(() => {
                    if (!this.guide.active || this.guide.currentStepEl !== stepEl) return;
                    if (this.isStepListening(stepEl)) return;
                    if (!stepEl.contains(document.activeElement) && this.guide.dirty && this.hasNonEmptyControl(stepEl)) {
                        this.advanceStep(150);
                    }
                }, 140);
            };

            let observer = null;
            if (mode === 'combobox' && typeof MutationObserver !== 'undefined') {
                observer = new MutationObserver(() => {
                    if (!this.guide.active || this.guide.currentStepEl !== stepEl) return;
                    if (!this.isStepVisible(stepEl)) {
                        this.cancelSpeechOnly();
                        this.advanceStep(120);
                    }
                });
                observer.observe(this.guide.sectionEl || stepEl.parentNode || stepEl, {
                    attributes: true,
                    childList: true,
                    subtree: true,
                });
            }

            stepEl.addEventListener('keydown', onKeyDown, true);
            stepEl.addEventListener('input', onInput);
            stepEl.addEventListener('change', onChange);
            stepEl.addEventListener('click', onClick);
            stepEl.addEventListener('focusout', onFocusOut);

            disposers.push(() => {
                stepEl.removeEventListener('keydown', onKeyDown, true);
                stepEl.removeEventListener('input', onInput);
                stepEl.removeEventListener('change', onChange);
                stepEl.removeEventListener('click', onClick);
                stepEl.removeEventListener('focusout', onFocusOut);
                if (observer) observer.disconnect();
            });

            this.guide.stepCleanup = () => disposers.forEach((fn) => fn());
        },

        finishSection() {
            const finishedId = this.guide.id;
            this.stopGuide(true);
            const tok = ++this.guide.speakToken;
            this.activeId = finishedId;
            this.notify(true);
            const spoke = this.speakUtterance('Bagian ini selesai. Silakan lanjut ke bagian berikutnya.', {
                onEnd: () => {
                    if (this.guide.speakToken === tok && !this.guide.active) {
                        this.activeId = null;
                        this.notify(false);
                    }
                }
            });
            if (!spoke) {
                this.activeId = null;
                this.notify(false);
            }
        },

        stopGuide(keepSpeech = false) {
            clearTimeout(this.guide.advanceTimer);
            this.clearStepListeners();
            while (this.guide.cleanups.length > 0) {
                const fn = this.guide.cleanups.pop();
                try { fn(); } catch (e) {}
            }
            this.guide.active = false;
            this.guide.id = null;
            this.guide.sectionEl = null;
            this.guide.visited = new Set();
            this.guide.currentPrompt = '';
            this.guide.advancing = false;
            if (!keepSpeech) {
                this.cancelSpeechOnly();
            }
        }
    };

    window.addEventListener('pagehide', () => window.__kdmpTts.stop());
})();
</script>
@endonce
@endpush
