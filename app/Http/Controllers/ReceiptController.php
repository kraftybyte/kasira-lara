<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Services\Plan;
use App\Services\ReceiptText;

class ReceiptController extends Controller
{
    public function show(Tenant $tenant, Sale $sale)
    {
        /*
        |--------------------------------------------------------------------------
        | VALIDASI TENANT
        |--------------------------------------------------------------------------
        */

        abort_unless(
            (int) $sale->tenant_id === (int) $tenant->id,
            404
        );

        // User harus anggota tenant ini, bukan sekadar login
        abort_unless(auth()->user()?->canAccessTenant($tenant), 404);

        /*
        |--------------------------------------------------------------------------
        | LOAD DATA STRUK
        |--------------------------------------------------------------------------
        */

        $sale->load([
            'tenant',
            'customer',
            'user',
            'items',
            'payments',
        ]);

        /*
        |--------------------------------------------------------------------------
        | RECEIPT SETTING
        |--------------------------------------------------------------------------
        |
        | Setting khusus tenant.
        | Kalau belum ada, tetap null.
        |
        */

        // Pengaturan struk dan PPN dari tenant_settings, sama dengan POS dan halaman pelanggan
        $receiptSetting = TenantSetting::getOrCreateForTenant($tenant->id);

        /*
        |--------------------------------------------------------------------------
        | RETURN RECEIPT
        |--------------------------------------------------------------------------
        */

        return response()->view(
            'receipts.pos',
            [
                'sale' => $sale,
                'tenant' => $tenant,
                'receiptSetting' => $receiptSetting,
            ]
        );
    }

    /**
     * Checker dapur versi HTML untuk dialog cetak browser: jalur cadangan saat printer tidak bisa dipasangkan lewat USB/Bluetooth.
     */
    public function checker(Tenant $tenant, Sale $sale)
    {
        abort_unless(auth()->user()?->canAccessTenant($tenant), 404);

        return $this->renderChecker($tenant, $sale);
    }

    /** Sama seperti checker(), tapi dibuka dari layar dapur bertoken tanpa login. */
    public function displayChecker(Tenant $tenant, string $token, Sale $sale)
    {
        $expected = TenantSetting::where('tenant_id', $tenant->id)->value('kitchen_display_token');
        abort_unless(filled($expected) && hash_equals((string) $expected, $token), 404);

        return $this->renderChecker($tenant, $sale);
    }

    private function renderChecker(Tenant $tenant, Sale $sale)
    {
        abort_unless((int) $sale->tenant_id === (int) $tenant->id, 404);
        abort_unless(Plan::allows($tenant, 'kitchen'), 404);

        $size = request()->query('size') === '58' ? 58 : 80;

        return response()->view('receipts.checker', [
            'size' => $size,
            'lines' => ReceiptText::kitchenLines($sale, $size === 58 ? 32 : 48),
        ]);
    }
}
