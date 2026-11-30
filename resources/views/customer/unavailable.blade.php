<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>{{ $tenant->name }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: -apple-system, 'Segoe UI', sans-serif; background: #f9fafb; color: #111827; padding: 24px; }
        .card { max-width: 420px; text-align: center; background: #fff; border-radius: 24px; padding: 40px 28px; box-shadow: 0 10px 30px rgba(0,0,0,.06); }
        .icon { width: 64px; height: 64px; border-radius: 20px; margin: 0 auto 20px; background: linear-gradient(135deg, #EF4444, #F97316); }
        h1 { font-size: 22px; margin: 0 0 8px; }
        p { color: #6b7280; margin: 0; line-height: 1.5; }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon"></div>
        <h1>Pesan di kasir, ya</h1>
        <p>Pemesanan lewat QR meja belum tersedia di {{ $tenant->name }}. Silakan pesan langsung ke kasir kami.</p>
    </div>
</body>
</html>
