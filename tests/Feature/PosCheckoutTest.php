<?php

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\POS;
use App\Filament\Pages\Reports\SalesReport;
use App\Filament\Resources\Sales\Pages\ViewSale;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemModifier;
use App\Models\Table;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\ReceiptText;
use App\Services\SaleCancellationService;
use Filament\Facades\Filament;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * @return array{0: Tenant, 1: User}
 */
function posOwner(): array
{
    Role::firstOrCreate(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create();
    $user->assignRole('owner');
    $user->tenants()->attach($tenant->id, ['status' => 'active']);
    test()->actingAs($user);
    Filament::setTenant($tenant);

    return [$tenant, $user];
}

function posProduct(Tenant $tenant, string $name, float $price, float $stock = 10): Product
{
    $category = Category::firstOrCreate(['tenant_id' => $tenant->id, 'slug' => 'umum'], ['name' => 'Umum']);

    return Product::create([
        'tenant_id' => $tenant->id,
        'category_id' => $category->id,
        'sku' => strtoupper(substr($name, 0, 3)).'-'.uniqid(),
        'name' => $name,
        'selling_price' => $price,
        'stock' => $stock,
        'is_active' => true,
    ]);
}

function openBillItem(Sale $sale, Product $product, float $qty = 1): SaleItem
{
    return SaleItem::create([
        'sale_id' => $sale->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'sku' => $product->sku,
        'quantity' => $qty,
        'unit_price' => $product->selling_price,
        'subtotal' => $product->selling_price * $qty,
        'total' => $product->selling_price * $qty,
    ]);
}

it('keeps every item when a table bill is paid at the POS', function () {
    [$tenant] = posOwner();
    $nasi = posProduct($tenant, 'Nasi Goreng', 20000);
    $teh = posProduct($tenant, 'Es Teh', 5000);
    $table = Table::create(['tenant_id' => $tenant->id, 'name' => 'Meja 3', 'slug' => 'meja-3', 'status' => 'active', 'is_active' => true]);
    $bill = Sale::create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'invoice_number' => 'INV-BILL-1',
        'status' => 'open',
        'source' => 'pos',
        'subtotal' => 25000,
        'grand_total' => 25000,
    ]);
    openBillItem($bill, $nasi);
    openBillItem($bill, $teh);

    Livewire::test(POS::class)
        ->call('selectTable', $table->id)
        ->assertSet('currentBillId', $bill->id)
        ->set('paymentMethod', 'cash')
        ->set('paidAmount', 30000)
        ->call('processPayment');

    expect($bill->fresh())
        ->status->toBe('completed')
        ->paid_amount->toBe('30000.00')
        ->and($bill->items()->count())->toBe(2)
        ->and($nasi->fresh()->stock)->toBe(9.0)
        ->and($teh->fresh()->stock)->toBe(9.0)
        ->and($table->fresh()->status)->toBe('available');
});

it('rejects client-side changes to server-only POS state', function () {
    posOwner();

    expect(fn () => Livewire::test(POS::class)->set('currentBillId', 1))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    expect(fn () => Livewire::test(POS::class)->set('cart', ['1' => ['product_id' => 1, 'unit_price' => 1, 'quantity' => 1, 'total' => 1]]))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

it('ignores a modifier that belongs to another product', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);
    $teh = posProduct($tenant, 'Teh', 8000);
    $extraShot = ProductModifier::create(['product_id' => $teh->id, 'name' => 'Extra', 'type' => 'addon', 'price_adjustment' => 5000, 'is_active' => true]);

    $component = Livewire::test(POS::class)
        ->call('addToCartWithNotes', $kopi, 'catatan', [['id' => $extraShot->id]]);

    $cart = $component->get('cart');
    expect($cart)->toHaveCount(1)
        ->and(array_values($cart)[0]['unit_price'])->toBe(15000.0)
        ->and(array_values($cart)[0]['modifiers'])->toBe([]);
});

it('stores a walk-in cash sale as completed and paid with stock deducted', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);

    Livewire::test(POS::class)
        ->call('addToCart', $kopi)
        ->set('paymentMethod', 'cash')
        ->set('paidAmount', 20000)
        ->call('processPayment');

    $sale = Sale::where('source', 'pos')->first();
    expect($sale)->status->toBe('completed')->payment_status->toBe('paid')->stock_deducted_at->not->toBeNull()
        ->change_amount->toBe('5000.00')
        ->and($sale->payments()->count())->toBe(1)
        ->and($kopi->fresh()->stock)->toBe(9.0);
});

