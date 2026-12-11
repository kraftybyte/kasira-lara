{{-- Halaman error bermerek (ganti halaman putih bawaan Laravel). Halaman 401..503 mengisi title, code, message. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - Kasira</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; background: #0b1220; color: #0f172a; font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .card { width: 100%; max-width: 26rem; background: #fff; border-radius: 1.25rem; padding: 2rem; text-align: center; box-shadow: 0 25px 50px -12px rgba(0,0,0,.5); }
        .code { display: inline-flex; align-items: center; justify-content: center; width: 4rem; height: 4rem; border-radius: 1rem; background: linear-gradient(135deg, #ef4444, #f97316); color: #fff; font-weight: 800; font-size: 1.25rem; }
        h1 { margin: 1.25rem 0 .5rem; font-size: 1.25rem; }
        p { margin: 0; color: #475569; font-size: .95rem; line-height: 1.5; }
        .actions { display: flex; gap: .5rem; justify-content: center; margin-top: 1.5rem; flex-wrap: wrap; }
        .btn { display: inline-flex; align-items: center; padding: .6rem 1.1rem; border-radius: .75rem; font-weight: 600; font-size: .9rem; text-decoration: none; cursor: pointer; border: 0; }
        .primary { background: linear-gradient(135deg, #ef4444, #f97316); color: #fff; }
        .secondary { background: #f1f5f9; color: #0f172a; }
    </style>
</head>
<body>
    <main class="card" role="main">
        <div class="code">@yield('code')</div>
        <h1>@yield('message')</h1>
        <p>@yield('hint', 'Coba muat ulang halaman. Kalau masih muncul, hubungi admin Kasira.')</p>
        <div class="actions">
            <button type="button" class="btn secondary" onclick="history.length > 1 ? history.back() : location.assign('/admin')">Kembali</button>
            <a class="btn primary" href="{{ url('/admin') }}">Ke beranda</a>
        </div>
    </main>
</body>
</html>
