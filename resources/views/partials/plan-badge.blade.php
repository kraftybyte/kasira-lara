@use('App\Services\Plan')

@php
    $tenant = \Filament\Facades\Filament::getTenant();
@endphp

@if ($tenant instanceof \App\Models\Tenant)
    @php
        // Tingkatan dihitung dari urutan paket di config/plans.php, bukan dari namanya: pertama = gratis, terakhir = tertinggi.
        $keys = array_keys(Plan::all());
        $rank = (int) array_search(Plan::key($tenant), $keys, true);
        $tier = $rank === 0 ? 'free' : ($rank === count($keys) - 1 ? 'top' : 'mid');
        $style = match ($tier) {
            'top' => 'border-yellow-300 bg-gradient-to-b from-red-500 via-red-600 to-red-800 text-yellow-300 shadow-[inset_0_1px_0_rgba(255,255,255,0.45),0_1px_2px_rgba(0,0,0,0.3)]',
            'mid' => 'border-sky-300 bg-gradient-to-b from-sky-500 to-indigo-600 text-white',
            default => 'border-gray-900 text-gray-900 dark:border-white dark:text-white',
        };
    @endphp

    <span data-tier="{{ $tier }}" title="Paket {{ Plan::name($tenant) }}" class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $style }}">
        @if ($tier === 'top')
            <svg viewBox="0 0 24 24" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true"><path d="M3 7l4.5 4L12 4l4.5 7L21 7l-2 11H5L3 7zm2 13h14v2H5v-2z"/></svg>
        @endif
        {{ Plan::name($tenant) }}
    </span>
@endif