it('creates a fresh pending sale for every QRIS attempt instead of reusing one with the same total', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);
    $teh = posProduct($tenant, 'Teh', 15000);

    Livewire::test(POS::class)->call('addToCart', $kopi)->set('paymentMethod', 'qris')->call('generateQrisPayment');
    Livewire::test(POS::class)->call('addToCart', $teh)->set('paymentMethod', 'qris')->call('generateQrisPayment');

    $pending = Sale::where('status', 'pending')->where('payment_method', 'qris')->with('items')->get();
    expect($pending)->toHaveCount(2)
        ->and($pending->map(fn ($s) => $s->items->first()->product_name)->sort()->values()->all())->toBe(['Kopi', 'Teh']);
});

it('numbers POS invoices consecutively within a day', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);

    foreach ([1, 2] as $i) {
        Livewire::test(POS::class)->call('addToCart', $kopi)->set('paymentMethod', 'cash')->set('paidAmount', 20000)->call('processPayment');
    }

    $prefix = 'INV-'.now()->format('Ymd').'-';
    $sequence = Sale::orderBy('id')->pluck('invoice_number')->map(fn ($n) => explode('-', substr($n, strlen($prefix)))[0]);
    expect($sequence->all())->toBe(['0001', '0002']);
});

it('pays variant lines of the same product separately and checks stock on the total', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000, stock: 3);

    $page = Livewire::test(POS::class)
        ->call('addToCart', $kopi)
        ->call('incrementQuantity', (string) $kopi->id)
        ->call('addToCartWithNotes', $kopi, 'less sugar')
        ->set('paymentMethod', 'cash')
        ->set('paidAmount', 50000)
        ->call('processPayment');

    $sale = Sale::where('source', 'pos')->first();
    expect($sale->items()->count())->toBe(2)
        ->and($sale->items()->sum('quantity'))->toBe('3.000')
        ->and((float) $sale->grand_total)->toBe(45000.0)
        ->and($kopi->fresh()->stock)->toBe(0.0);

    // Stok habis: baris berikutnya ditolak sebelum masuk keranjang
    $page->call('addToCart', $kopi);
    expect($page->get('cart'))->toBe([]);
});

it('keeps modifier prices when a table bill is reloaded and stores them as separate rows', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);
    $extra = ProductModifier::create(['product_id' => $kopi->id, 'name' => 'Extra Shot', 'type' => 'addon', 'price_adjustment' => 5000, 'is_active' => true]);
    $table = Table::create(['tenant_id' => $tenant->id, 'name' => 'Meja 7', 'slug' => 'meja-7', 'status' => 'active', 'is_active' => true]);

    Livewire::test(POS::class)
        ->call('selectTable', $table->id)
        ->call('addToCartWithNotes', $kopi, null, [['id' => $extra->id]])
        ->call('saveToTable');

    $bill = Sale::where('table_id', $table->id)->first();
    expect($bill->items()->first())->unit_price->toBe('15000.00')->total->toBe('20000.00')
        ->and($bill->items()->first()->modifiers()->count())->toBe(1);

    $reloaded = Livewire::test(POS::class)->call('selectTable', $table->id);
    $line = array_values($reloaded->get('cart'))[0];
    expect($line['unit_price'])->toBe(20000.0)->and($line['modifiers'][0]['name'])->toBe('Extra Shot');

    $reloaded->set('paymentMethod', 'cash')->set('paidAmount', 20000)->call('processPayment');
    expect($bill->fresh())->status->toBe('completed')->grand_total->toBe('20000.00')
        ->and($bill->items()->first()->modifiers()->count())->toBe(1);

    // Detail transaksi menampilkan modifier dan harga baris termasuk modifier
    Role::findByName('owner')->givePermissionTo(Permission::firstOrCreate(['name' => 'ViewAny:Sale']), Permission::firstOrCreate(['name' => 'View:Sale']));
    auth()->user()->unsetRelation('roles');
    Livewire::test(ViewSale::class, ['record' => $bill->id])->assertSee('Extra Shot')->assertSee('5.000')->assertSee('Rp 20.000');
});

