<?php

use App\Filament\Pages\Settings\TenantSettings;
use App\Models\AppSetting;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

test('owner can switch EDC off and set the kitchen SOP minutes', function () {
    Role::firstOrCreate(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);

    Livewire::test(TenantSettings::class)
        ->fillForm(['store_name' => 'Warung Uji', 'payment_edc' => false, 'kitchen_sop_minutes' => 25])
        ->call('save')
        ->assertHasNoFormErrors();

    $setting = TenantSetting::where('tenant_id', $tenant->id)->firstOrFail();
    expect($setting->payment_edc)->toBeFalse()
        ->and($setting->kitchen_sop_minutes)->toBe(25);
});

test('the connection test checks the key against the official Paywuz API', function () {
    Role::firstOrCreate(['name' => 'super_admin']);
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $admin->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($admin);
    Filament::setTenant($tenant);
    Http::fake(['api.paywuz.id/v1/payment-methods' => Http::response(['data' => []], 200)]);

    Livewire::test(TenantSettings::class)
        ->fillForm(['paywuz_api_key' => ' pk_live_abc '])
        ->call('testPaywuzConnection')
        ->assertNotified('Koneksi Berhasil');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.paywuz.id/v1/payment-methods' && $request->hasHeader('Authorization', 'Bearer pk_live_abc'));
});

test('uploading a store logo stores its path and the customer display shows it', function () {
    Role::firstOrCreate(['name' => 'owner']);
    Storage::fake('public');
    $tenant = Tenant::factory()->create(['slug' => 'warung-logo-2']);
    TenantSetting::create(['tenant_id' => $tenant->id, 'customer_display_token' => 'tok-logo-2', 'logo' => '[]']);
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);

    Livewire::test(TenantSettings::class)
        ->fillForm(['logo' => [UploadedFile::fake()->image('logo.png', 120, 120)]])
        ->call('save')
        ->assertHasNoFormErrors();

    $logo = TenantSetting::where('tenant_id', $tenant->id)->firstOrFail()->logoPath();
    expect($logo)->toStartWith('receipt-logos/')
        ->and(Storage::disk('public')->exists($logo))->toBeTrue();

    $this->get("/customer-display/warung-logo-2/tok-logo-2/{$owner->id}")->assertSee('storage/'.$logo);
});

test('saving the settings keeps an already uploaded logo and QR image', function () {
    Role::firstOrCreate(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    TenantSetting::create(['tenant_id' => $tenant->id, 'logo' => 'receipt-logos/lama.png', 'bank_qr_image' => '{"receipt-logos/qr.png":"receipt-logos/qr.png"}']);
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);

    $page = Livewire::test(TenantSettings::class);
    expect(array_values($page->get('data.logo')))->toBe(['receipt-logos/lama.png']);

    $page
        ->fillForm(['store_name' => 'Warung Tetap'])
        ->call('save')
        ->assertHasNoFormErrors();

    $setting = TenantSetting::where('tenant_id', $tenant->id)->firstOrFail();
    expect($setting->logoPath())->toBe('receipt-logos/lama.png')
        ->and(AppSetting::filePath($setting->bank_qr_image))->toBe('receipt-logos/qr.png');
});

test('an SVG is refused as the receipt logo because it can carry script', function () {
    Role::firstOrCreate(['name' => 'owner']);
    Storage::fake('public');
    $tenant = Tenant::factory()->create(['slug' => 'warung-svg']);
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);

    Livewire::test(TenantSettings::class)
        ->fillForm(['logo' => [UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')]])
        ->call('save')
        ->assertHasFormErrors(['logo']);
});
