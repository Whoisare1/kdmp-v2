<x-layouts.app :title="$title" eyebrow="Input Data Komoditas">
    @if(session('success'))
        <div class="max-w-3xl mx-auto mb-4 rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-800 shadow-xs">
            {{ session('success') }}
        </div>
    @endif

    @include('pendataan.potensi._dynamic_form')
</x-layouts.app>