it('closes a named bill when it is paid but leaves a table bill open until the table is closed', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);
    $table = Table::create(['tenant_id' => $tenant->id, 'name' => 'Meja 3', 'slug' => 'meja-3', 'status' => 'available', 'is_active' => true]);

    Livewire::test(POS::class)->set('customerName', 'Budi')->call('addToCart', $kopi)->call('saveToTable');
    $cashBill = Sale::whereNull('table_id')->where('customer_name', 'Budi')->firstOrFail();
    Livewire::test(POS::class)->set('tableId', 'bill:'.$cashBill->id)->set('paymentMethod', 'cash')->set('paidAmount', 15000)->call('processPayment');
    expect($cashBill->fresh())->status->toBe('completed')->closed_at->not->toBeNull();

    Livewire::test(POS::class)->set('customerName', 'Sari')->call('addToCart', $kopi)->call('saveToTable');
    $qrisBill = Sale::whereNull('table_id')->where('customer_name', 'Sari')->firstOrFail();
    Livewire::test(POS::class)->set('tableId', 'bill:'.$qrisBill->id)->set('paymentMethod', 'qris')->call('generateQrisPayment')->call('confirmDemoQrisPayment');
    expect($qrisBill->fresh())->status->toBe('completed')->closed_at->not->toBeNull();

    Livewire::test(POS::class)->call('selectTable', $table->id)->call('addToCart', $kopi)->call('saveToTable');
    $tableBill = Sale::where('table_id', $table->id)->firstOrFail();
    Livewire::test(POS::class)->call('selectTable', $table->id)->set('paymentMethod', 'cash')->set('paidAmount', 15000)->call('processPayment');
    expect($tableBill->fresh())->status->toBe('completed')->closed_at->toBeNull();
});

it('blocks the plus button when stock is exhausted', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000, stock: 1);

    $page = Livewire::test(POS::class)->call('addToCart', $kopi);
    $page->call('incrementQuantity', (string) $kopi->id);

    expect(array_values($page->get('cart'))[0]['quantity'])->toBe(1);
});

it('reads the tax rate from the store settings used by the customer page', function () {
    [$tenant] = posOwner();
    TenantSetting::create(['tenant_id' => $tenant->id, 'show_tax' => true, 'tax_rate' => 11]);
    $nasi = posProduct($tenant, 'Nasi', 111000);

    $page = Livewire::test(POS::class)->call('addToCart', $nasi)->instance();

    expect($page->taxAmount)->toBe(11000.0)->and($page->total)->toBe(111000.0);
});

it('does not delete a QRIS sale that was paid before the cashier pressed cancel', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);

    $page = Livewire::test(POS::class)->call('addToCart', $kopi)->set('paymentMethod', 'qris')->call('generateQrisPayment');
    $sale = Sale::where('payment_method', 'qris')->first();
    $sale->markPaid('qris', 'TRX-WEBHOOK');

    $page->call('cancelQrisPayment');

    expect(Sale::find($sale->id))->not->toBeNull()->payment_status->toBe('paid')
        ->and($kopi->fresh()->stock)->toBe(9.0);
});

it('awards member points on a cash sale and takes them back on cancellation', function () {
    [$tenant, $user] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);
    $member = Customer::create(['tenant_id' => $tenant->id, 'name' => 'Ani', 'is_member' => true]);

    Livewire::test(POS::class)
        ->call('addToCart', $kopi)
        ->set('customerId', $member->id)
        ->set('paymentMethod', 'cash')
        ->set('paidAmount', 15000)
        ->call('processPayment');

    $sale = Sale::where('source', 'pos')->first();
    expect($sale->loyalty_points_awarded)->toBe(15)
        ->and($member->fresh())->points->toBe(15)->total_transactions->toBe(1)->total_spent->toBe('15000.00');

    app(SaleCancellationService::class)->cancel($sale, $user->id, 'batal');

    expect($member->fresh())->points->toBe(0)->total_transactions->toBe(0)->total_spent->toBe('0.00');
});

it('awards member points when a POS QRIS sale is confirmed paid', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);
    $member = Customer::create(['tenant_id' => $tenant->id, 'name' => 'Ani', 'is_member' => true]);

    Livewire::test(POS::class)->call('addToCart', $kopi)->set('customerId', $member->id)->set('paymentMethod', 'qris')->call('generateQrisPayment');
    $sale = Sale::where('payment_method', 'qris')->first();
    $sale->markPaid('qris', 'TRX-1');
    $sale->markPaid('qris', 'TRX-1');

    expect($member->fresh()->points)->toBe(15)->and($sale->fresh()->loyalty_points_awarded)->toBe(15);
});

