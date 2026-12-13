{{-- Tombol + menu printer termal. $mode: 'pos' (slot struk dan checker, opsi checker setelah struk) atau 'kitchen' (slot checker, opsi cetak otomatis). --}}
@php
    $mode = $mode ?? 'pos';
    $slots = $mode === 'kitchen' ? ['checker' => 'Printer checker dapur'] : ['receipt' => 'Printer struk', 'checker' => 'Printer checker dapur'];
    $autoKey = $mode === 'kitchen' ? 'kasira.kitchen.autoprint' : 'kasira.pos.checker';
@endphp
<div
    x-data="{ open: false, error: null, busy: null, copied: false, st: {},
        labels: { @foreach ($slots as $slot => $label) '{{ $slot }}': '{{ $label }}', @endforeach },
        auto: (localStorage.getItem('{{ $autoKey }}') ?? '{{ $mode === 'kitchen' ? '1' : '0' }}') === '1',
        toggleAuto() { this.auto = ! this.auto; localStorage.setItem('{{ $autoKey }}', this.auto ? '1' : '0'); },
        init() { this.sync(); window.addEventListener('printer-changed', () => this.sync()); },
        sync() { const p = window.KasiraPrinter; this.st = Object.fromEntries(['receipt', 'checker'].map(s => [s, { connected: !!(p && p.connected(s)), known: !!(p && p.known(s)), name: p ? p.slots[s].name : null, width: p ? p.width(s) : 32 }])); },
        async reconnect(slot) { this.error = null; this.busy = slot; try { if (! await window.KasiraPrinter.reconnect(slot, 99)) this.error = 'Printer belum menjawab. Pastikan printer menyala dan dekat, lalu coba lagi.'; } finally { this.busy = null; } },
        any() { return Object.keys(this.labels).some(s => this.st[s]?.connected); },
        title() { return Object.keys(this.labels).map(s => this.labels[s] + ': ' + (this.st[s]?.connected ? this.st[s].name : 'belum terhubung')).join(' · '); },
        async pair(slot, kind) { this.error = null; this.busy = slot; try { const ok = kind === 'usb' ? await window.KasiraPrinter.pairUsb(slot) : await window.KasiraPrinter.pairBle(slot); if (!ok) this.error = 'Printer tidak bisa dibuka. Di Windows, printer USB biasanya dipegang driver bawaan: pakai Bluetooth, atau ganti drivernya ke WinUSB.'; } catch (e) { this.error = e.message; } finally { this.busy = null; } },
        setWidth(slot, w) { window.KasiraPrinter.setWidth(w, slot); this.sync(); },
        test(slot) { window.KasiraPrinter.print(['Tes cetak Kasira', new Date().toLocaleString('id-ID'), '', 'Printer siap dipakai'], { slot }).catch(e => this.error = e.message); } }"
    class="relative"
    @click.outside="open = false"
>
    {{-- Tombol ikon saja, satu titik per slot: merah belum terhubung, putih terhubung. Tombol hijau kalau ada printer, kuning sedang menghubungkan --}}
    <button type="button" @click="open = ! open" class="btn btn-md" :class="busy ? 'bg-amber-500 text-white' : any() ? 'bg-emerald-600 text-white' : 'btn-secondary'" :title="busy ? 'Menghubungkan printer' : title()" aria-label="Printer termal">
        <x-heroicon-o-printer class="h-4 w-4" />
        <template x-for="s in Object.keys(labels)" :key="s">
            <span class="h-2 w-2 shrink-0 rounded-full" :class="busy === s ? 'animate-pulse bg-white' : st[s]?.connected ? 'bg-white' : 'bg-red-500'"></span>
        </template>
    </button>
    <div x-show="open" x-cloak class="absolute right-0 z-50 mt-2 w-80 rounded-xl border border-gray-200 bg-white p-4 text-left text-sm text-gray-700 shadow-2xl dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200">
        @foreach ($slots as $slot => $label)
            <div @class(['mt-4 border-t border-gray-100 pt-4 dark:border-gray-700' => ! $loop->first])>
                <p class="flex items-center gap-2 font-semibold" :class="st.{{ $slot }}?.connected ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-900 dark:text-white'">
                    <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="busy === '{{ $slot }}' ? 'animate-pulse bg-amber-500' : st.{{ $slot }}?.connected ? 'bg-emerald-500' : 'bg-red-500'"></span>
                    <span x-text="busy === '{{ $slot }}' ? 'Menghubungkan…' : st.{{ $slot }}?.connected ? '{{ $label }}: ' + st.{{ $slot }}.name : st.{{ $slot }}?.known ? '{{ $label }} ' + st.{{ $slot }}.name + ' terputus' : '{{ $label }} belum terhubung'"></span>
                </p>
                <div class="mt-2 flex gap-2">
                    <button type="button" x-show="st.{{ $slot }}?.known && ! st.{{ $slot }}?.connected" x-cloak @click="reconnect('{{ $slot }}')" :disabled="busy" class="btn btn-primary btn-sm flex-1 disabled:opacity-50">Sambung ulang</button>
                    <button type="button" @click="pair('{{ $slot }}', 'usb')" :disabled="busy" class="btn btn-secondary btn-sm flex-1 disabled:opacity-50">Hubungkan USB</button>
                    <button type="button" @click="pair('{{ $slot }}', 'ble')" :disabled="busy" class="btn btn-secondary btn-sm flex-1 disabled:opacity-50">Hubungkan Bluetooth</button>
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
        @if ($mode !== 'kitchen')
            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">Checker ke printer checker, atau ke printer struk kalau belum ada.</p>
        @endif
        {{-- Chrome Android: getDevices() masih di balik flag; halaman web tidak bisa membuka chrome://, jadi alamatnya disalin untuk ditempel di bilah alamat --}}
        <div x-show="navigator.bluetooth && ! navigator.bluetooth.getDevices" x-cloak class="mt-3 rounded-lg bg-amber-50 p-2.5 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
            <p>Sekali saja per tablet, supaya printer tersambung sendiri saat aplikasi dibuka ulang: salin alamat ini, tempel di bilah alamat Chrome, pilih <b>Enabled</b>, mulai ulang Chrome. Chrome tidak mengizinkan aplikasi web mengubahnya sendiri.</p>
            <button type="button" @click="navigator.clipboard.writeText('chrome://flags/#enable-web-bluetooth-new-permissions-backend').then(() => copied = true)" class="btn btn-secondary btn-sm mt-2 w-full" x-text="copied ? 'Tersalin, tempel di bilah alamat Chrome' : 'Salin alamat pengaturan'"></button>
        </div>
        <label class="mt-3 flex cursor-pointer items-start gap-2 text-xs text-gray-700 dark:text-gray-300">
            <input type="checkbox" :checked="auto" @change="toggleAuto()" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600">
            <span>{{ $mode === 'kitchen' ? 'Cetak checker otomatis saat pesanan baru masuk' : 'Cetak checker dapur juga setelah struk' }}</span>
        </label>
        <p x-show="error" x-text="error" x-cloak class="mt-2 text-xs text-red-600"></p>
        <p x-show="!navigator.usb && !navigator.bluetooth" x-cloak class="mt-2 text-xs text-amber-600">Browser ini tidak mendukung WebUSB atau Web Bluetooth. Pakai Chrome atau Edge.</p>
    </div>
</div>
