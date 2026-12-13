{{-- Tombol + menu printer termal. $mode: 'pos' (printer struk; checker ke printer yang sama atau printer sendiri; struk 2x) atau 'kitchen' (printer checker, cetak otomatis). --}}
@php
    $mode = $mode ?? 'pos';
    $slots = $mode === 'kitchen' ? ['checker' => 'Printer checker dapur'] : ['receipt' => 'Printer struk', 'checker' => 'Printer checker'];
    // Satu centang per mode: dapur = cetak otomatis saat pesanan masuk, kasir = struk 2 rangkap
    [$autoKey, $autoOn, $autoOff, $autoDefault] = $mode === 'kitchen' ? ['kasira.kitchen.autoprint', '1', '0', '1'] : ['kasira.pos.copies', '2', '1', '1'];
@endphp
<div
    x-data="{ open: false, error: null, busy: null, st: {},
        labels: { @foreach ($slots as $slot => $label) '{{ $slot }}': '{{ $label }}', @endforeach },
        kitchen: {{ $mode === 'kitchen' ? 'true' : 'false' }},
        separate: localStorage.getItem('kasira.printer.checker') === 'separate',
        setSeparate(v) { this.separate = v; localStorage.setItem('kasira.printer.checker', v ? 'separate' : 'same'); this.sync(); },
        auto: (localStorage.getItem('{{ $autoKey }}') ?? '{{ $autoDefault }}') === '{{ $autoOn }}',
        toggleAuto() { this.auto = ! this.auto; localStorage.setItem('{{ $autoKey }}', this.auto ? '{{ $autoOn }}' : '{{ $autoOff }}'); },
        shown() { return Object.keys(this.labels).filter(s => s !== 'checker' || this.kitchen || this.separate); },
        init() { this.sync(); window.addEventListener('printer-changed', () => this.sync()); },
        sync() { const p = window.KasiraPrinter; this.st = Object.fromEntries(['receipt', 'checker'].map(s => [s, { connected: !!(p && p.connected(s)), known: !!(p && p.known(s)), name: p ? p.slots[s].name : null, width: p ? p.width(s) : 32 }])); },
        async reconnect(slot) { this.error = null; this.busy = slot; try { if (! await window.KasiraPrinter.reconnect(slot, 99)) this.error = 'Printer belum menjawab. Pastikan printer menyala dan dekat, lalu coba lagi.'; } finally { this.busy = null; } },
        any() { return this.shown().some(s => this.st[s]?.connected); },
        title() { return this.shown().map(s => this.labels[s] + ': ' + (this.st[s]?.connected ? this.st[s].name : 'belum terhubung')).join(' · '); },
        async pair(slot, kind) { this.error = null; this.busy = slot; try { const ok = kind === 'usb' ? await window.KasiraPrinter.pairUsb(slot) : await window.KasiraPrinter.pairBle(slot); if (!ok) this.error = 'Printer tidak bisa dibuka. Di Windows, printer USB biasanya dipegang driver bawaan: pakai Bluetooth, atau ganti drivernya ke WinUSB.'; } catch (e) { this.error = e.message; } finally { this.busy = null; } },
        setWidth(slot, w) { window.KasiraPrinter.setWidth(w, slot); this.sync(); },
        test(slot) { window.KasiraPrinter.print(['Tes cetak Kasira', new Date().toLocaleString('id-ID'), '', 'Printer siap dipakai'], { slot }).catch(e => this.error = e.message); } }"
    class="relative"
    @click.outside="open = false"