it('stores new sales as pending by default', function () {
    [$tenant] = posOwner();

    $sale = Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-X', 'grand_total' => 1]);

    expect($sale->fresh()->status)->toBe('pending');
});

it('refuses to pay merged counter orders that changed after the cashier loaded them', function () {
    [$tenant] = posOwner();
    TenantSetting::create(['tenant_id' => $tenant->id, 'table_qr_pay_at_counter' => true]);
    $nasi = posProduct($tenant, 'Nasi Goreng', 20000);
    $table = Table::create(['tenant_id' => $tenant->id, 'name' => 'Meja 5', 'slug' => 'meja-5', 'status' => 'available', 'is_active' => true]);
    $order = fn () => test()->post(route('customer.order.checkout', ['tenant' => $tenant->slug, 'table' => $table->id]), [
        'items' => json_encode([['product_id' => $nasi->id, 'quantity' => 1]]),
        'payment_method' => 'counter',
        'customer_name' => 'Budi',
    ]);

    $order();
    $counter = Sale::where('payment_method', 'counter')->first();
    $page = Livewire::withQueryParams(['bulk' => 'counter', 'table' => (string) $table->id, 'sale_ids' => (string) $counter->id])->test(POS::class);
    expect($page->get('isBulkCounterMode'))->toBeTrue()->and($page->get('cart'))->toHaveCount(1);

    $order(); // pelanggan menambah item setelah kasir memuat keranjang

    $page->set('paymentMethod', 'cash')->set('paidAmount', 100000)->call('processPayment');

    expect(Sale::find($counter->id))->not->toBeNull()
        ->and($counter->items()->count())->toBe(2)
        ->and(Sale::where('source', 'pos')->count())->toBe(0);
});

test('enter in the search box adds the top match and clears the search without a toast', function () {
    [$tenant] = posOwner();
    posProduct($tenant, 'Teh Manis', 5000);
    $kopi = posProduct($tenant, 'Kopi Susu', 15000);

    Livewire::test(POS::class)
        ->set('search', 'kopi')
        ->call('addFirstMatch')
        ->assertSet('search', '')
        ->assertDispatched('cart-updated')
        ->assertNotDispatched('notificationsSent')
        ->assertSet('cart.'.$kopi->id.'.quantity', 1);
});

test('enter with no matching product leaves the cart untouched', function () {
    [$tenant] = posOwner();
    posProduct($tenant, 'Teh Manis', 5000);

    Livewire::test(POS::class)
        ->set('search', 'tidak ada')
        ->call('addFirstMatch')
        ->assertSet('cart', [])
        ->assertNotDispatched('cart-updated');
});

test('cash payment refocuses the search box for the next order', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 10000);

    Livewire::test(POS::class)
        ->call('addToCart', $kopi)
        ->set('paymentMethod', 'cash')
        ->set('paidAmount', 10000)
        ->call('processPayment')
        ->assertDispatched('payment-success', fn (string $event, array $params): bool => count($params['receipt']['w32']) > 5 && count($params['receipt']['w48']) > 5 && $params['paymentMethod'] === 'cash')
        ->assertDispatched('focus-search');
});

test('enter with an empty search box adds nothing', function () {
    [$tenant] = posOwner();
    posProduct($tenant, 'Aqua', 5000);

    Livewire::test(POS::class)
        ->set('search', '')
        ->call('addFirstMatch')
        ->assertSet('cart', [])
        ->assertNotDispatched('cart-updated');
});

test('enter prefers the product whose barcode or sku matches exactly', function () {
    [$tenant] = posOwner();
    posProduct($tenant, 'Aqua Botol 1001', 5000);
    $teh = posProduct($tenant, 'Teh Kotak', 7000);
    $teh->update(['barcode' => '1001']);

    Livewire::test(POS::class)
        ->set('search', '1001')
        ->call('addFirstMatch')
        ->assertSet('search', '')
        ->assertSet('cart.'.$teh->id.'.quantity', 1);
});

test('enter keeps the search text when the product could not be added', function () {
    [$tenant] = posOwner();
    posProduct($tenant, 'Kopi Habis', 10000, stock: 0);

    Livewire::test(POS::class)
        ->set('search', 'kopi')
        ->call('addFirstMatch')
        ->assertSet('cart', [])
        ->assertSet('search', 'kopi');
});

