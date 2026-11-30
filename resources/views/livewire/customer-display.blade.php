@php
    $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    $status = $snapshot['status'];
    $now = $tenant->now()->locale('id');
@endphp
<div wire:poll.2s class="relative flex min-h-screen flex-col overflow-hidden p-8 text-gray-100" style="background: radial-gradient(55% 45% at 8% 0%, rgba(239,68,68,.22), transparent 62%), radial-gradient(45% 40% at 100% 100%, rgba(249,115,22,.2), transparent 60%), #070a12;">
    {{-- Kepala: identitas toko dan jam --}}
    <div class="flex items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            {{-- Kalau ada logo, logo saja yang mewakili toko; nama toko tidak diulang sebagai teks --}}
            @if($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $storeName }}" class="h-14 w-auto max-w-[14rem] object-contain">
                <p class="text-sm text-gray-400">{{ $now->translatedFormat('l, d F Y') }}</p>
            @else
                <div class="flex h-14 w-14 items-center justify-center rounded-2xl gradient-bg text-2xl font-black text-white shadow-lg shadow-red-500/30">{{ mb_substr($storeName, 0, 1) }}</div>
                <div>
                    <p class="text-2xl font-bold tracking-tight text-white">{{ $storeName }}</p>
                    <p class="text-sm text-gray-400">{{ $now->translatedFormat('l, d F Y') }}</p>
                </div>
            @endif
        </div>
        <span class="text-4xl font-light tabular-nums tracking-tight text-white">{{ $now->format('H:i') }}</span>
    </div>

    <div class="flex flex-1 py-8">
        @if($status === 'paid')
            @php $paid = $snapshot['paid']; @endphp
            <div wire:key="state-paid" class="fade-up m-auto w-full max-w-3xl text-center">
                <div class="relative mx-auto h-36 w-36">
                    <div class="glow-pulse absolute inset-0 rounded-full bg-emerald-500/40 blur-2xl"></div>
                    <div class="pop-in relative flex h-36 w-36 items-center justify-center rounded-full bg-emerald-500 text-white shadow-2xl shadow-emerald-500/40">
                        <x-heroicon-o-check class="h-20 w-20" />
                    </div>
                </div>
                <h1 class="mt-10 text-6xl font-black tracking-tight text-white">Terima kasih!</h1>
                <p class="mt-3 text-2xl text-gray-400">Pembayaran diterima, sampai jumpa lagi</p>
                <div class="mx-auto mt-10 grid max-w-2xl grid-cols-3 gap-4">
                    <div class="rounded-3xl border border-white/10 bg-white/5 p-5 backdrop-blur"><p class="text-sm uppercase tracking-wider text-gray-400">Total</p><p class="mt-2 text-3xl font-bold text-white">{{ $rp($paid['total']) }}</p></div>
                    <div class="rounded-3xl border border-white/10 bg-white/5 p-5 backdrop-blur"><p class="text-sm uppercase tracking-wider text-gray-400">Dibayar</p><p class="mt-2 text-3xl font-bold text-white">{{ $rp($paid['paid']) }}</p></div>
                    <div class="rounded-3xl border border-emerald-400/30 bg-emerald-500/10 p-5 backdrop-blur"><p class="text-sm uppercase tracking-wider text-emerald-300">Kembalian</p><p class="mt-2 text-3xl font-bold text-emerald-300">{{ $rp($paid['change']) }}</p></div>
                </div>
                @if(($paid['points'] ?? 0) > 0)
                    <p class="mx-auto mt-6 inline-flex items-center gap-2 rounded-full border border-amber-400/40 bg-amber-500/10 px-5 py-2 text-lg font-semibold text-amber-300">
                        <x-heroicon-s-star class="h-5 w-5" /> +{{ number_format($paid['points']) }} poin member
                    </p>
                @endif
                <p class="mt-8 text-sm text-gray-500">{{ $paid['invoice'] }}</p>
            </div>
        @elseif($status === 'idle')
            <div wire:key="state-idle" class="fade-up m-auto w-full max-w-3xl text-center">
                @if($logoUrl)
                    {{-- Logo apa adanya: tanpa kotak, sudut, atau bayangan --}}
                    <img src="{{ $logoUrl }}" alt="" class="mx-auto h-40 w-auto max-w-sm object-contain">
                @else
                    <div class="relative mx-auto h-32 w-32">
                        <div class="glow-pulse absolute inset-0 rounded-full gradient-bg opacity-60 blur-2xl"></div>
                        <div class="relative flex h-32 w-32 items-center justify-center rounded-3xl gradient-bg text-6xl font-black text-white shadow-2xl">{{ mb_substr($storeName, 0, 1) }}</div>
                    </div>
                @endif
                <p class="mt-10 text-lg font-semibold uppercase tracking-[0.3em] text-gray-400">Selamat datang</p>
                @unless($logoUrl)
                    <h1 class="mt-3 text-6xl font-black tracking-tight text-white">{{ $storeName }}</h1>
                @endunless
                @if($promos !== [])
                    <div class="mt-10 rounded-3xl border border-white/10 bg-white/5 p-6 text-left backdrop-blur">
                        <p class="text-sm font-semibold uppercase tracking-wider text-orange-300">Promo hari ini</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach($promos as $promo)
                                <span class="rounded-full border border-orange-400/40 bg-orange-500/10 px-4 py-1.5 text-lg font-semibold text-white">{{ $promo }}</span>
                            @endforeach
                        </div>
                    </div>
                @else
                    <p class="mt-10 text-xl text-gray-500">Pesanan Anda akan tampil di sini</p>
                @endif
            </div>
        @else
            <div wire:key="state-{{ $status }}" class="fade-up grid w-full gap-6 lg:grid-cols-5">
                {{-- Daftar pesanan --}}
                <div class="rounded-3xl border border-white/10 bg-white/5 p-6 backdrop-blur lg:col-span-3">
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-semibold uppercase tracking-wider text-gray-400">Pesanan Anda</p>
                        <p class="text-sm text-gray-500">{{ count($snapshot['items']) }} item</p>
                    </div>
                    <div class="mt-4 divide-y divide-white/10">
                        @foreach($snapshot['items'] as $item)
                            <div class="flex items-center gap-4 py-3.5">
                                @if($images[$item['product_id'] ?? 0] ?? null)
                                    <img src="{{ $images[$item['product_id']] }}" alt="" class="h-16 w-16 shrink-0 rounded-2xl object-cover shadow-lg shadow-black/40">
                                @else
                                    <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl border border-white/10 bg-white/5 text-2xl font-bold text-gray-300">{{ mb_substr($item['name'], 0, 1) }}</div>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-2xl font-semibold text-white">{{ $item['name'] }}</p>
                                    <p class="mt-0.5 text-base text-gray-400">{{ $qty($item['quantity']) }} &times; {{ $rp($item['unit_price']) }}@if($item['modifiers']) &middot; {{ implode(', ', $item['modifiers']) }}@endif</p>
                                    @if($item['promo'])
                                        <span class="mt-1.5 inline-block rounded-full border border-emerald-400/40 bg-emerald-500/10 px-2.5 py-0.5 text-sm font-medium text-emerald-300">{{ $item['promo'] }}</span>
                                    @endif
                                </div>
                                <p class="shrink-0 text-2xl font-bold text-white">{{ $rp($item['total']) }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Total atau QR --}}
                <div class="flex flex-col gap-4 lg:col-span-2">
                    @if($status === 'qris' && $snapshot['qr'])
                        {{-- Nominal ikut di kartu QR supaya QR dan total selalu terlihat tanpa menggulir --}}
                        <div class="flex flex-1 flex-col rounded-3xl border border-white/10 bg-white/5 p-6 text-center backdrop-blur">
                            <p class="text-sm font-semibold uppercase tracking-wider text-gray-400">Scan untuk bayar</p>
                            <p class="mt-2 text-5xl font-black tracking-tight text-white">{{ $rp($snapshot['total']) }}</p>
                            <div class="mx-auto mt-4 w-full max-w-[250px] rounded-3xl bg-white p-3 shadow-2xl shadow-black/50">
                                <img src="{{ $snapshot['qr'] }}" alt="QRIS" class="w-full">
                            </div>
                            <p class="mt-4 flex items-center justify-center gap-2 text-base text-gray-300">
                                <span class="glow-pulse inline-block h-2.5 w-2.5 rounded-full bg-orange-400"></span> Menunggu pembayaran QRIS
                            </p>
                            <p class="mt-1 text-sm text-gray-500">GoPay, OVO, DANA, ShopeePay, m-banking</p>
                        </div>
                    @else
                        <div class="rounded-3xl border border-white/10 bg-white/5 p-6 backdrop-blur">
                            <div class="space-y-3 text-xl">
                                @if($snapshot['discount'] > 0)
                                    <div class="flex justify-between text-gray-400"><span>Harga</span><span>{{ $rp($snapshot['gross']) }}</span></div>
                                    <div class="flex justify-between text-emerald-300"><span>Diskon{{ $snapshot['discount_label'] ? ' · '.$snapshot['discount_label'] : '' }}</span><span>&minus; {{ $rp($snapshot['discount']) }}</span></div>
                                @endif
                                @if($snapshot['tax'] > 0)
                                    <div class="flex justify-between text-gray-400"><span>PPN (sudah termasuk)</span><span>{{ $rp($snapshot['tax']) }}</span></div>
                                @endif
                                @if($snapshot['fee'] > 0)
                                    <div class="flex justify-between text-gray-400"><span>Biaya layanan</span><span>{{ $rp($snapshot['fee']) }}</span></div>
                                @endif
                                @if($snapshot['discount'] <= 0 && $snapshot['tax'] <= 0 && $snapshot['fee'] <= 0)
                                    <p class="text-base text-gray-500">Harga sudah termasuk pajak</p>
                                @endif
                            </div>
                        </div>
                    @endif
                    @if($status !== 'qris')
                        <div class="mt-auto rounded-3xl p-6 text-white shadow-2xl shadow-red-500/30 gradient-bg">
                            <p class="text-sm font-semibold uppercase tracking-wider text-white/80">Total</p>
                            <p class="mt-1 text-6xl font-black tracking-tight">{{ $rp($snapshot['total']) }}</p>
                            @if($snapshot['discount'] > 0)
                                <p class="mt-2 text-base font-medium text-white/90">Anda hemat {{ $rp($snapshot['discount']) }}</p>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>

    <p class="text-center text-xs text-gray-600">Layar pelanggan &middot; Kasira</p>
</div>
