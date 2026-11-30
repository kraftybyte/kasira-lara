@php
    $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    $status = $snapshot['status'];
@endphp
<div wire:poll.2s class="flex min-h-screen flex-col bg-gray-950 p-6 text-gray-100">
    <div class="flex items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            @if($logoUrl)
                <img src="{{ $logoUrl }}" alt="" class="h-12 w-12 rounded-xl bg-white object-contain p-1">
            @else
                <div class="flex h-12 w-12 items-center justify-center rounded-xl gradient-bg text-xl font-bold text-white">{{ mb_substr($storeName, 0, 1) }}</div>
            @endif
            <div>
                <p class="text-xl font-bold text-white">{{ $storeName }}</p>
                <p class="text-sm text-gray-400">Layar pelanggan</p>
            </div>
        </div>
        <span class="text-2xl font-bold text-white">{{ $tenant->now()->format('H:i') }}</span>
    </div>

    <div class="flex flex-1 items-stretch py-8">
        @if($status === 'paid')
            @php $paid = $snapshot['paid']; @endphp
            <div class="m-auto w-full max-w-2xl text-center">
                <div class="mx-auto flex h-28 w-28 items-center justify-center rounded-full bg-emerald-500 text-white shadow-2xl shadow-emerald-500/40 pop-in">
                    <x-heroicon-o-check class="h-16 w-16" />
                </div>
                <h1 class="mt-8 text-5xl font-black text-white">Terima kasih!</h1>
                <p class="mt-3 text-xl text-gray-400">Pembayaran diterima &middot; {{ $paid['invoice'] }}</p>
                <div class="mx-auto mt-8 grid max-w-xl grid-cols-3 gap-3">
                    <div class="rounded-2xl bg-gray-900 p-4"><p class="text-sm text-gray-400">Total</p><p class="mt-1 text-2xl font-bold text-white">{{ $rp($paid['total']) }}</p></div>
                    <div class="rounded-2xl bg-gray-900 p-4"><p class="text-sm text-gray-400">Dibayar</p><p class="mt-1 text-2xl font-bold text-white">{{ $rp($paid['paid']) }}</p></div>
                    <div class="rounded-2xl bg-gray-900 p-4"><p class="text-sm text-gray-400">Kembalian</p><p class="mt-1 text-2xl font-bold text-emerald-400">{{ $rp($paid['change']) }}</p></div>
                </div>
            </div>
        @elseif($status === 'idle')
            <div class="m-auto text-center">
                <p class="text-5xl font-black text-white">Selamat datang</p>
                <p class="mt-4 text-2xl text-gray-400">{{ $storeName }}</p>
                <p class="mt-10 text-base text-gray-500">Pesanan Anda akan tampil di sini</p>
            </div>
        @else
            <div class="grid w-full gap-6 lg:grid-cols-5">
                {{-- Daftar pesanan --}}
                <div class="rounded-3xl bg-gray-900 p-6 lg:col-span-3">
                    <p class="text-sm font-semibold uppercase tracking-wider text-gray-400">Pesanan Anda</p>
                    <div class="mt-4 divide-y divide-gray-800">
                        @foreach($snapshot['items'] as $item)
                            <div class="flex items-start justify-between gap-4 py-3">
                                <div class="min-w-0">
                                    <p class="text-xl font-semibold text-white">{{ $item['name'] }}</p>
                                    <p class="text-sm text-gray-400">{{ rtrim(rtrim(number_format($item['quantity'], 2, ',', '.'), '0'), ',') }} &times; {{ $rp($item['unit_price']) }}@if($item['modifiers']) &middot; {{ implode(', ', $item['modifiers']) }}@endif</p>
                                    @if($item['promo'])
                                        <span class="mt-1 inline-block rounded-full bg-emerald-500/20 px-2 py-0.5 text-xs font-medium text-emerald-300">{{ $item['promo'] }}</span>
                                    @endif
                                </div>
                                <p class="shrink-0 text-xl font-bold text-white">{{ $rp($item['total']) }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Total atau QR --}}
                <div class="flex flex-col rounded-3xl bg-gray-900 p-6 lg:col-span-2">
                    @if($status === 'qris' && $snapshot['qr'])
                        <p class="text-center text-sm font-semibold uppercase tracking-wider text-gray-400">Scan untuk bayar</p>
                        <img src="{{ $snapshot['qr'] }}" alt="QRIS" class="mx-auto mt-4 w-full max-w-xs rounded-2xl bg-white p-3">
                        <p class="mt-4 text-center text-lg text-gray-300">QRIS &middot; semua aplikasi pembayaran</p>
                    @else
                        <div class="space-y-2 text-lg">
                            @if($snapshot['discount'] > 0)
                                <div class="flex justify-between text-gray-400"><span>Harga</span><span>{{ $rp($snapshot['gross']) }}</span></div>
                                <div class="flex justify-between text-emerald-400"><span>Diskon{{ $snapshot['discount_label'] ? ' · '.$snapshot['discount_label'] : '' }}</span><span>&minus; {{ $rp($snapshot['discount']) }}</span></div>
                            @endif
                            @if($snapshot['tax'] > 0)
                                <div class="flex justify-between text-gray-400"><span>PPN (termasuk)</span><span>{{ $rp($snapshot['tax']) }}</span></div>
                            @endif
                            @if($snapshot['fee'] > 0)
                                <div class="flex justify-between text-gray-400"><span>Biaya layanan</span><span>{{ $rp($snapshot['fee']) }}</span></div>
                            @endif
                        </div>
                    @endif
                    <div class="mt-auto border-t border-gray-800 pt-5">
                        <p class="text-sm font-semibold uppercase tracking-wider text-gray-400">Total</p>
                        <p class="mt-1 text-5xl font-black text-white">{{ $rp($snapshot['total']) }}</p>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