it('pays counter orders in place so the kitchen card keeps its id, timer, and ready mark', function () {
    [$tenant] = posOwner();
    TenantSetting::create(['tenant_id' => $tenant->id, 'table_qr_pay_at_counter' => true]);
    $nasi = posProduct($tenant, 'Nasi Goreng', 20000);
    $teh = posProduct($tenant, 'Es Teh', 5000);
    $table = Table::create(['tenant_id' => $tenant->id, 'name' => 'Meja 7', 'slug' => 'meja-7', 'status' => 'available', 'is_active' => true]);
    test()->post(route('customer.order.checkout', ['tenant' => $tenant->slug, 'table' => $table->id]), [
        'items' => json_encode([['product_id' => $nasi->id, 'quantity' => 1]]),
        'payment_method' => 'counter',
        'customer_name' => 'Budi',
    ]);
    $first = Sale::where('payment_method', 'counter')->firstOrFail();
    $first->update(['served_at' => now()]);
    $second = Sale::create(['tenant_id' => $tenant->id, 'table_id' => $table->id, 'invoice_number' => 'C-2', 'status' => 'pending', 'source' => 'customer', 'payment_method' => 'counter', 'payment_status' => 'pending', 'subtotal' => 5000, 'grand_total' => 5000]);
    openBillItem($second, $teh);

    $page = Livewire::withQueryParams(['bulk' => 'counter', 'table' => (string) $table->id, 'sale_ids' => $first->id.','.$second->id])->test(POS::class);
    $total = (float) $page->instance()->total;
    $page->set('paymentMethod', 'cash')->set('paidAmount', 100000)->call('processPayment')->assertDispatched('payment-success');

    $first->refresh();
    expect($first->status)->toBe('completed')
        ->and($first->payment_status)->toBe('paid')
        ->and($first->served_at)->not->toBeNull()
        ->and((float) $first->grand_total)->toBe($total)
        ->and($first->items()->count())->toBe(2)
        ->and(Sale::find($second->id))->toBeNull()
        ->and(Sale::where('source', 'pos')->count())->toBe(0);
});

test('edc payment records the full amount with no change', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 10000);

    Livewire::test(POS::class)
        ->call('addToCart', $kopi)
        ->call('openCheckout')
        ->assertSee('EDC')
        ->set('paymentMethod', 'edc')
        ->call('processPayment')
        ->assertDispatched('payment-success');

    $sale = Sale::where('source', 'pos')->firstOrFail();
    expect($sale->payment_method)->toBe('edc')
        ->and((float) $sale->paid_amount)->toBe((float) $sale->grand_total)
        ->and((float) $sale->change_amount)->toBe(0.0)
        ->and(Payment::where('sale_id', $sale->id)->value('method'))->toBe('edc');
});

it('keeps a typed buyer name on a sale without table or customer account and prints it', function () {
    [$tenant] = posOwner();
    $nasi = posProduct($tenant, 'Nasi Goreng', 20000);

    $pos = Livewire::test(POS::class)
        ->call('addToCart', $nasi)
        ->set('customerName', '  Budi  ')
        ->assertSee('Pelanggan: Budi')
        ->set('paymentMethod', 'cash')
        ->set('paidAmount', 20000)
        ->call('processPayment')
        ->assertSet('customerName', null);

    $sale = Sale::latest('id')->first();

    expect($sale->customer_name)->toBe('Budi')
        ->and($sale->table_id)->toBeNull()
        ->and($sale->customer_id)->toBeNull()
        ->and(implode("\n", ReceiptText::kitchenLines($sale, 32)))->toContain('Pelanggan')->toContain('Budi');
});

/**
 * @return array{0: Sale, 1: Table, 2: Product}
 */
function openTableBill(Tenant $tenant, string $invoice = 'INV-BILL-2'): array
{
    $nasi = posProduct($tenant, 'Nasi Goreng', 20000);
    $table = Table::create(['tenant_id' => $tenant->id, 'name' => 'Meja 5', 'slug' => 'meja-5-'.$invoice, 'status' => 'active', 'is_active' => true]);
    $bill = Sale::create(['tenant_id' => $tenant->id, 'table_id' => $table->id, 'invoice_number' => $invoice, 'status' => 'open', 'source' => 'pos', 'subtotal' => 20000, 'grand_total' => 20000]);
    openBillItem($bill, $nasi);

    return [$bill, $table, $nasi];
}

