<?php

use App\Filament\Pages\Kitchen;
use App\Filament\Pages\Settings\Subscription;
use App\Filament\Resources\Ingredients\IngredientResource;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Promotions\PromotionResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\Table;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Plan;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * @return array{0: Tenant, 1: User}
 */
function planOwner(array $tenant = []): array
{
    $role = Role::firstOrCreate(['name' => 'owner']);
    $role->givePermissionTo(...collect(['ViewAny:Ingredient', 'ViewAny:Product', 'Create:Product'])->map(fn (string $name) => Permission::firstOrCreate(['name' => $name]))->all());
    $tenantModel = Tenant::factory()->create($tenant);
    TenantSetting::create(['tenant_id' => $tenantModel->id, 'kitchen_display_token' => 'tok-k', 'customer_display_token' => 'tok-c', 'table_qr_pay_at_counter' => true]);
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenantModel->id, ['status' => 'active']);
    test()->actingAs($owner);
    Filament::setTenant($tenantModel);

    return [$tenantModel, $owner];
}

it('starts a new tenant on a Pro trial and drops it to Gratis when the trial ends', function () {
    $tenant = Tenant::factory()->create();

    expect($tenant->plan)->toBe('pro')
        ->and($tenant->plan_trial)->toBeTrue()
        ->and(Plan::key($tenant))->toBe('pro')
        ->and(Plan::daysLeft($tenant))->toBeBetween(13, 14)
        ->and(Plan::allows($tenant, 'qr_table'))->toBeTrue();

    $tenant->update(['plan_expires_at' => now()->subMinute()]);
    expect(Plan::key($tenant->fresh()))->toBe('gratis')
        ->and(Plan::name($tenant->fresh()))->toBe('Gratis')
        ->and(Plan::allows($tenant->fresh(), 'qr_table'))->toBeFalse();
});

it('locks paid features and enforces limits on the Gratis plan', function () {
    config(['plans.plans.gratis.limits.products' => 2]);
    [$tenant, $owner] = planOwner(['plan' => 'gratis', 'slug' => 'warung-gratis']);
    $table = Table::create(['tenant_id' => $tenant->id, 'name' => 'Meja 1', 'status' => 'available', 'is_active' => true]);
    $category = Category::create(['tenant_id' => $tenant->id, 'name' => 'Makanan', 'slug' => 'makanan']);

    expect(Kitchen::canAccess())->toBeFalse()
        ->and(PromotionResource::canViewAny())->toBeFalse()
        ->and(IngredientResource::canViewAny())->toBeFalse();

    $this->get('/kitchen-display/warung-gratis/tok-k')->assertNotFound();
    $this->get("/customer-display/warung-gratis/tok-c/{$owner->id}")->assertNotFound();
    $this->get(route('reports.sales.pdf', ['tenant' => 'warung-gratis']))->assertForbidden();
    $this->get(route('customer.order', ['tenant' => 'warung-gratis', 'table' => $table->id]))->assertForbidden()->assertSee('Pesan di kasir');

    foreach (['A', 'B'] as $name) {
        Product::create(['tenant_id' => $tenant->id, 'category_id' => $category->id, 'sku' => $name, 'name' => $name, 'selling_price' => 1000, 'stock' => 1, 'is_active' => true]);
    }

    Livewire::test(CreateProduct::class)
        ->fillForm(['name' => 'C', 'sku' => 'C', 'category_id' => $category->id, 'cost_price' => 500, 'selling_price' => 1000, 'rate_type' => 'fixed', 'stock' => 1])
        ->call('create')
        ->assertNotified('Paket Gratis maksimal 2 produk. Upgrade paket di menu Langganan.');

    expect(Product::where('tenant_id', $tenant->id)->count())->toBe(2)
        ->and(Plan::limitExceeded($tenant, 'tables'))->toBeNull();
});

it('keeps everything open on Bisnis and shows the subscription page', function () {
    [$tenant, $owner] = planOwner(['plan' => 'bisnis', 'slug' => 'resto-bisnis']);

    expect(Kitchen::canAccess())->toBeTrue()
        ->and(PromotionResource::canViewAny())->toBeTrue()
        ->and(IngredientResource::canViewAny())->toBeTrue()
        ->and(Plan::limitExceeded($tenant, 'products'))->toBeNull();

    $this->get('/kitchen-display/resto-bisnis/tok-k')->assertOk();
    $this->get("/customer-display/resto-bisnis/tok-c/{$owner->id}")->assertOk();

    Livewire::test(Subscription::class)
        ->assertSee('Bisnis')
        ->assertSee('Paket Anda')
        ->assertSee('wa.me/'.Plan::settings()['contact_whatsapp'])
        ->assertSee('Tanpa batas waktu');
});

it('rejects a duplicate SKU in the product form instead of crashing', function () {
    [$tenant] = planOwner(['plan' => 'bisnis']);
    $category = Category::create(['tenant_id' => $tenant->id, 'name' => 'Makanan', 'slug' => 'makanan']);
    Product::create(['tenant_id' => $tenant->id, 'category_id' => $category->id, 'sku' => 'MC-001', 'name' => 'Lama', 'selling_price' => 1000, 'stock' => 1, 'is_active' => true]);
    $other = Tenant::factory()->create();
    Product::create(['tenant_id' => $other->id, 'category_id' => $category->id, 'sku' => 'MC-002', 'name' => 'Toko lain', 'selling_price' => 1000, 'stock' => 1, 'is_active' => true]);

    Livewire::test(CreateProduct::class)
        ->fillForm(['name' => 'Baru', 'sku' => 'MC-001', 'category_id' => $category->id, 'cost_price' => 500, 'selling_price' => 1000, 'rate_type' => 'fixed', 'stock' => 1])
        ->call('create')
        ->assertHasFormErrors(['sku' => 'unique']);

    // SKU yang sama di toko lain boleh
    Livewire::test(CreateProduct::class)
        ->fillForm(['name' => 'Baru', 'sku' => 'MC-002', 'category_id' => $category->id, 'cost_price' => 500, 'selling_price' => 1000, 'rate_type' => 'fixed', 'stock' => 1])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Product::where('tenant_id', $tenant->id)->where('sku', 'MC-002')->exists())->toBeTrue();
});
