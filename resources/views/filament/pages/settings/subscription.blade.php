<x-filament-panels::page>
    @php
        $rp = fn ($n) => $n > 0 ? 'Rp '.number_format((float) $n, 0, ',', '.') : 'Gratis';
        $limitText = fn ($used, $limit) => $limit === null ? "{$used} · tanpa batas" : "{$used} / {$limit}";
    @endphp

    {{-- Paket aktif --}}
    <div class="mb-6 overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-4 px-6 py-5 gradient-bg text-white">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-white/80">Paket aktif</p>
                <p class="mt-1 text-3xl font-black">{{ $planName }}</p>
                <p class="mt-1 text-sm text-white/90">
                    @if($tenant->plan_expires_at && $planKey !== \App\Services\Plan::FREE)
                        {{ $tenant->plan_trial ? 'Masa coba' : 'Berlaku' }} sampai {{ $tenant->plan_expires_at->timezone($tenant->timezone ?: config('app.timezone'))->locale('id')->translatedFormat('d F Y') }}
                        &middot; {{ $daysLeft }} hari lagi
                    @elseif($tenant->plan_expires_at)
                        Paket {{ config("plans.plans.{$tenant->plan}.name", $tenant->plan) }} berakhir {{ $tenant->plan_expires_at->locale('id')->translatedFormat('d F Y') }}; sekarang memakai paket Gratis
                    @else
                        Tanpa batas waktu
                    @endif
                </p>
            </div>
            <a href="{{ $upgradeUrl }}" target="_blank" class="btn btn-md whitespace-nowrap bg-white text-gray-900 hover:bg-gray-100">
                <x-heroicon-o-chat-bubble-left-right class="h-4 w-4" />
                Upgrade lewat WhatsApp
            </a>
        </div>
        <div class="grid gap-4 px-6 py-5 sm:grid-cols-3">
            @foreach(['products' => 'Produk', 'tables' => 'Meja', 'users' => 'Pengguna'] as $key => $label)
                @php $limit = $limits[$key]; $used = $usage[$key]; $pct = $limit ? min(100, (int) round($used / max(1, $limit) * 100)) : 0; @endphp
                <div>
                    <div class="flex items-center justify-between text-sm">
                        <span class="font-medium text-gray-700 dark:text-gray-300">{{ $label }}</span>
                        <span class="text-gray-500">{{ $limitText($used, $limit) }}</span>
                    </div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                        <div class="h-2 rounded-full {{ $pct >= 90 ? 'bg-red-500' : 'gradient-bg' }}" style="width: {{ $limit ? $pct : 100 }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Perbandingan paket --}}
    <div class="grid gap-4 lg:grid-cols-3">
        @foreach($plans as $key => $plan)
            @php $active = $key === $planKey; @endphp
            <div class="flex flex-col rounded-2xl border bg-white p-6 shadow-sm dark:bg-gray-900 {{ $active ? 'border-primary-500 ring-2 ring-primary-500/30' : 'border-gray-200 dark:border-gray-700' }}">
                <div class="flex items-center justify-between">
                    <p class="text-lg font-bold text-gray-900 dark:text-white">{{ $plan['name'] }}</p>
                    @if($active)
                        <span class="rounded-full gradient-bg px-2.5 py-0.5 text-xs font-semibold text-white">Paket Anda</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-gray-500">{{ $plan['tagline'] }}</p>
                <p class="mt-4 text-2xl font-black text-gray-900 dark:text-white">{{ $rp($plan['price_month']) }}@if($plan['price_month'] > 0)<span class="text-sm font-medium text-gray-500">/bulan</span>@endif</p>
                @if($plan['price_year'] > 0)
                    <p class="text-xs text-gray-500">atau {{ $rp($plan['price_year']) }}/tahun (hemat 2 bulan)</p>
                @endif
                <ul class="mt-5 space-y-2 text-sm text-gray-700 dark:text-gray-300">
                    <li>{{ $plan['limits']['users'] ?? 'Tak terbatas' }} pengguna &middot; {{ $plan['limits']['products'] ?? 'tak terbatas' }} produk &middot; {{ $plan['limits']['tables'] ?? 'tak terbatas' }} meja</li>
                    <li>Laporan {{ $plan['limits']['report_days'] ? $plan['limits']['report_days'].' hari terakhir' : 'tanpa batas' }}</li>
                    <li>POS, struk termal, QRIS, aplikasi PWA</li>
                    @foreach($featureLabels as $feature => $label)
                        <li class="flex items-start gap-2 {{ in_array($feature, $plan['features'], true) ? '' : 'text-gray-400 line-through dark:text-gray-600' }}">
                            @if(in_array($feature, $plan['features'], true))
                                <x-heroicon-s-check-circle class="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                            @else
                                <x-heroicon-o-minus-circle class="mt-0.5 h-4 w-4 shrink-0 text-gray-300" />
                            @endif
                            <span>{{ $label }}</span>
                        </li>
                    @endforeach
                </ul>
                @unless($active)
                    <a href="{{ $upgradeUrl }}" target="_blank" class="btn btn-secondary btn-md mt-6 w-full">Pilih {{ $plan['name'] }}</a>
                @endunless
            </div>
        @endforeach
    </div>
    <p class="mt-4 text-xs text-gray-500">Fitur bertanda "belum tersedia" di paket akan aktif otomatis begitu dirilis. Pembayaran langganan saat ini lewat transfer setelah konfirmasi WhatsApp.</p>
</x-filament-panels::page>