it('refuses to pay a table bill that another cashier already paid', function () {
    [$tenant] = posOwner();
    [$bill, $table, $nasi] = openTableBill($tenant);

    $first = Livewire::test(POS::class)->call('selectTable', $table->id)->assertSet('currentBillId', $bill->id);
    $second = Livewire::test(POS::class)->call('selectTable', $table->id)->assertSet('currentBillId', $bill->id);

    $first->set('paymentMethod', 'cash')->set('paidAmount', 20000)->call('processPayment');
    $second->set('paymentMethod', 'cash')->set('paidAmount', 20000)->call('processPayment')->assertNotified('Transaksi gagal');

    expect(Payment::where('sale_id', $bill->id)->count())->toBe(1)
        ->and($nasi->fresh()->stock)->toBe(9.0)
        ->and(Sale::where('tenant_id', $tenant->id)->count())->toBe(1);
});

it('does not put an already paid table order back into the cart', function () {
    [$tenant] = posOwner();
    [$bill, $table] = openTableBill($tenant);
    $bill->update(['status' => 'completed', 'payment_status' => 'paid']);

    Livewire::test(POS::class)
        ->call('selectTable', $table->id)
        ->assertSet('currentBillId', null)
        ->assertSet('cart', [])
        ->assertNotified('Pesanan sudah dibayar');
});

it('pays an open table bill by QRIS in place instead of creating a second sale', function () {
    [$tenant] = posOwner();
    [$bill, $table, $nasi] = openTableBill($tenant);

    $page = Livewire::test(POS::class)->call('selectTable', $table->id)->set('paymentMethod', 'qris')->call('generateQrisPayment');

    expect(Sale::where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and($bill->fresh())->status->toBe('pending')->payment_method->toBe('qris');

    $page->call('cancelQrisPayment');

    expect($bill->fresh())->status->toBe('open')->payment_method->toBeNull()->paywuz_transaction_id->toBeNull()
        ->and($bill->items()->count())->toBe(1);

    $page->set('paymentMethod', 'qris')->call('generateQrisPayment')->call('confirmDemoQrisPayment');

    expect(Sale::where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and($bill->fresh())->status->toBe('completed')->payment_status->toBe('paid')->table_id->toBe($table->id)
        ->and(Payment::where('sale_id', $bill->id)->count())->toBe(1)
        ->and($nasi->fresh()->stock)->toBe(9.0);
});

it('does not confirm a real VA payment the gateway has not marked paid', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);

    $page = Livewire::test(POS::class)->call('addToCart', $kopi)->set('paymentMethod', 'va')->call('generateVaPayment', 'bca');
    $sale = Sale::where('payment_method', 'va')->firstOrFail();
    $sale->update(['paywuz_transaction_id' => 'TRX-REAL', 'paywuz_status' => 'pending']);

    $page->call('confirmVaPayment')->assertNotified('Pembayaran belum terkonfirmasi gateway');

    expect($sale->fresh()->payment_status)->toBe('pending')
        ->and($kopi->fresh()->stock)->toBe(10.0);
});

it('refuses a cash payment below the total and stores nothing', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);

    Livewire::test(POS::class)
        ->call('addToCart', $kopi)
        ->set('paymentMethod', 'cash')
        ->set('paidAmount', 10000)
        ->call('processPayment')
        ->assertNotified('Pembayaran kurang');

    expect(Sale::count())->toBe(0)
        ->and($kopi->fresh()->stock)->toBe(10.0);
});

it('deducts ingredient stock on a sale and restores it on cancellation', function () {
    [$tenant, $user] = posOwner();
    $nasi = posProduct($tenant, 'Nasi Goreng', 20000);
    $telur = Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Telur', 'unit' => 'pcs', 'stock' => 10, 'minimum_stock' => 1, 'cost_price' => 0, 'is_active' => true]);
    $nasi->ingredients()->attach($telur->id, ['quantity' => 2]);

    Livewire::test(POS::class)->call('addToCart', $nasi)->call('addToCart', $nasi)->set('paidAmount', 40000)->call('processPayment');

    expect((float) $telur->fresh()->stock)->toBe(6.0)
        ->and($nasi->fresh()->stock)->toBe(8.0);

    app(SaleCancellationService::class)->cancel(Sale::firstOrFail(), $user->id, 'salah input');

    expect((float) $telur->fresh()->stock)->toBe(10.0)
        ->and($nasi->fresh()->stock)->toBe(10.0);
});

