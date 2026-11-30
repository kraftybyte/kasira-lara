<?php

/*
|--------------------------------------------------------------------------
| Paket langganan Kasira
|--------------------------------------------------------------------------
| Angka (harga, batas) bebas diubah di sini tanpa menyentuh kode. Batas null = tanpa batas.
| Fitur yang bisa dikunci: qr_table, kitchen, customer_display, promos, ingredients, exports, shift, multi_branch, daily_summary.
*/

return [
    'trial_days' => (int) env('KASIRA_TRIAL_DAYS', 14),

    // Nomor WhatsApp sales untuk tombol "Upgrade" (format 62xxx)
    'contact_whatsapp' => env('KASIRA_SALES_WA', '6281234567890'),

    'plans' => [
        'gratis' => [
            'name' => 'Gratis',
            'tagline' => 'Warung atau booth yang baru mulai',
            'price_month' => 0,
            'price_year' => 0,
            'limits' => ['users' => 1, 'products' => 50, 'tables' => 5, 'branches' => 1, 'report_days' => 7],
            'features' => [],
        ],
        'pro' => [
            'name' => 'Pro',
            'tagline' => 'Kafe atau resto satu outlet',
            'price_month' => 149000,
            'price_year' => 1490000,
            'limits' => ['users' => 3, 'products' => null, 'tables' => 20, 'branches' => 1, 'report_days' => 365],
            'features' => ['qr_table', 'kitchen', 'customer_display', 'promos', 'ingredients', 'exports', 'shift'],
        ],
        'bisnis' => [
            'name' => 'Bisnis',
            'tagline' => 'Resto ramai atau beberapa cabang',
            'price_month' => 349000,
            'price_year' => 3490000,
            'limits' => ['users' => 10, 'products' => null, 'tables' => null, 'branches' => 3, 'report_days' => null],
            'features' => ['qr_table', 'kitchen', 'customer_display', 'promos', 'ingredients', 'exports', 'shift', 'multi_branch', 'daily_summary'],
        ],
    ],

    // Label fitur untuk tabel perbandingan di halaman Langganan
    'feature_labels' => [
        'qr_table' => 'QR meja: pelanggan pesan sendiri',
        'kitchen' => 'Layar dapur',
        'customer_display' => 'Layar pelanggan',
        'promos' => 'Promo, voucher, happy hour, member & poin',
        'ingredients' => 'Bahan baku, HPP, stok menipis',
        'exports' => 'Ekspor laporan PDF/CSV',
        'shift' => 'Tutup kasir / shift',
        'multi_branch' => 'Multi-cabang, dashboard gabungan',
        'daily_summary' => 'Ringkasan harian ke WhatsApp/email',
    ],
];
