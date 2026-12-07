{{-- Baris ini ada di kolom produk (keranjang setinggi halaman): satu baris di layar lebar, tombol turun ke baris kedua di layar sempit --}}
<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
    {{-- Left: Title --}}
    <div class="shrink-0">
        <h1 class="text-xl font-bold leading-tight text-gray-900 dark:text-white">Kasir</h1>
        <p class="whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">{{ filament()->getTenant()?->name ?? 'Kasir' }}</p>
    </div>

    {{-- Right: Stats + Actions --}}
    <div class="flex flex-wrap items-center gap-2">
        {{-- Status internet: transaksi tidak bisa disimpan saat putus --}}
        <span x-data="{ online: navigator.onLine }" x-on:online.window="online = true" x-on:offline.window="online = false" class="flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium" :class="online ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' : 'bg-red-100 text-red-700'" :title="online ? 'Terhubung ke internet' : 'Tidak ada internet: transaksi tidak bisa disimpan'">
            <span class="h-2 w-2 rounded-full" :class="online ? 'bg-emerald-500' : 'animate-pulse bg-red-500'"></span>
            <span x-text="online ? 'Online' : 'Offline'"></span>
        </span>

        {{-- Stats Pills - Hidden on mobile --}}
        <div class="hidden xl:flex items-center gap-2 whitespace-nowrap rounded-full bg-white px-3 py-2 shadow-sm ring-1 ring-gray-200/50 dark:bg-gray-800 dark:ring-gray-700/50">
            <div class="flex items-center gap-1.5" title="Meja tersedia" aria-label="{{ $availableTables->count() }} meja tersedia">
                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-400">
                    <x-heroicon-o-check class="h-3 w-3" />
                </span>
                <span class="text-sm font-bold text-gray-900 dark:text-white">{{ $availableTables->count() }}</span>
                <span class="hidden text-xs text-gray-500 2xl:inline dark:text-gray-400">Tersedia</span>
            </div>

            <div class="h-4 w-px bg-gray-200 dark:bg-gray-700"></div>

            <div class="flex items-center gap-1.5" title="Meja terpakai" aria-label="{{ $activeTables->count() }} meja terpakai">
                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-red-100 text-red-600 dark:bg-red-500/20 dark:text-red-400">
                    <x-heroicon-o-users class="h-3 w-3" />
                </span>
                <span class="text-sm font-bold text-gray-900 dark:text-white">{{ $activeTables->count() }}</span>
                <span class="hidden text-xs text-gray-500 2xl:inline dark:text-gray-400">Terpakai</span>
            </div>
        </div>

        {{-- Quick Actions --}}
        <div class="flex items-center gap-2">
            @include('partials.printer-menu', ['mode' => 'pos'])
            @if($url = $this->customerDisplayUrl())
                <a href="{{ $url }}" target="_blank" class="btn btn-secondary btn-md whitespace-nowrap" title="Layar pelanggan: buka di tab kedua atau tablet menghadap pembeli">
                    <x-heroicon-o-tv class="h-4 w-4" />
                    <span class="hidden sm:inline">Layar pelanggan</span>
                </a>
            @endif
            <a href="{{ url('/admin/' . filament()->getTenant()?->slug . '/tables-overview') }}" class="btn btn-secondary btn-md whitespace-nowrap" title="Cek Meja" aria-label="Cek Meja">
                <x-heroicon-o-archive-box class="h-4 w-4" />
                <span class="hidden xl:inline">Cek Meja</span>
            </a>
            <a href="{{ url('/admin/' . filament()->getTenant()?->slug . '/pos') }}" class="btn btn-ghost btn-md whitespace-nowrap" title="Mulai baru" aria-label="Mulai baru">
                <x-heroicon-o-arrow-uturn-left class="h-4 w-4" />
                <span class="hidden xl:inline">Mulai baru</span>
            </a>
        </div>
    </div>
</div>
