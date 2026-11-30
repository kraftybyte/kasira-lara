<x-filament-panels::page>
    @php
        $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
        $order = array_keys($plans);
        $activeIndex = array_search($planKey, $order, true);
        $tz = $tenant->timezone ?: config('app.timezone');
        $expires = $tenant->plan_expires_at?->timezone($tz)->locale('id');
    @endphp

    <div class="space-y-6">
        {{-- Paket aktif + pemakaian --}}
        <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-wrap items-center justify-between gap-4 px-6 py-5">
                <div class="flex items-center gap-4">
                    <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl text-white gradient-bg">
                        <x-heroicon-o-sparkles class="h-7 w-7" />
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-2xl font-black text-gray-900 dark:text-white">Paket {{ $planName }}</p>
                            @if($tenant->plan_trial && $planKey !== \App\Services\Plan::FREE)
                                <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-500/20 dark:text-amber-300">Masa coba</span>
                            @endif
                        </div>
                        <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                            @if($expires && $planKey !== \App\Services\Plan::FREE)
                                Berlaku sampai {{ $expires->translatedFormat('d F Y') }} &middot; <span class="{{ $daysLeft <= 3 ? 'font-semibold text-red-600' : '' }}">{{ $daysLeft }} hari lagi</span>
                            @elseif($expires)
                                Paket {{ config("plans.plans.{$tenant->plan}.name", $tenant->plan) }} berakhir {{ $expires->translatedFormat('d F Y') }}, sekarang memakai paket Gratis
                            @else
                                Tanpa batas waktu
                            @endif
                        </p>
                    </div>
                </div>
                <a href="{{ $upgradeUrl }}" target="_blank" class="btn btn-primary btn-md whitespace-nowrap">
                    <x-heroicon-o-chat-bubble-left-right class="h-4 w-4" />
                    {{ $planKey === 'bisnis' ? 'Hubungi kami' : 'Upgrade paket' }}
                </a>
            </div>
            <div class="grid gap-px border-t border-gray-100 bg-gray-100 sm:grid-cols-3 dark:border-gray-800 dark:bg-gray-800">
                @foreach(['products' => 'Produk', 'tables' => 'Meja', 'users' => 'Pengguna'] as $key => $label)
                    @php $limit = $limits[$key]; $used = $usage[$key]; $pct = $limit ? min(100, (int) round($used / max(1, $limit) * 100)) : null; @endphp
                    <div class="bg-white px-6 py-4 dark:bg-gray-900">
                        <p class="text-xs font-medium uppercase tracking-wider text-gray-500">{{ $label }}</p>
                        <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ $used }}<span class="text-sm font-medium text-gray-500"> / {{ $limit ?? 'tak terbatas' }}</span></p>
                        @if($pct !== null)
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                                <div class="h-1.5 rounded-full {{ $pct >= 90 ? 'bg-red-500' : 'bg-emerald-500' }}" style="width: {{ $pct }}%"></div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Pilihan paket --}}
        <div class="grid gap-4 md:grid-cols-3">
            @foreach($plans as $key => $plan)
                @php $index = array_search($key, $order, true); $active = $key === $planKey; @endphp
                <div class="relative flex flex-col rounded-2xl border bg-white p-6 shadow-sm dark:bg-gray-900 {{ $active ? 'border-primary-500 ring-2 ring-primary-500/20' : 'border-gray-200 dark:border-gray-700' }}">
                    @if($active)
                        <span class="absolute -top-3 left-6 rounded-full px-3 py-1 text-xs font-semibold text-white gradient-bg">Paket Anda</span>
                    @endif
                    <p class="text-lg font-bold text-gray-900 dark:text-white">{{ $plan['name'] }}</p>
                    <p class="mt-0.5 text-sm text-gray-500">{{ $plan['tagline'] }}</p>
                    <p class="mt-5 text-3xl font-black text-gray-900 dark:text-white">{{ $rp($plan['price_month']) }}<span class="text-sm font-medium text-gray-500">/bulan</span></p>
                    <p class="mt-1 text-xs text-gray-500">{{ $plan['price_year'] > 0 ? $rp($plan['price_year']).'/tahun, hemat 2 bulan' : 'Selamanya gratis' }}</p>
                    <dl class="mt-5 space-y-2 text-sm">
                        @foreach(['users' => 'Pengguna', 'products' => 'Produk', 'tables' => 'Meja'] as $limitKey => $limitLabel)
                            <div class="flex justify-between"><dt class="text-gray-500">{{ $limitLabel }}</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ $plan['limits'][$limitKey] ?? 'Tak terbatas' }}</dd></div>
                        @endforeach
                        <div class="flex justify-between"><dt class="text-gray-500">Riwayat laporan</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ $plan['limits']['report_days'] ? $plan['limits']['report_days'].' hari' : 'Tak terbatas' }}</dd></div>
                    </dl>
                    <div class="mt-auto pt-6">
                        @if($active)
                            <span class="btn btn-md w-full cursor-default border-2 border-primary-500 bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">
                                <x-heroicon-s-check-circle class="h-4 w-4" /> Paket aktif
                            </span>
                        @elseif($index > $activeIndex)
                            <a href="{{ $upgradeUrl }}" target="_blank" class="btn btn-primary btn-md w-full">Upgrade ke {{ $plan['name'] }}</a>
                        @else
                            <a href="{{ $upgradeUrl }}" target="_blank" class="btn btn-md w-full border-2 border-gray-300 bg-white text-gray-700 hover:border-gray-400 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">Hubungi kami</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Perbandingan fitur --}}
        <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 text-left dark:bg-gray-800/60">
                            <th class="border-b-2 border-gray-200 px-6 py-3 font-semibold text-gray-700 dark:border-gray-700 dark:text-gray-300">Fitur</th>
                            @foreach($plans as $key => $plan)
                                <th class="border-b-2 border-l border-gray-200 px-4 py-3 text-center font-semibold dark:border-gray-700 {{ $key === $planKey ? 'bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-300' : 'text-gray-700 dark:text-gray-300' }}">{{ $plan['name'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="border-b border-gray-200 px-6 py-3 text-gray-700 dark:border-gray-700 dark:text-gray-300">POS, struk termal, QRIS, aplikasi PWA</td>
                            @foreach($plans as $key => $plan)
                                <td class="border-b border-l border-gray-200 px-4 py-3 text-center dark:border-gray-700 {{ $key === $planKey ? 'bg-primary-50/50 dark:bg-primary-500/5' : '' }}"><x-heroicon-s-check-circle class="mx-auto h-5 w-5 text-emerald-500" /></td>
                            @endforeach
                        </tr>
                        @foreach($featureLabels as $feature => $label)
                            <tr>
                                <td class="border-b border-gray-200 px-6 py-3 text-gray-700 dark:border-gray-700 dark:text-gray-300">{{ $label }}</td>
                                @foreach($plans as $key => $plan)
                                    <td class="border-b border-l border-gray-200 px-4 py-3 text-center dark:border-gray-700 {{ $key === $planKey ? 'bg-primary-50/50 dark:bg-primary-500/5' : '' }}">
                                        @if(in_array($feature, $plan['features'], true))
                                            <x-heroicon-s-check-circle class="mx-auto h-5 w-5 text-emerald-500" />
                                        @else
                                            <span class="text-gray-400 dark:text-gray-500">&mdash;</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="border-t border-gray-100 px-6 py-3 text-xs text-gray-500 dark:border-gray-800">Pembayaran langganan lewat transfer setelah konfirmasi WhatsApp; paket aktif begitu pembayaran diterima.</p>
        </div>
    </div>
</x-filament-panels::page>
