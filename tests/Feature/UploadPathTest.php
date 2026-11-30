<?php

use App\Models\AppSetting;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;

it('reads every shape a file upload column can hold', function () {
    expect(AppSetting::filePath('app-logos/a.png'))->toBe('app-logos/a.png')
        ->and(AppSetting::filePath('{"receipt-logos/b.png":"receipt-logos/b.png"}'))->toBe('receipt-logos/b.png')
        ->and(AppSetting::filePath('["receipt-logos/c.png"]'))->toBe('receipt-logos/c.png')
        ->and(AppSetting::filePath('{"9b1deb4d-3b7d":"receipt-logos/e.png"}'))->toBe('receipt-logos/e.png')
        ->and(AppSetting::filePath(['9b1deb4d-3b7d' => 'receipt-logos/f.png']))->toBe('receipt-logos/f.png')
        ->and(AppSetting::filePath(['receipt-logos/d.png']))->toBe('receipt-logos/d.png')
        ->and(AppSetting::filePath('[]'))->toBeNull()
        ->and(AppSetting::filePath('{}'))->toBeNull()
        ->and(AppSetting::filePath(''))->toBeNull()
        ->and(AppSetting::filePath(null))->toBeNull()
        ->and(AppSetting::filePath([]))->toBeNull();
});

it('never links /storage/[] on the customer display and declares a favicon', function () {
    Role::firstOrCreate(['name' => 'owner']);
    $tenant = Tenant::factory()->create(['slug' => 'warung-logo']);
    TenantSetting::create(['tenant_id' => $tenant->id, 'store_name' => 'Warung Logo', 'customer_display_token' => 'tok-logo', 'logo' => '[]']);
    $user = User::factory()->create();
    Cache::put("customer-display:{$tenant->id}:{$user->id}", ['status' => 'idle', 'items' => []]);

    $html = $this->get("/customer-display/warung-logo/tok-logo/{$user->id}")->assertOk()->getContent();
    expect($html)->not->toContain('storage/[]')->toContain('rel="icon"');

    TenantSetting::where('tenant_id', $tenant->id)->update(['logo' => '{"receipt-logos/toko.png":"receipt-logos/toko.png"}']);
    $this->get("/customer-display/warung-logo/tok-logo/{$user->id}")->assertSee('storage/receipt-logos/toko.png');
});