>
    {{-- Tombol ikon saja, satu titik per printer yang dipakai: merah belum terhubung, putih terhubung. Tombol hijau kalau ada printer, kuning sedang menghubungkan --}}
    <button type="button" @click="open = ! open" class="btn btn-md" :class="busy ? 'bg-amber-500 text-white' : any() ? 'bg-emerald-600 text-white' : 'btn-secondary'" :title="busy ? 'Menghubungkan printer' : title()" aria-label="Printer termal">
        <x-heroicon-o-printer class="h-4 w-4" />
        <template x-for="s in shown()" :key="s">
            <span class="h-2 w-2 shrink-0 rounded-full" :class="busy === s ? 'animate-pulse bg-white' : st[s]?.connected ? 'bg-white' : 'bg-red-500'"></span>
        </template>
    </button>
    <div x-show="open" x-cloak class="absolute right-0 z-50 mt-2 max-h-[80vh] w-[22rem] max-w-[calc(100vw-2rem)] overflow-y-auto rounded-xl border border-gray-200 bg-white p-4 text-left text-sm text-gray-700 shadow-2xl dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200">
        @foreach ($slots as $slot => $label)
            @php $checkerPos = $slot === 'checker' && $mode !== 'kitchen'; @endphp
            @if ($checkerPos)
                {{-- Checker dapur: ke printer struk (1 printer) atau printer sendiri (2 printer) --}}
                <div class="mt-4 border-t border-gray-100 pt-4 dark:border-gray-700">
                    <p class="font-semibold text-gray-900 dark:text-white">Checker dapur</p>
                    <div class="mt-2 grid grid-cols-2 gap-2 text-xs">
                        <button type="button" @click="setSeparate(false)" :class="! separate ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700'" class="rounded-lg px-2 py-2 font-semibold">1 printer, sama dengan struk</button>
                        <button type="button" @click="setSeparate(true)" :class="separate ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700'" class="rounded-lg px-2 py-2 font-semibold">2 printer, checker terpisah</button>
                    </div>
                </div>
            @endif
            <div @class(['mt-4 border-t border-gray-100 pt-4 dark:border-gray-700' => ! $loop->first && ! $checkerPos, 'mt-3' => $checkerPos]) @if ($checkerPos) x-show="separate" x-cloak @endif>
                <p class="flex items-center gap-2 font-semibold" :class="st.{{ $slot }}?.connected ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-900 dark:text-white'">
                    <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="busy === '{{ $slot }}' ? 'animate-pulse bg-amber-500' : st.{{ $slot }}?.connected ? 'bg-emerald-500' : 'bg-red-500'"></span>
                    <span x-text="busy === '{{ $slot }}' ? 'Menghubungkan…' : st.{{ $slot }}?.connected ? '{{ $label }}: ' + st.{{ $slot }}.name : st.{{ $slot }}?.known ? '{{ $label }} ' + st.{{ $slot }}.name + ' terputus' : '{{ $label }} belum terhubung'"></span>
                </p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" x-show="st.{{ $slot }}?.known && ! st.{{ $slot }}?.connected" x-cloak @click="reconnect('{{ $slot }}')" :disabled="busy" class="btn btn-primary btn-sm min-w-[8rem] flex-1 disabled:opacity-50">Sambung ulang</button>
                    <button type="button" @click="pair('{{ $slot }}', 'usb')" :disabled="busy" class="btn btn-secondary btn-sm min-w-[8rem] flex-1 disabled:opacity-50">Hubungkan USB</button>
                    <button type="button" @click="pair('{{ $slot }}', 'ble')" :disabled="busy" class="btn btn-secondary btn-sm min-w-[8rem] flex-1 disabled:opacity-50">Hubungkan Bluetooth</button>
                </div>
                <div class="mt-2 flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300">
                    <span class="mr-1">Kertas</span>
                    <button type="button" @click="setWidth('{{ $slot }}', 32)" :class="st.{{ $slot }}?.width == 32 ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700'" class="rounded-lg px-2 py-1 font-semibold">58 mm</button>
                    <button type="button" @click="setWidth('{{ $slot }}', 48)" :class="st.{{ $slot }}?.width == 48 ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700'" class="rounded-lg px-2 py-1 font-semibold">80 mm</button>
                    <span class="ml-auto flex gap-1" x-show="st.{{ $slot }}?.connected" x-cloak>
                        <button type="button" @click="test('{{ $slot }}')" class="btn btn-ghost btn-sm">Tes</button>
                        <button type="button" @click="window.KasiraPrinter.disconnect('{{ $slot }}')" class="btn btn-ghost btn-sm">Lepas</button>
                    </span>
                </div>
            </div>
        @endforeach
        <label class="mt-4 flex cursor-pointer items-start gap-2 border-t border-gray-100 pt-4 text-xs text-gray-700 dark:border-gray-700 dark:text-gray-300">
            <input type="checkbox" :checked="auto" @change="toggleAuto()" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600">
            <span>{{ $mode === 'kitchen' ? 'Cetak checker otomatis saat pesanan baru masuk' : 'Cetak struk 2x, satu untuk arsip kasir' }}</span>
        </label>
        <p x-show="error" x-text="error" x-cloak class="mt-2 text-xs text-red-600"></p>
        <p x-show="!navigator.usb && !navigator.bluetooth" x-cloak class="mt-2 text-xs text-amber-600">Browser ini tidak mendukung WebUSB atau Web Bluetooth. Pakai Chrome atau Edge.</p>
    </div>
</div>
