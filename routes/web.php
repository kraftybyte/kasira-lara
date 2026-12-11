<?php

use App\Http\Controllers\CustomerOrderController;
use App\Http\Controllers\PaywuzWebhookController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportExportController;
use App\Livewire\CustomerDisplay;
use App\Livewire\KitchenDisplay;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/login', 301)->name('home');

/*
|--------------------------------------------------------------------------
| Customer QR Order
|--------------------------------------------------------------------------
|
| Customer-facing order page accessed via QR code scan on table.
|
*/

Route::get('/order/{tenant}/{table}', [CustomerOrderController::class, 'show'])
    ->name('customer.order');

Route::get('/order/{tenant}/{table}/checkout', function ($tenant, $table) {
    return redirect()->route('customer.order', ['tenant' => $tenant, 'table' => $table]);
})->name('customer.order.checkout.get');

Route::post('/order/{tenant}/{table}/checkout', [CustomerOrderController::class, 'checkout'])
    ->middleware('throttle:30,1')
    ->name('customer.order.checkout');

Route::get('/order/{tenant}/{table}/{sale}/payment', [CustomerOrderController::class, 'payment'])
    ->name('customer.order.payment');

Route::post('/order/{tenant}/{table}/{sale}/confirm', [CustomerOrderController::class, 'paymentConfirm'])
    ->middleware('throttle:30,1')
    ->name('customer.order.payment.confirm');

Route::get('/order/{tenant}/{table}/{sale}/success', [CustomerOrderController::class, 'success'])
    ->name('customer.order.success');

Route::get('/order/{tenant}/{table}/{sale}/status', [CustomerOrderController::class, 'status'])
    ->name('customer.order.status');

// Manifest PWA (ikon di layar utama iOS/Android)
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');

// Layar pantau dapur tanpa login (token dari halaman Dapur)
Route::get('/kitchen-display/{tenant}/{token}', KitchenDisplay::class)
    ->name('kitchen.display');

// Checker dapur lewat dialog cetak browser (printer LAN/driver, iPad) dari layar dapur bertoken
Route::get('/kitchen-display/{tenant}/{token}/checker/{sale}', [ReceiptController::class, 'displayChecker'])
    ->name('kitchen.display.checker');

// Layar pelanggan tanpa login (token dari POS): tab kedua atau tablet menghadap pembeli, satu layar per kasir
Route::get('/customer-display/{tenant}/{token}/{user}', CustomerDisplay::class)
    ->whereNumber('user')
    ->name('customer.display');

/*
|--------------------------------------------------------------------------
| POS Receipt
|--------------------------------------------------------------------------
|
| Standalone receipt.
| Tidak menggunakan layout Filament.
|
*/

Route::middleware(['auth'])
    ->get(
        '/admin/{tenant}/receipt/{sale}',
        [ReceiptController::class, 'show']
    )
    ->name('receipt.show');

Route::middleware(['auth'])
    ->get('/admin/{tenant}/checker/{sale}', [ReceiptController::class, 'checker'])
    ->name('checker.show');

/*
|--------------------------------------------------------------------------
| Paywuz Webhook
|--------------------------------------------------------------------------
|
| Endpoint untuk menerima notifikasi pembayaran dari paywuz.id
|
*/

Route::post('/webhook/paywuz', [PaywuzWebhookController::class, 'handle'])
    ->middleware('throttle:120,1')
    ->name('webhook.paywuz');

/*
|--------------------------------------------------------------------------
| Report Exports
|--------------------------------------------------------------------------
|
| Dedicated routes for exporting reports as files.
|
*/

Route::middleware(['auth'])->group(function () {
    Route::get('/admin/{tenant}/reports/sales/pdf', [ReportExportController::class, 'salesPdf'])
        ->name('reports.sales.pdf');

    Route::get('/admin/{tenant}/reports/sales/csv', [ReportExportController::class, 'salesCsv'])
        ->name('reports.sales.csv');

    Route::get('/admin/{tenant}/reports/ingredients/pdf', [ReportExportController::class, 'ingredientsPdf'])
        ->name('reports.ingredients.pdf');

    Route::get('/admin/{tenant}/reports/ingredients/usage/pdf', [ReportExportController::class, 'ingredientsUsagePdf'])
        ->name('reports.ingredients.usage.pdf');

    Route::get('/admin/{tenant}/reports/ingredients/csv', [ReportExportController::class, 'ingredientsCsv'])
        ->name('reports.ingredients.csv');

    Route::get('/admin/{tenant}/reports/ingredients/usage/csv', [ReportExportController::class, 'ingredientsUsageCsv'])
        ->name('reports.ingredients.usage.csv');
});
