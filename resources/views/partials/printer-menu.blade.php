{{-- Tombol + menu printer termal. $mode: 'pos' (opsi checker setelah struk) atau 'kitchen' (opsi cetak otomatis). --}}
@php $mode = $mode ?? 'pos'; @endphp
<div
    x-data="{ open: false, connected: false, name: null, width: 32, error: null,
        autoKey: '{{ $mode === 'kitchen' ? 'kasira.kitchen.autoprint' : 'kasira.pos.checker' }}',
        auto: (localStorage.getItem('{{ $mode === 'kitchen' ? 'kasira.kitchen.autoprint' : 'kasira.pos.checker' }}') ?? '{{ $mode === 'kitchen' ? '1' : '0' }}') === '1',
        toggleAuto() { this.auto = ! this.auto; localStorage.setItem(this.autoKey, this.auto ? '1' : '0'); },
        init() { this.width = window.KasiraPrinter ? window.KasiraPrinter.width() : 32; this.sync(); window.addEventListener('printer-changed', () => this.sync()); },
        sync() { const p = window.KasiraPrinter; this.connected = !!(p && p.connected()); this.name = p ? p.name : null; },
        async pair(kind) { this.error = null; try { const ok = kind === 'usb' ? await window.KasiraPrinter.pairUsb() : await window.KasiraPrinter.pairBle(); if (!ok) this.error = 'Printer tidak bisa dibuka. Di Windows, printer USB biasanya dipegang driver bawaan: pakai Bluetooth, atau ganti drivernya ke WinUSB.'; } catch (e) { this.error = e.message; } },
        setWidth(w) { this.width = w; window.KasiraPrinter.setWidth(w); },
        test() { window.KasiraPrinter.print(['Tes cetak Kasira', new Date().toLocaleString('id-ID'), '', 'Printer siap dipakai'], {}).catch(e => this.error = e.message); } }"
    class="relative z-40"
    @click.outside="open = false"
>
    <button type="button" @click="open = ! open" class="btn btn-md whitespace-nowrap" :class="connected ? 'bg-emerald-600 text-white' : 'btn-secondary'" aria-label="Printer termal">
        <x-heroicon-o-printer class="h-4 w-4" />
        <span class="hidden max-w-[7rem] truncate sm:inline" x-text="connected ? name : 'Printer'"></span>
    </button>
    <div x-show="open" x-cloak class="absolute right-0 z-50 mt-2 w-80 rounded-xl border border-gray-200 bg-white p-4 text-left text-sm text-gray-700 shadow-2xl dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200">
        <p class="font-semibold text-gray-900 dark:text-white" x-text="connected ? 'Terhubung: ' + name : 'Printer termal belum terhubung'"></p>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $mode === 'kitchen' ? 'Checker dapur dicetak langsung ke printer di dapur.' : 'Struk dicetak langsung tanpa dialog cetak.' }} Printer yang pernah dihubungkan tersambung lagi otomatis saat halaman dibuka.</p>
        <div class="mt-3 flex gap-2">
            <button type="button" @click="pair('usb')" class="btn btn-secondary btn-sm flex-1">Hubungkan USB</button>
            <button type="button" @click="pair('ble')" class="btn btn-secondary btn-sm flex-1">Hubungkan Bluetooth</button>
        </div>
        <div class="mt-3 flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300">
            <span class="mr-1">Kertas</span>
            <button type="button" @click="setWidth(32)" :class="width == 32 ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700'" class="rounded-lg px-2 py-1 font-semibold">58 mm</button>
            <button type="button" @click="setWidth(48)" :class="width == 48 ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700'" class="rounded-lg px-2 py-1 font-semibold">80 mm</button>
        </div>
        <label class="mt-3 flex cursor-pointer items-start gap-2 text-xs text-gray-700 dark:text-gray-300">
            <input type="checkbox" :checked="auto" @change="toggleAuto()" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600">
            <span>{{ $mode === 'kitchen' ? 'Cetak checker otomatis saat pesanan baru masuk' : 'Cetak checker dapur setelah struk (satu printer untuk kasir dan dapur)' }}</span>
        </label>
        <div class="mt-3 flex gap-2" x-show="connected">
            <button type="button" @click="test()" class="btn btn-ghost btn-sm flex-1">Tes cetak</button>
            <button type="button" @click="window.KasiraPrinter.disconnect()" class="btn btn-ghost btn-sm flex-1">Lepas</button>
        </div>
        <p x-show="error" x-text="error" x-cloak class="mt-2 text-xs text-red-600"></p>
        <p x-show="!navigator.usb && !navigator.bluetooth" x-cloak class="mt-2 text-xs text-amber-600">Browser ini tidak mendukung WebUSB atau Web Bluetooth. Pakai Chrome atau Edge.</p>
    </div>
</div>
