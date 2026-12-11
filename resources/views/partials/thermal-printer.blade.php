{{-- Printer termal lewat WebUSB / Web Bluetooth (ESC/POS). Dipakai POS, halaman Dapur, dan layar dapur. --}}
@once
<script>
    window.KasiraPrinter = {
        usb: null, usbOut: null, ble: null, bleChar: null, name: null,
        usbFilters: [{ classCode: 7 }, { vendorId: 0x04b8 }, { vendorId: 0x0483 }, { vendorId: 0x0416 }, { vendorId: 0x1fc9 }, { vendorId: 0x28e9 }, { vendorId: 0x0dd4 }, { vendorId: 0x1504 }, { vendorId: 0x0fe6 }, { vendorId: 0x6868 }],
        bleServices: ['000018f0-0000-1000-8000-00805f9b34fb', '0000ff00-0000-1000-8000-00805f9b34fb', '49535343-fe7d-4ae5-8fa9-9fafd205e455', 'e7810a71-73ae-499d-8c15-faa9aef0c3f2', '0000fff0-0000-1000-8000-00805f9b34fb', '0000ffe0-0000-1000-8000-00805f9b34fb', '0000ae30-0000-1000-8000-00805f9b34fb'],
        width() { return Number(localStorage.getItem('kasira.printer.width') || 32); },
        setWidth(w) { localStorage.setItem('kasira.printer.width', String(w)); },
        connected() { return !!(this.usbOut || this.bleChar); },
        async autoConnect() {
            try { if (navigator.usb) { for (const d of await navigator.usb.getDevices()) { if (await this.openUsb(d)) return true; } } } catch (e) {}
            try { if (navigator.bluetooth && navigator.bluetooth.getDevices) { for (const d of await navigator.bluetooth.getDevices()) { try { if (await this.openBle(d)) return true; } catch (e) {} } } } catch (e) {}
            return false;
        },
        async pairUsb() {
            if (!navigator.usb) throw new Error('Browser ini tidak mendukung WebUSB. Pakai Chrome atau Edge.');
            return this.openUsb(await navigator.usb.requestDevice({ filters: this.usbFilters }));
        },
        async openUsb(d) {
            try {
                await d.open();
                if (d.configuration === null) await d.selectConfiguration(1);
                for (const iface of d.configuration.interfaces) {
                    const alt = iface.alternates[0];
                    const out = alt.endpoints.find(e => e.direction === 'out' && e.type === 'bulk');
                    if (!out) continue;
                    await d.claimInterface(iface.interfaceNumber);
                    this.usb = d; this.usbOut = out.endpointNumber; this.name = d.productName || 'Printer USB';
                    navigator.usb.addEventListener('disconnect', ev => { if (ev.device === this.usb) this.reset(); });
                    this.notify(); return true;
                }
            } catch (e) { console.warn('printer usb', e); }
            return false;
        },
        async pairBle() {
            if (!navigator.bluetooth) throw new Error('Browser ini tidak mendukung Web Bluetooth. Pakai Chrome atau Edge di Android atau laptop; iPhone/iPad tidak bisa.');
            let d;
            try { d = await navigator.bluetooth.requestDevice({ acceptAllDevices: true, optionalServices: this.bleServices }); }
            catch (e) { throw new Error(e.name === 'NotFoundError' ? 'Tidak ada printer dipilih. Nyalakan printer, aktifkan Bluetooth, lalu pilih printernya di daftar.' : e.message); }
            return this.openBle(d);
        },
        // Gagal = lempar error berbahasa manusia supaya menu printer bisa menampilkannya; autoConnect menelannya sendiri.
        async openBle(d) {
            const label = d.name || 'Printer Bluetooth';
            let server, services = [];
            try { server = await d.gatt.connect(); } catch (e) { throw new Error('Gagal tersambung ke ' + label + ': ' + e.message); }
            try { services = await server.getPrimaryServices(); } catch (e) {}
            for (const s of services) {
                const c = (await s.getCharacteristics()).find(c => c.properties.writeWithoutResponse || c.properties.write);
                if (!c) continue;
                this.ble = d; this.bleChar = c; this.name = label;
                d.addEventListener('gattserverdisconnected', () => this.reset());
                this.notify(); return true;
            }
            try { d.gatt.disconnect(); } catch (e) {}
            throw new Error(label + ' terdeteksi, tapi tidak punya layanan cetak BLE yang dikenal. Printer Bluetooth klasik (SPP) memang tidak bisa dari browser: pakai USB, atau cetak lewat dialog browser.');
        },
        disconnect() {
            try { this.usb && this.usb.close(); } catch (e) {}
            try { this.ble && this.ble.gatt.disconnect(); } catch (e) {}
            this.reset();
        },
        reset() { this.usb = this.usbOut = this.ble = this.bleChar = this.name = null; this.notify(); },
        notify() { window.dispatchEvent(new CustomEvent('printer-changed', { detail: { connected: this.connected(), name: this.name } })); },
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
        async print(lines, opts) {
            const data = this.bytes(lines, opts || {});
            if (this.usbOut) { await this.usb.transferOut(this.usbOut, data); return true; }
            if (this.bleChar) {
                // 20 byte per paket = batas MTU BLE bawaan; paket lebih besar ditolak atau terpotong di banyak printer murah
                for (let i = 0; i < data.length; i += 20) {
                    const chunk = data.slice(i, i + 20);
                    this.bleChar.properties.writeWithoutResponse ? await this.bleChar.writeValueWithoutResponse(chunk) : await this.bleChar.writeValue(chunk);
                }
                return true;
            }
            throw new Error('Printer tidak terhubung');
        },
    };
    const kasiraPrinterBoot = () => window.KasiraPrinter.autoConnect();
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', kasiraPrinterBoot) : kasiraPrinterBoot();
</script>
@endonce