it('keeps receipt modifier rows when the modifier is deleted from the menu', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);
    $susu = ProductModifier::create(['tenant_id' => $tenant->id, 'product_id' => $kopi->id, 'name' => 'Susu', 'price' => 3000, 'is_active' => true]);

    Livewire::test(POS::class)
        ->call('addToCartWithNotes', $kopi, null, [['id' => $susu->id, 'name' => 'Susu', 'price' => 3000]])
        ->set('paidAmount', 18000)
        ->call('processPayment');
    $susu->delete();

    expect(SaleItemModifier::count())->toBe(1)
        ->and(SaleItemModifier::first())->product_modifier_id->toBeNull()->modifier_name->toBe('Susu');
});

it('opens a bill with only a buyer name, prints the checker, and lets it be reopened and paid', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);

    Livewire::test(POS::class)->call('addToCart', $kopi)->call('saveToTable')->assertNotified('Pilih meja atau isi nama pembeli');
    expect(Sale::count())->toBe(0);

    $page = Livewire::test(POS::class)
        ->call('addToCart', $kopi)
        ->set('customerName', 'Budi')
        ->call('saveToTable')
        ->assertDispatched('bill-saved')
        ->assertSet('activeTableId', 'bill');
    $page->call('clearTable')->assertSet('customerName', null)->assertSet('currentBillId', null);
    $page->set('tableId', 'bill:'.Sale::firstOrFail()->id);
    $bill = Sale::firstOrFail();
    expect($bill)->status->toBe('open')->table_id->toBeNull()->customer_name->toBe('Budi')
        ->and($page->get('currentBillId'))->toBe($bill->id);

    // Checker kedua hanya memuat item baru; simpan tanpa item baru tidak mencetak apa pun
    expect($bill->fresh()->checker_printed)->toEqual([$kopi->id.'||' => 1]);
    $page->call('addToCart', $kopi)->call('saveToTable')->assertDispatched('bill-saved');
    expect((float) $bill->items()->sum('quantity'))->toBe(2.0)
        ->and($bill->fresh()->checker_printed)->toEqual([$kopi->id.'||' => 2]);
    $page->call('saveToTable')->assertNotDispatched('bill-saved');

    Livewire::test(POS::class)
        ->assertSee('Bill atas nama')
        ->set('tableId', 'bill:'.$bill->id)
        ->assertSet('currentBillId', $bill->id)
        ->assertSet('tableId', null)
        ->assertSet('customerName', 'Budi')
        ->set('paymentMethod', 'cash')
        ->set('paidAmount', 30000)
        ->call('processPayment');

    expect($bill->fresh())->status->toBe('completed')->payment_status->toBe('paid')
        ->and(Sale::count())->toBe(1)
        ->and($kopi->fresh()->stock)->toBe(8.0);
    Livewire::test(POS::class)->assertDontSee('Bill atas nama');
});

it('opens a named bill from the tables page link', function () {
    [$tenant] = posOwner();
    Livewire::test(POS::class)->call('addToCart', posProduct($tenant, 'Kopi', 15000))->set('customerName', 'Budi')->call('saveToTable');
    $bill = Sale::firstOrFail();

    Livewire::withQueryParams(['bill' => (string) $bill->id])->test(POS::class)
        ->assertSet('currentBillId', $bill->id)
        ->assertSet('activeTableId', 'bill')
        ->assertSet('customerName', 'Budi');
});

it('counts a paid named bill in the dashboard income', function () {
    [$tenant] = posOwner();
    Livewire::test(POS::class)
        ->call('addToCart', posProduct($tenant, 'Kopi', 15000))
        ->set('customerName', 'Budi')
        ->call('saveToTable')
        ->set('paymentMethod', 'cash')
        ->set('paidAmount', 15000)
        ->call('processPayment');

    expect(Livewire::test(Dashboard::class)->instance()->paymentSummary)->toMatchArray(['cash' => 15000.0, 'total' => 15000.0]);
});

