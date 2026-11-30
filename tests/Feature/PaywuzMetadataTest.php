<?php

use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Services\PaywuzService;
use Illuminate\Support\Facades\Http;

it('normalises Indonesian mobile numbers and rejects anything else', function () {
    expect(PaywuzService::mobileNumber('+62 812-3456-7890'))->toBe('+6281234567890')
        ->and(PaywuzService::mobileNumber('0812 3456 789'))->toBe('08123456789')
        ->and(PaywuzService::mobileNumber('628123456789'))->toBe('628123456789')
        ->and(PaywuzService::mobileNumber('(021) 555-1234'))->toBeNull()
        ->and(PaywuzService::mobileNumber(''))->toBeNull()
        ->and(PaywuzService::mobileNumber(null))->toBeNull();
});

function paywuzTenant(array $setting = []): Tenant
{
    $tenant = Tenant::factory()->create();
    TenantSetting::create(['tenant_id' => $tenant->id, 'store_name' => 'Kopi Kasira', 'paywuz_enabled' => true, 'paywuz_api_key' => 'test-key'] + $setting);
    Http::fake([
        'api.paywuz.id/v1/payment-methods' => Http::response(['data' => [['code' => 'QRIS', 'limits' => ['minIdr' => 1000]]]], 200),
        'api.paywuz.id/v1/transactions' => Http::response(['data' => ['id' => 'TRX-1', 'paymentNumber' => '000201QR', 'paymentUrl' => 'https://pay.example/qr', 'status' => 'pending']], 201),
    ]);

    return $tenant;
}

it('always sends a buyer name, mobile number and email for a walk-in customer', function () {
    $tenant = paywuzTenant();

    (new PaywuzService($tenant->id))->createDynamicQr('INV-1', 10000, ['customerName' => null, 'phone' => null, 'email' => null]);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/transactions')
        && $request['metadata'] === ['customerName' => 'Kopi Kasira', 'phone' => '08000000000', 'email' => 'kasir@kasira.id']);
});

it('prefers the customer, then the store contact, and skips a landline store number', function () {
    $tenant = paywuzTenant(['phone' => '(021) 555-1234', 'email' => 'toko@contoh.id']);
    $service = new PaywuzService($tenant->id);

    $service->createDynamicQr('INV-2', 10000, ['customerName' => 'Ani', 'phone' => '+62 812-3456-7890', 'email' => 'ani@contoh.id']);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/transactions') && $request['orderId'] === 'INV-2'
        && $request['metadata'] === ['customerName' => 'Ani', 'phone' => '+6281234567890', 'email' => 'ani@contoh.id']);

    $service->createDynamicQr('INV-3', 10000, 'Budi');
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/transactions') && $request['orderId'] === 'INV-3'
        && $request['metadata'] === ['customerName' => 'Budi', 'phone' => '08000000000', 'email' => 'toko@contoh.id']);
});
