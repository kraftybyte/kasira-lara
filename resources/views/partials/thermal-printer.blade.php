{{-- Printer termal lewat WebUSB / Web Bluetooth (ESC/POS). Dua slot: 'receipt' (struk kasir, laci) dan 'checker' (dapur).
     $slot = slot untuk printer yang dihubungkan sebelum ada slot: 'receipt' di POS, 'checker' di halaman dapur. --}}
@once
<script>
    // Dibuat sekali per sesi: di mode SPA skrip ini dijalankan lagi tiap pindah halaman, dan objek yang sudah tersambung tidak boleh ditimpa
    if (! window.KasiraPrinter) window.KasiraPrinter = {
        slots: { receipt: { usb: null, usbOut: null, ble: null, bleChar: null, name: null }, checker: { usb: null, usbOut: null, ble: null, bleChar: null, name: null } },
        timers: {},
        defaultSlot: 'receipt',
        usbFilters: [{ classCode: 7 }, { vendorId: 0x04b8 }, { vendorId: 0x0483 }, { vendorId: 0x0416 }, { vendorId: 0x1fc9 }, { vendorId: 0x28e9 }, { vendorId: 0x0dd4 }, { vendorId: 0x1504 }, { vendorId: 0x0fe6 }, { vendorId: 0x6868 }],
        bleServices: ['000018f0-0000-1000-8000-00805f9b34fb', '0000ff00-0000-1000-8000-00805f9b34fb', '49535343-fe7d-4ae5-8fa9-9fafd205e455', 'e7810a71-73ae-499d-8c15-faa9aef0c3f2', '0000fff0-0000-1000-8000-00805f9b34fb', '0000ffe0-0000-1000-8000-00805f9b34fb', '0000ae30-0000-1000-8000-00805f9b34fb'],
        // Lebar kertas per slot; kunci lama kasira.printer.width tetap dipakai slot struk
        width(slot = 'receipt') { return Number(localStorage.getItem(slot === 'checker' ? 'kasira.printer.width.checker' : 'kasira.printer.width') || 32); },
        setWidth(w, slot = 'receipt') { localStorage.setItem(slot === 'checker' ? 'kasira.printer.width.checker' : 'kasira.printer.width', String(w)); },
        connected(slot = 'receipt') { const s = this.slots[slot]; return !!(s.usbOut || s.bleChar); },
        // Checker dicetak ke printer checker; kalau belum ada, ke printer struk
        // Checker di kasir: '1 printer' (bawaan) ke printer struk; '2 printer' ke printer checker, atau struk kalau checker belum tersambung. Halaman dapur selalu slot checker.
        slotFor(slot) {
            if (slot !== 'checker') return slot;
            if (this.defaultSlot === 'receipt' && localStorage.getItem('kasira.printer.checker') !== 'separate') return 'receipt';
            return ! this.connected('checker') && this.connected('receipt') ? 'receipt' : 'checker';
        },
        // Slot tiap perangkat diingat di localStorage; perangkat yang dihubungkan sebelum ada slot masuk ke slot bawaan halaman
        key(d) { return d.gatt ? 'ble:' + d.id : 'usb:' + d.vendorId + ':' + d.productId + ':' + (d.serialNumber || ''); },
        slotOf(d) { return JSON.parse(localStorage.getItem('kasira.printer.slots') || '{}')[this.key(d)] || this.defaultSlot; },
        remember(d, slot) { const m = JSON.parse(localStorage.getItem('kasira.printer.slots') || '{}'); m[this.key(d)] = slot; localStorage.setItem('kasira.printer.slots', JSON.stringify(m)); },
        async autoConnect() {
            try { if (navigator.usb) { for (const d of await navigator.usb.getDevices()) { const s = this.slotOf(d); if (! this.connected(s)) await this.openUsb(d, s); } } } catch (e) {}
            try { if (navigator.bluetooth && navigator.bluetooth.getDevices) { for (const d of await navigator.bluetooth.getDevices()) { const s = this.slotOf(d); if (this.connected(s)) continue; try { await this.openBle(d, s); } catch (e) { this.slots[s].ble = d; this.slots[s].name = d.name || 'Printer Bluetooth'; this.reconnect(s, 0); } } } } catch (e) {}
        },
        // Printer putus (dimatikan, tidur, menjauh): coba sambung lagi dengan jeda membesar, tanpa pemilih perangkat. attempt >= 12 = sekali coba saja
        async reconnect(slot, attempt = 0) {
            const s = this.slots[slot];
            clearTimeout(this.timers[slot]);
            if (! s.ble || s.bleChar) return !! s.bleChar;
            try { if (await this.openBle(s.ble, slot)) return true; } catch (e) {}
            if (attempt < 12 && this.slots[slot].ble && ! this.slots[slot].bleChar) this.timers[slot] = setTimeout(() => this.reconnect(slot, attempt + 1), Math.min(60000, 3000 * 2 ** attempt));
            return false;
        },
        async pairUsb(slot = 'receipt') {
            if (!navigator.usb) throw new Error('Browser ini tidak mendukung WebUSB. Pakai Chrome atau Edge.');
            const d = await navigator.usb.requestDevice({ filters: this.usbFilters });
            this.remember(d, slot);
            return this.openUsb(d, slot);
        },
        async openUsb(d, slot = 'receipt') {
            try {
                await d.open();
                if (d.configuration === null) await d.selectConfiguration(1);
                for (const iface of d.configuration.interfaces) {
                    const alt = iface.alternates[0];
                    const out = alt.endpoints.find(e => e.direction === 'out' && e.type === 'bulk');
                    if (!out) continue;
                    await d.claimInterface(iface.interfaceNumber);
                    const s = this.slots[slot];
                    s.usb = d; s.usbOut = out.endpointNumber; s.name = d.productName || 'Printer USB';
                    navigator.usb.addEventListener('disconnect', ev => { if (ev.device === this.slots[slot].usb) this.reset(slot); });
                    this.notify(); return true;
                }
            } catch (e) { console.warn('printer usb', e); }
            return false;
        },
        async pairBle(slot = 'receipt') {
            if (!navigator.bluetooth) throw new Error('Browser ini tidak mendukung Web Bluetooth. Pakai Chrome atau Edge di Android atau laptop; iPhone/iPad tidak bisa.');
            let d;
            try { d = await navigator.bluetooth.requestDevice({ acceptAllDevices: true, optionalServices: this.bleServices }); }
            catch (e) { throw new Error(e.name === 'NotFoundError' ? 'Tidak ada printer dipilih. Nyalakan printer, aktifkan Bluetooth, lalu pilih printernya di daftar.' : e.message); }
            this.remember(d, slot);
            return this.openBle(d, slot);
        },
        // Gagal = lempar error berbahasa manusia supaya menu printer bisa menampilkannya; autoConnect menelannya sendiri.
        async openBle(d, slot = 'receipt') {
            const label = d.name || 'Printer Bluetooth';
            let server, services = [];
            try { server = await d.gatt.connect(); } catch (e) { throw new Error('Gagal tersambung ke ' + label + ': ' + e.message); }
            try { services = await server.getPrimaryServices(); } catch (e) {}
            for (const s of services) {
                const c = (await s.getCharacteristics()).find(c => c.properties.writeWithoutResponse || c.properties.write);
                if (!c) continue;
                const slotState = this.slots[slot];
                slotState.ble = d; slotState.bleChar = c; slotState.name = label;
                d.addEventListener('gattserverdisconnected', () => { if (this.slots[slot].ble === d) { this.reset(slot, true); this.reconnect(slot, 0); } });
                this.notify(); return true;
            }
            try { d.gatt.disconnect(); } catch (e) {}
            throw new Error(label + ' terdeteksi, tapi tidak punya layanan cetak BLE yang dikenal. Printer Bluetooth klasik (SPP) memang tidak bisa dari browser: pakai USB, atau cetak lewat dialog browser.');
        },
        disconnect(slot = 'receipt') {
            const s = this.slots[slot];
            try { s.usb && s.usb.close(); } catch (e) {}
            try { s.ble && s.ble.gatt.disconnect(); } catch (e) {}
            this.reset(slot);
        },
        // keepDevice: printer Bluetooth yang putus tetap diingat supaya bisa disambung ulang tanpa pemilih
        reset(slot, keepDevice = false) { const s = this.slots[slot]; this.slots[slot] = { usb: null, usbOut: null, ble: keepDevice ? s.ble : null, bleChar: null, name: keepDevice ? s.name : null }; this.notify(); },
        known(slot) { const s = this.slots[slot]; return !! (s.ble || s.usb); },
        notify() { window.dispatchEvent(new CustomEvent('printer-changed')); },
        bytes(lines, opts) {
            const enc = new TextEncoder();
            const ascii = s => String(s).normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^\x20-\x7e]/g, '?');
            const parts = [[0x1b, 0x40]];
            for (const l of lines) {
                // Awalan [[BIG]] / [[TALL]] dari ReceiptText: ukuran huruf lewat GS ! dan tebal lewat ESC E, lalu kembali normal
                const big = String(l).startsWith('[[BIG]]'), tall = String(l).startsWith('[[TALL]]');
                const text = big ? String(l).slice(7) : tall ? String(l).slice(8) : l;
                if (big) parts.push([0x1b, 0x45, 0x01, 0x1d, 0x21, 0x11]);
                if (tall) parts.push([0x1b, 0x45, 0x01, 0x1d, 0x21, 0x01]);
                parts.push(Array.from(enc.encode(ascii(text) + '\n')));
                if (big || tall) parts.push([0x1d, 0x21, 0x00, 0x1b, 0x45, 0x00]);
            }
            parts.push([0x1b, 0x64, 0x03, 0x1d, 0x56, 0x42, 0x00]);
            if (opts && opts.drawer) parts.push([0x1b, 0x70, 0x00, 0x19, 0xfa]);
            return new Uint8Array(parts.flat());
        },
        // opts.slot: 'receipt' (bawaan) atau 'checker'; checker jatuh ke printer struk kalau printer checker belum ada
        async print(lines, opts) {
            opts = opts || {};
            const slot = this.slotFor(opts.slot || 'receipt');
            if (! this.connected(slot) && this.slots[slot].ble) await this.reconnect(slot, 99);
            const s = this.slots[slot];
            const data = this.bytes(lines, opts);
            if (s.usbOut) { await s.usb.transferOut(s.usbOut, data); return true; }
            if (s.bleChar) {
                // 20 byte per paket = batas MTU BLE bawaan; paket lebih besar ditolak atau terpotong di banyak printer murah
                for (let i = 0; i < data.length; i += 20) {
                    const chunk = data.slice(i, i + 20);
                    s.bleChar.properties.writeWithoutResponse ? await s.bleChar.writeValueWithoutResponse(chunk) : await s.bleChar.writeValue(chunk);
                }
                return true;
            }
            throw new Error('Printer tidak terhubung');
        },
    };
    if (! window.KasiraPrinter.booted) {
        window.KasiraPrinter.booted = true;
        // Tablet kembali dari layar mati: printer yang sempat putus dicoba lagi
        document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') for (const slot of ['receipt', 'checker']) window.KasiraPrinter.reconnect(slot, 99); });
    }
    // Tiap halaman: slot bawaan halaman ini, lalu sambungkan printer yang belum tersambung (yang sudah tersambung dilewati)
    window.KasiraPrinter.defaultSlot = '{{ $slot ?? 'receipt' }}';
    const kasiraPrinterBoot = () => window.KasiraPrinter.autoConnect();
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', kasiraPrinterBoot) : kasiraPrinterBoot();
</script>
@endonce
