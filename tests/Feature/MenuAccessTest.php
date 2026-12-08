<?php

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Kitchen;
use App\Filament\Pages\POS;
use App\Filament\Pages\Reports\IngredientReport;
use App\Filament\Pages\Reports\SalesReport;
use App\Filament\Pages\Settings\Subscription;
use App\Filament\Pages\Settings\TenantSettings;
use App\Filament\Pages\Tables\TablesOverview;
use App\Filament\Resources\Promotions\PromotionResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Peran baru tanpa akses bawaan, dipasang ke user yang sedang login.
 *
 * @return array{0: Role, 1: User}
 */
function stafUser(): array
{
    $role = Role::firstOrCreate(['name' => 'staf']);
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);
    Filament::setTenant(Tenant::factory()->create(['plan' => 'bisnis']));

    return [$role, $user];
}

it('opens each menu once the role is granted its Shield permission', function (string $class, string $permission) {
    [$role, $user] = stafUser();
    $allowed = fn (): bool => str_contains($class, 'Resource') ? $class::canViewAny() : $class::canAccess();

    expect($allowed())->toBeFalse();

    $role->givePermissionTo(Permission::firstOrCreate(['name' => $permission]));
    test()->actingAs($user->fresh());

    expect($allowed())->toBeTrue();
})->with([
    [Dashboard::class, 'View:Dashboard'],
    [POS::class, 'View:Pos'],
    [Kitchen::class, 'View:Kitchen'],
    [TablesOverview::class, 'View:TablesOverview'],
    [SalesReport::class, 'View:SalesReport'],
    [IngredientReport::class, 'View:IngredientReport'],
    [Subscription::class, 'View:Subscription'],
    [TenantSettings::class, 'View:TenantSettings'],
    [PromotionResource::class, 'ViewAny:Promotion'],
    [RoleResource::class, 'ViewAny:Role'],
]);

it('never shows the super_admin role to a non super_admin who manages roles', function () {
    [$role, $user] = stafUser();
    $superAdmin = Role::firstOrCreate(['name' => 'super_admin']);
    $role->givePermissionTo(Permission::firstOrCreate(['name' => 'ViewAny:Role']), Permission::firstOrCreate(['name' => 'Update:Role']));
    test()->actingAs($user->fresh());

    expect(RoleResource::getEloquentQuery()->pluck('name')->all())->toContain('staf')->not->toContain('super_admin')
        ->and(RoleResource::canEdit($role))->toBeTrue()
        ->and(RoleResource::canEdit($superAdmin))->toBeFalse()
        ->and(RoleResource::canView($superAdmin))->toBeFalse();
});