it('builds the kitchen checker from items not yet printed', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);
    $teh = posProduct($tenant, 'Teh', 5000);
    Livewire::test(POS::class)->call('addToCart', $kopi)->set('customerName', 'Budi')->call('saveToTable');
    $bill = Sale::firstOrFail();
    $bill->items()->update(['quantity' => 3]);
    SaleItem::create(['sale_id' => $bill->id, 'product_id' => $teh->id, 'product_name' => 'Teh', 'quantity' => 1, 'unit_price' => 5000, 'subtotal' => 5000, 'total' => 5000, 'notes' => 'tanpa gula']);

    $items = $bill->fresh()->unprintedKitchenItems();
    $lines = ReceiptText::kitchenLines($bill->fresh(), 32, $items);

    expect($items->pluck('quantity', 'product_name')->all())->toBe(['Kopi' => 2, 'Teh' => 1])
        ->and($lines)->toContain('[[TALL]]2 x Kopi', '[[TALL]]1 x Teh')->not->toContain('[[TALL]]3 x Kopi');
});

it('picks modifiers in a popup before the product enters the cart and keeps addons when an option is chosen', function () {
    [$tenant] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 10000);
    $susu = $kopi->allModifiers()->create(['name' => 'Extra susu', 'type' => 'addon', 'price_adjustment' => 3000, 'is_active' => true]);
    $panas = $kopi->allModifiers()->create(['name' => 'Panas', 'type' => 'option', 'price_adjustment' => 0, 'is_active' => true]);
    $dingin = $kopi->allModifiers()->create(['name' => 'Dingin', 'type' => 'option', 'price_adjustment' => 0, 'is_active' => true]);
    $pick = fn (ProductModifier $m): array => ['id' => $m->id, 'name' => $m->name, 'price' => $m->price_adjustment];

    $pos = Livewire::test(POS::class)
        ->call('addToCart', $kopi->id)
        ->assertSet('showModifierModal', true)
        ->assertSet('modifierProductId', $kopi->id)
        ->assertSet('cart', [])
        ->call('toggleModifier', $pick($susu))
        ->call('toggleModifier', $pick($panas))
        ->call('toggleModifier', $pick($dingin))
        ->call('saveModifiers')
        ->assertSet('showModifierModal', false);

    $key = array_key_first($pos->get('cart'));
    $line = $pos->get('cart')[$key];
    expect(array_column($line['modifiers'], 'name'))->toBe(['Extra susu', 'Dingin'])
        ->and($line['unit_price'])->toBe(13000.0);

    // Tombol modifier di keranjang mengubah baris yang sama, bukan menambah baris baru
    $pos->call('openModifierModal', $kopi->id, (string) $key)
        ->assertSet('selectedModifiers', $line['modifiers'])
        ->assertSet('showModifierModal', true)
        ->call('toggleModifier', $pick($susu))
        ->set('modifierNotes', 'tanpa gula')
        ->call('saveModifiers');

    $cart = $pos->get('cart');
    expect($cart)->toHaveCount(1)
        ->and(array_column($cart[$key]['modifiers'], 'name'))->toBe(['Dingin'])
        ->and($cart[$key]['notes'])->toBe('tanpa gula')
        ->and($cart[$key]['unit_price'])->toBe(10000.0)
        ->and($cart[$key]['total'])->toBe(10000.0);
});

it('deducts and restores the ingredient linked to a sold modifier and counts it in the ingredient usage report', function () {
    [$tenant, $user] = posOwner();
    $kopi = posProduct($tenant, 'Kopi', 15000);
    $susu = Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Susu', 'unit' => 'ml', 'stock' => 1000, 'minimum_stock' => 100, 'cost_price' => 0, 'is_active' => true]);
    $extra = ProductModifier::create(['product_id' => $kopi->id, 'name' => 'Extra susu', 'type' => 'addon', 'price_adjustment' => 3000, 'is_active' => true, 'ingredient_id' => $susu->id, 'ingredient_quantity' => 30]);

    Livewire::test(POS::class)
        ->call('addToCartWithNotes', $kopi, null, [['id' => $extra->id]])
        ->call('addToCartWithNotes', $kopi, null, [['id' => $extra->id]])
        ->set('paidAmount', 36000)
        ->call('processPayment');

    expect((float) $susu->fresh()->stock)->toBe(940.0)
        ->and(Livewire::test(SalesReport::class)->instance()->ingredientUsage->first()['quantity'])->toBe(60.0);

    app(SaleCancellationService::class)->cancel(Sale::firstOrFail(), $user->id, 'salah input');

    expect((float) $susu->fresh()->stock)->toBe(1000.0);
});
