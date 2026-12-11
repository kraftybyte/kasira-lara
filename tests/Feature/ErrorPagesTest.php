<?php

use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use Spatie\Permission\Models\Role;

it('shows the branded Indonesian page instead of the Laravel default on 404', function () {
    $this->get('/halaman-tidak-ada')
        ->assertNotFound()
        ->assertSee('Halaman tidak ditemukan')
        ->assertSee('Ke beranda')
        ->assertDontSee('Not Found');
});

it('loads the custom error popup on panel pages and on the standalone kitchen screen', function () {
    Role::firstOrCreate(['name' => 'owner']);
    $tenant = Tenant::factory()->create(['slug' => 'warung-error', 'plan' => 'bisnis']);
    TenantSetting::create(['tenant_id' => $tenant->id, 'kitchen_display_token' => 'tok-err']);
    $user = User::factory()->create();
    $user->assignRole('owner');
    $user->tenants()->attach($tenant->id, ['status' => 'active']);

    $this->actingAs($user)->followingRedirects()->get('/admin/warung-error')->assertOk()->assertSee('kasiraError', false);
    $this->get(route('kitchen.display', ['tenant' => 'warung-error', 'token' => 'tok-err']))->assertOk()->assertSee('kasiraError', false);
});
