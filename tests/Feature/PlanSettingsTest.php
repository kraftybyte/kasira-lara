<?php

use App\Filament\Pages\Settings\PlanSettings;
use App\Filament\Pages\Settings\Subscription;
use App\Models\AppSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Plan;
use Filament\Facades\Filament;
use Illuminate\Support\Once;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

function planAdmin(string $role = 'super_admin'): Tenant
{
    Role::firstOrCreate(['name' => $role]);
    $tenant = Tenant::factory()->create(['plan' => 'pro', 'plan_expires_at' => null]);
    $admin = User::factory()->create();
    $admin->assignRole($role);
    $admin->tenants()->attach($tenant->id, ['status' => 'active']);
    test()->actingAs($admin);
    Filament::setTenant($tenant);

    return $tenant;
}

it('lets the super admin change prices, limits, features and the sales number from the menu', function () {
    planAdmin();

    Livewire::test(PlanSettings::class)
        ->fillForm([
            'trial_days' => 7,
            'contact_whatsapp' => '+62 812-0000-1111',
            'plans.pro.price_month' => 199000,
            'plans.pro.limits.tables' => null,
            'plans.pro.features' => ['qr_table', 'kitchen'],
            'plans.gratis.limits.products' => 25,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Paket & harga tersimpan');

    Once::flush();
    $settings = Plan::settings();
    expect($settings['trial_days'])->toBe(7)
        ->and($settings['contact_whatsapp'])->toBe('6281200001111')
        ->and($settings['plans']['pro']['price_month'])->toBe(199000)
        ->and($settings['plans']['pro']['limits']['tables'])->toBeNull()
        ->and($settings['plans']['pro']['features'])->toBe(['qr_table', 'kitchen'])
        ->and($settings['plans']['gratis']['limits']['products'])->toBe(25)
        ->and($settings['plans']['bisnis']['price_month'])->toBe(349000)
        ->and(AppSetting::first()->plans_config['plans']['pro']['price_month'])->toBe(199000);

    $tenant = Tenant::first();
    expect(Plan::allows($tenant, 'promos'))->toBeFalse()
        ->and(Plan::allows($tenant, 'kitchen'))->toBeTrue();

    Livewire::test(Subscription::class)->assertSee('Rp 199.000')->assertSee('wa.me/6281200001111');

    expect(Tenant::factory()->create()->plan_expires_at->isSameDay(now()->addDays(7)))->toBeTrue();
});

it('keeps the menu away from owners', function () {
    planAdmin('owner');

    expect(PlanSettings::canAccess())->toBeFalse();
});
