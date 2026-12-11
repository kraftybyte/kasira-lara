{{-- Popup error Kasira: menggantikan modal/alert bawaan Livewire saat request gagal (419, 403, 500, offline, dst.). Dipasang di panel admin dan layout layar mandiri. --}}
@once
<script>
    (() => {
        const texts = {
            0:   ['Tidak ada koneksi', 'Periksa internet lalu coba lagi.'],
            401: ['Perlu login', 'Sesi login berakhir. Muat ulang untuk masuk lagi.'],
            403: ['Tidak punya akses', 'Akun Anda tidak diizinkan melakukan ini. Minta akses ke pemilik toko.'],
            404: ['Data tidak ditemukan', 'Data mungkin sudah dihapus. Muat ulang untuk menyegarkan.'],
            419: ['Sesi habis', 'Halaman terlalu lama dibuka. Muat ulang lalu ulangi.'],
            429: ['Terlalu banyak permintaan', 'Tunggu sebentar lalu coba lagi.'],
            503: ['Sedang pemeliharaan', 'Kasira sedang diperbarui. Coba lagi beberapa menit lagi.'],
        };
        const fallback = ['Server bermasalah', 'Ada kesalahan di sisi kami. Coba lagi. Kalau terus terjadi, hubungi admin Kasira.'];
        window.kasiraError = (status) => {
            const [title, message] = texts[status] ?? fallback;
            let box = document.getElementById('kasira-error');
            if (! box) {
                box = document.createElement('div');
                box.id = 'kasira-error';
                box.setAttribute('role', 'alertdialog');
                box.setAttribute('aria-modal', 'true');
                box.setAttribute('aria-labelledby', 'kasira-error-title');
                box.style.cssText = 'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;padding:1rem;background:rgba(2,6,23,.7);font-family:ui-sans-serif,system-ui,sans-serif';
                box.innerHTML = '<div style="width:100%;max-width:22rem;background:#fff;color:#0f172a;border-radius:1.25rem;padding:1.5rem;text-align:center;box-shadow:0 25px 50px -12px rgba(0,0,0,.5)">'
                    + '<div style="margin:0 auto;width:3.5rem;height:3.5rem;border-radius:1rem;background:linear-gradient(135deg,#ef4444,#f97316);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:1.5rem" data-code></div>'
                    + '<h2 id="kasira-error-title" style="margin:1rem 0 .4rem;font-size:1.1rem;font-weight:700" data-title></h2>'
                    + '<p style="margin:0;color:#475569;font-size:.9rem;line-height:1.5" data-message></p>'
                    + '<div style="display:flex;gap:.5rem;justify-content:center;margin-top:1.25rem">'
                    + '<button type="button" data-close style="border:0;cursor:pointer;padding:.6rem 1.1rem;border-radius:.75rem;font-weight:600;font-size:.9rem;background:#f1f5f9;color:#0f172a">Tutup</button>'
                    + '<button type="button" data-reload style="border:0;cursor:pointer;padding:.6rem 1.1rem;border-radius:.75rem;font-weight:600;font-size:.9rem;background:linear-gradient(135deg,#ef4444,#f97316);color:#fff">Muat ulang</button>'
                    + '</div></div>';
                box.querySelector('[data-close]').addEventListener('click', () => box.remove());
                box.querySelector('[data-reload]').addEventListener('click', () => location.reload());
                box.addEventListener('keydown', e => { if (e.key === 'Escape') box.remove(); });
                document.body.appendChild(box);
            }
            box.querySelector('[data-code]').textContent = status ? String(status) : '!';
            box.querySelector('[data-title]').textContent = title;
            box.querySelector('[data-message]').textContent = message;
            box.querySelector('[data-reload]').focus();
        };
        document.addEventListener('livewire:init', () => {
            Livewire.interceptRequest(({ onError, onFailure }) => {
                onError(({ response, preventDefault }) => { preventDefault(); window.kasiraError(response?.status ?? 500); });
                onFailure(({ preventDefault }) => { preventDefault && preventDefault(); window.kasiraError(navigator.onLine ? 500 : 0); });
            });
        });
    })();
</script>
@endonce
