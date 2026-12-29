<div class="absolute inset-y-0 right-0 flex items-center pr-1.5 z-10">
    <button
        type="button"
        data-speech-mic
        @click="toggleSpeech()"
        :class="{'text-red-600 animate-pulse bg-red-100 ring-2 ring-red-400': isListening, 'text-paper-400 hover:text-padi-600 hover:bg-padi-50': !isListening}"
        class="speech-mic-btn p-1.5 rounded-lg transition-all focus:outline-none flex items-center justify-center cursor-pointer border border-transparent hover:border-paper-200 touch-manipulation"
        title="Gunakan suara untuk mengetik (Bahasa Indonesia)">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6a3 3 0 01-3 3z"></path>
        </svg>
    </button>
</div>
<div x-show="isListening" x-cloak class="absolute -bottom-5 right-0 text-[10px] font-semibold text-red-600 flex items-center gap-1 bg-white px-2 py-0.5 rounded-full shadow-sm border border-red-200 z-20 whitespace-nowrap">
    <span class="w-1.5 h-1.5 rounded-full bg-red-500 animate-ping"></span>
    Mendengarkan...
</div>
