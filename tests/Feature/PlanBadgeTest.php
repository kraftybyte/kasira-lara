<?php

use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Spatie\Permission\Models\Role;

test('the header capsule shows the tenant plan and drops to free when it expires', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create(['slug' => 'kasira-demo', 'plan' => 'bisnis', 'plan_expires_at' => now()->addMonth()]);
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);

    $this->get(route('filament.admin.pages.dashboard', ['tenant' => 'kasira-demo']))
        ->assertOk()
        ->assertSee('data-tier="top"', false)
        ->assertSee('Bisnis');

    $tenant->update(['plan_expires_at' => now()->subDay()]);

    $this->get(route('filament.admin.pages.dashboard', ['tenant' => 'kasira-demo']))
        ->assertOk()
        ->assertSee('data-tier="free"', false)
        ->assertSee('Gratis');
});
